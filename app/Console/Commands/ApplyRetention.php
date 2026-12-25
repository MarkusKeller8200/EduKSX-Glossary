<?php

namespace App\Console\Commands;

use App\Access\Audit;
use App\Access\Permission;
use App\Access\RoleRequests;
use App\Access\Sso\IdentSessions;
use App\Access\Sso\RestingAccounts;
use App\Http\Idempotency;
use App\Mail\InactivityNotice;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Organization;
use App\Models\OrganizationJoinRequest;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\RoleRequest;
use App\Models\Source;
use App\Models\User;
use App\Proposals\ProposalService;
use App\Search\SearchMisses;
use App\Statistics\Usage;
use App\Support\CoreBackup;
use App\Support\Settings;
use DateTimeInterface;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Mail\MailLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Löschfristen anwenden (docs/LOESCHKONZEPT.md, #41, #42). Läuft täglich über den Dienst «scheduler».
 *
 * - Unbestätigte Registrierungen: nach 7 Tagen löschen.
 * - Durch die Verwaltung gelöschte Konten (#626): nach `retention.account_deletion_days` endgültig löschen.
 * - Inaktive Community-Konten (nur Grundrechte, z. B. Gast oder Benutzer): nach 23 Monaten ohne Anmeldung Hinweis per Mail, 30 Tage danach löschen.
 *   Ohne Mailversand kein Hinweis und darum auch keine Löschung.
 * - Konten aus EduKSX-Ident ({@see RestingAccounts}): 30 Tage nach dem Ende bei der Schule löschen; ohne Anmeldung nach 12 Monaten.
 * - Audit-Protokoll: Einträge älter als die Aufbewahrungsfrist (vorläufig 5 Jahre) löschen.
 * - Vorschläge (#113): 24 Monate nach Abschluss ohne Personenbezug («Community»).
 * - Zwischenspeicher: abgelaufene Einträge, z. B. pseudonyme Zähler der Drosselung (#763).
 * - Beitrittsanfragen an eine Organisation: nach 14 Tagen verfallen.
 *
 * `--ohne-inaktivitaet` lässt die inaktiven Konten aus: Nach einer Wiederherstellung ist `last_login_on` auf dem Stand
 * der Sicherung (Anmeldungen stehen nicht im Sicherheitsprotokoll), der Lauf löschte sonst Konten, die sich seither
 * angemeldet haben ({@see CoreBackup::afterRestore()}, P11 Auflage 65). Laufende Hinweise setzt der Schritt nach der
 * Wiederherstellung zurück; der nächste Lauf sendet einen neuen Hinweis mit voller Frist.
 */
class ApplyRetention extends Command
{
    protected $signature = 'glossary:loeschfristen
        {--trocken : Nur anzeigen, nichts löschen oder senden}
        {--ohne-inaktivitaet : Inaktive Konten auslassen (nach einer Wiederherstellung, P11 Auflage 65)}';

    protected $description = 'Löschfristen anwenden (Registrierungen, inaktive Konten, Protokoll)';

    public function handle(): int
    {
        $dry = (bool) $this->option('trocken');
        // Fristen aus den Einstellungen (#106), Vorgabe aus config/glossary.php
        $months = Settings::int('retention.inactive_months');
        $noticeDays = Settings::int('retention.notice_days');
        // Sicherheitsprotokoll höchstens 1 Jahr (Plattform, #586) – auch wenn früher ein längerer Wert gespeichert wurde
        $auditYears = min(1, Settings::int('retention.audit_years'));
        $proposalMonths = Settings::int('retention.proposal_months');

        // 1. Unbestätigte Registrierungen
        $pending = User::query()->where('status', 'pending')->where('created_at', '<', now()->subDays(7))->get();
        foreach ($pending as $user) {
            $this->deleteUser($user, 'Registrierung nicht bestätigt (7 Tage)', $dry);
        }

        // 1b. Durch die Verwaltung gelöschte Konten (#626): nach der Frist endgültig; ist die Bearbeitung eingeschränkt, wartet die Löschung (#860)
        $deletionDays = Settings::int('retention.account_deletion_days');
        $scheduled = User::query()->where('is_processing_restricted', false)->whereNotNull('deletion_scheduled_at')->where('deletion_scheduled_at', '<', now()->subDays($deletionDays))->get();
        foreach ($scheduled as $user) {
            $this->deleteUser($user, "Durch die Verwaltung gelöscht ({$deletionDays} Tage)", $dry);
        }

        // 1c. Konten aus EduKSX-Ident ohne Schule (#186, GR8): 30 Tage nach der Meldung; eigene verlieren nur die Verknüpfung
        $rested = RestingAccounts::due()->get();
        foreach ($dry ? [] : $rested as $user) {
            RestingAccounts::deleteIfDue($user, fn (User $user) => $this->deleteUser($user, 'Gehört laut EduKSX-Ident zu keiner Schule mehr ('.RestingAccounts::DAYS.' Tage)', false));
        }
        $unlinked = RestingAccounts::unlinkDue($dry);

        // 2. Inaktive Community-Konten; solche aus EduKSX-Ident nach 12 Monaten (GR8)
        $notified = 0;
        $deleted = 0;
        if (MailConnections::configured() && ! $this->option('ohne-inaktivitaet')) {
            $identMonths = min($months, RestingAccounts::INACTIVE_MONTHS);
            foreach ([...$this->inactiveCommunity(now()->subMonths($months)->addDays($noticeDays), false), ...$this->inactiveCommunity(now()->subMonths($identMonths)->addDays($noticeDays), true)] as $user) {
                $after = $user->is_from_ident ? $identMonths : $months;
                if ($user->inactivity_notice_sent_at === null) {
                    if (! $dry) {
                        $this->notify($user, now()->addDays($noticeDays)->toDateString(), $after);
                    }
                    $notified++;
                } elseif ($user->inactivity_notice_sent_at->lt(now()->subDays($noticeDays))) {
                    $this->deleteUser($user, "Inaktiv seit {$after} Monaten (Hinweis gesendet)", $dry);
                    $deleted++;
                }
            }
        }

        // 3. Audit-Protokoll (Abfrage statt Model: Einträge sind sonst unveränderlich)
        $auditQuery = DB::table('user_audit')->where('created_at', '<', now()->subYears($auditYears));
        $audit = $dry ? $auditQuery->count() : $auditQuery->delete();
        // Änderungsprotokoll (#286): gleiche Frist wie das Audit-Protokoll
        $changesQuery = DB::table('data_changes')->where('occurred_at', '<', now()->subYears($auditYears));
        $audit += $dry ? $changesQuery->count() : $changesQuery->delete();
        // Protokoll der Servicekonten: gleiche Frist (#733, Datenschutzprüfung; DATENSCHUTZ-VERZEICHNIS)
        $serviceQuery = DB::table('service_account_audit')->where('created_at', '<', now()->subYears($auditYears));
        $audit += $dry ? $serviceQuery->count() : $serviceQuery->delete();

        // 4. Vorschläge (#113, DEC-024): 24 Monate nach Abschluss ohne Personenbezug
        $proposals = $dry
            ? Proposal::query()->whereNotNull('resolved_at')->where('resolved_at', '<', now()->subMonths($proposalMonths))
                ->whereNotNull('author_id')->count()
            : app(ProposalService::class)->anonymizeResolvedBefore(now()->subMonths($proposalMonths));

        // 5. Import-Protokoll (#64): 12 Monate
        $importQuery = ImportBatch::query()->where('created_at', '<', now()->subMonths(ImportBatch::RETENTION_MONTHS));
        $imports = $dry ? $importQuery->count() : $importQuery->delete();

        // 6. Suchen ohne Treffer (X4, #285): 90 Tage nach dem letzten Auftreten
        $misses = $dry
            ? DB::table('search_misses')->where('last_seen_at', '<', now()->subDays(SearchMisses::RETENTION_DAYS))->count()
            : SearchMisses::prune();

        // 6b. Idempotency-Keys der API (#348): 24 Stunden
        $keys = $dry
            ? DB::table('api_idempotency_keys')->where('created_at', '<', now()->subHours(Idempotency::HOURS))->count()
            : Idempotency::prune();

        // 6b'. Kandidaten (#480, DEC-042 M9): nach dem Entscheid wie Vorschläge ohne Kommentare und Verknüpfung
        $candidateQuery = DB::table('term_candidates')->where('status', '!=', 'new')->where('decided_at', '<', now()->subMonths($proposalMonths))
            ->where(fn ($q) => $q->whereNotNull('comments')->orWhereNotNull('reported_by_id'));
        $keys += $dry ? $candidateQuery->count() : $candidateQuery->update(['comments' => null, 'reported_by_id' => null]);

        // 6b''. Statistik (#495): Tageszähler nach 25 Monaten
        $keys += $dry
            ? DB::table('usage_counts')->where('day', '<', now()->subMonths(Usage::RETENTION_MONTHS)->toDateString())->count()
            : Usage::prune();

        // 6c. Mail-Protokoll (#463): 90 Tage
        $mails = $dry
            ? DB::table('mail_log')->where('created_at', '<', now()->subDays((int) config('eduksx.mail_log.retention_days', 90)))->count()
            : MailLog::prune();
        // fehlgeschlagene Aufträge (enthalten Empfänger): 30 Tage
        $failedQuery = DB::table('failed_jobs')->where('failed_at', '<', now()->subDays(30));
        $mails += $dry ? $failedQuery->count() : $failedQuery->delete();

        // 6d. Bewerbungen (#460): abgeschlossene nach 24 Monaten
        $requests = $dry
            ? DB::table('role_requests')->where('status', '!=', 'open')->where('decided_at', '<', now()->subMonths(RoleRequest::RETENTION_MONTHS))->count()
            : RoleRequests::prune();
        // 6e. Beitrittsanfragen über den Vorschlag der Domain (P9 Auflage 43): nach 14 Tagen verfallen
        $joins = $dry
            ? OrganizationJoinRequest::query()->where('created_at', '<=', now()->subDays(OrganizationJoinRequest::DAYS))->count()
            : OrganizationJoinRequest::purgeExpired();

        // 6f. Abgelaufene Einträge im Zwischenspeicher (#763): Laravel löscht sie erst, wenn derselbe Schlüssel wieder gelesen wird
        if (! $dry && config('cache.stores.'.config('cache.default').'.driver') === 'database') {
            DB::table('cache')->where('expiration', '<=', now()->getTimestamp())->delete();
        }

        // 7. Papierkorb (#286): nach der Frist endgültig löschen
        $trashed = 0;
        foreach ([Category::class, Source::class, Organization::class] as $model) {
            $old = $model::onlyTrashed()->where('deleted_at', '<', now()->subDays($model::trashDays()))->get();
            $trashed += $old->count();
            if (! $dry) {
                foreach ($old as $item) {
                    $item->forceDelete();
                }
            }
        }

        $prefix = $dry ? 'Würde: ' : '';
        $this->info("{$prefix}{$pending->count()} unbestätigte Registrierungen und {$scheduled->count()} vorgemerkte Konten gelöscht, {$rested->count()} ruhende Konten aus EduKSX-Ident gelöscht, {$unlinked} Verknüpfungen gelöst, {$notified} Hinweise gesendet, "
            ."{$deleted} inaktive Konten gelöscht, {$audit} Protokolleinträge und {$imports} Import-Protokolle entfernt, "
            ."{$proposals} Vorschläge ohne Personenbezug, {$misses} Suchen ohne Treffer, {$keys} Idempotency-Keys, {$mails} Einträge im Mail-Protokoll, {$requests} Bewerbungen, {$joins} Beitrittsanfragen, {$trashed} Einträge aus dem Papierkorb."
            .($this->option('ohne-inaktivitaet') ? ' Inaktive Konten ausgelassen.' : ''));

        return self::SUCCESS;
    }

    /**
     * Community-Konten (aktiv, keine Rolle mit Recht der Administration und nicht Developer, #110), deren letzte
     * Anmeldung (sonst Anlage) vor $since liegt.
     *
     * @return iterable<User>
     */
    private function inactiveCommunity(DateTimeInterface $since, bool $fromIdent): iterable
    {
        return User::query()
            // auch ein von Ident gesperrtes Konto, sonst bliebe es für immer; was die Verwaltung gesperrt hat, entscheidet sie
            ->where(fn ($q) => $q->where('status', 'active')->when($fromIdent, fn ($q) => $q->orWhere(fn ($q) => $q->where('status', 'blocked')
                ->whereNotNull('ident_blocked_at')->whereNull('blocked_at')->whereNull('ident_ended_at')->whereNull('deletion_scheduled_at'))))
            ->where('is_from_ident', $fromIdent)
            ->where('is_processing_restricted', false)   // weder Hinweis noch Löschung während einer Einschränkung
            ->whereDoesntHave('roles', fn ($q) => $q->where(fn ($q) => $q->where('roles.key', Role::DEVELOPER)
                ->orWhereIn('roles.id', DB::table('role_permissions')->whereIn('permission', Permission::privilegedArea())->select('role_id'))))
            ->where(function ($q) use ($since): void {
                $q->where('last_login_on', '<', $since->format('Y-m-d'))
                    ->orWhere(fn ($q) => $q->whereNull('last_login_on')->where('created_at', '<', $since));
            })
            ->get()
            // ungeklärt, wem das Konto gehört: nicht löschen, bis die Verknüpfung mit Ident geklärt ist (Core #453, VK8)
            ->reject(fn (User $user): bool => IdentityLinks::ambiguousAnywhere((string) $user->id));
    }

    private function notify(User $user, string $deleteOn, int $months): void
    {
        try {
            Mail::to($user->email)->send(new InactivityNotice(date('d.m.Y', (int) strtotime($deleteOn)), $months));
            $user->forceFill(['inactivity_notice_sent_at' => now()])->save();
        } catch (Throwable $e) {
            Log::warning('Hinweis vor Löschung fehlgeschlagen', ['exception' => $e::class, 'message' => $e->getMessage()]);
        }
    }

    private function deleteUser(User $user, string $reason, bool $dry): void
    {
        if ($dry) {
            return;
        }
        // Löschregister des Core (#741): vor der Löschung; nicht beschreibbar = Abbruch, nächster Lauf versucht erneut
        CoreBackup::recordAccount((string) $user->id, 'retention');
        Audit::log(null, $user, 'account.deleted', ['reason' => $reason], 'ok', 'Löschfrist');
        IdentSessions::end((string) $user->id);
        $user->delete();
    }
}
