<?php

namespace App\Support;

use App\Access\AccountManager;
use App\Access\EmergencyUsers;
use App\Access\ProcessingRestriction;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentSessions;
use App\Access\Sso\RestingAccounts;
use App\Glossary\TwoFactor;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Backup\BackupRestore;
use EduKSX\Core\Backup\BackupStore;
use EduKSX\Core\Erasure\ErasureRegister;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentAccounts;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Datensicherung über den Core (#741, Etappe 8 aus EduKSX-Core #94): Sicherungen und Wiederherstellen laufen über
 * `eduksx:sicherung` bzw. `eduksx:wiederherstellen`; das Glossary trägt nur seine Teile bei.
 *
 * - Löschregister: jede endgültige Kontolöschung steht mit ID und Grund im Löschregister des Core
 *   ({@see recordAccount()}, nur ID, keine Personendaten).
 * - Nach einer Wiederherstellung löscht {@see eraseAccounts()} die registrierten Konten erneut, über das Modell, damit
 *   dieselben Schritte laufen wie bei jeder Kontolöschung (Journal, Historie, Vorschläge, Organisation, Protokoll).
 *   Deshalb stehen die Tabellen des Glossary nicht in `eduksx.erasure.targets`: Dort löschte der Core nur Zeilen.
 * - {@see afterRestore()} gleicht danach den Sperrstand der Konten mit dem Sicherheitsprotokoll ab (bleibt beim
 *   Zurückspielen im laufenden System) und wendet die Löschfristen ohne den Teil zu inaktiven Konten an
 *   (LOESCHKONZEPT «Nach einer Wiederherstellung», P11 Auflagen 60, 65, 66).
 *
 * Alte Sicherungen aus `glossary:dump` (ZIP) bleiben über DumpRestore einspielbar ({@see format()}).
 */
final class CoreBackup
{
    public const FORMAT_CORE = 'core';

    public const FORMAT_LEGACY = 'legacy';

    /** Sperren aus dem Sicherheitsprotokoll, die nach einer Wiederherstellung wieder gelten (jeweils die neueste je Gruppe). */
    public const STATE_ACTIONS = [
        // zurückgesetztes Notfallkonto: Mit der Sicherung kommen die alten Zugangsdaten zurück, darum bleibt es gesperrt (#893)
        'block' => ['account.blocked' => true, 'account.unblocked' => false, 'breakglass.locked' => true, 'breakglass.reset' => true,
            'accounts.locked' => true, 'accounts.unlocked' => false],   // Benutzerverwaltung nach den Regeln des Core (#894)
        'ident_block' => ['account.ident_blocked' => true, 'account.ident_unblocked' => false],   // getrennt von der Sperre der Verwaltung (MX13)
        'deletion' => ['account.deletion_scheduled' => true, 'account.deletion_restored' => false],
        'restriction' => ['account.processing_restricted' => true, 'account.processing_unrestricted' => false],
        // Ende bei der Schule laut EduKSX-Ident (#186, GR8): Eine spätere Anmeldung oder Übernahme hebt es auf
        'ident' => ['account.ident_ended' => true, 'account.ident_restarted' => true, 'account.ident_resumed' => false, 'account.ident_adopted' => false],
    ];

    private const CHUNK = 500;

    public static function register(): void
    {
        ErasureRegister::onApply('account', fn (array $ids): int => self::eraseAccounts($ids));
        BackupRestore::after('glossary', fn (CarbonImmutable $createdAt) => self::afterRestore($createdAt));
    }

    /**
     * Endgültige Löschung eines Kontos festhalten (DB-Standard B3), vor der Löschung. Ohne eingerichtetes Register
     * (EDUKSX_ERASURE_KEY) nichts; ist es eingerichtet, aber nicht beschreibbar, wirft der Aufruf und die Löschung
     * unterbleibt (sie läuft beim nächsten Versuch bzw. Löschlauf erneut).
     *
     * @param  'request'|'retention'|'source'|'withdrawal'  $reason
     */
    public static function recordAccount(string $id, string $reason): void
    {
        if (ErasureRegister::enabled()) {
            ErasureRegister::record('account', $id, $reason);
        }
    }

    /**
     * Rückruf des Löschregisters für die Art `account`: registrierte Konten erneut löschen. Die Kennungen sind IDs des
     * Glossary oder – für Löschungen, die Ident gemeldet hat – das `subject` beim Aussteller Ident (`identity_links`).
     * Der Core trägt das `subject` schon beim Empfang ein, auch wenn eine Schutzregel die Löschung danach zurückhält.
     * Solche Konten löscht auch die Wiederherstellung nicht; ihre ID steht zur Prüfung in {@see review()}.
     *
     * @param  list<string>  $ids
     */
    public static function eraseAccounts(array $ids): int
    {
        self::$held = [];
        $userIds = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));
        $own = array_fill_keys(array_map(strtolower(...), $userIds), true);
        $issuer = config('eduksx.federation.providers.'.IdentLogin::PROVIDER.'.issuer');
        if (is_string($issuer) && $issuer !== '') {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                foreach (DB::table(Federation::TABLE)->where('issuer', rtrim(trim($issuer), '/'))->whereIn('subject', $chunk)->get(['account_id', 'linked_at']) as $link) {
                    // vor der Löschung in Ident gelöst: Die Meldung galt nicht mehr für dieses Konto
                    if (self::dissolved((string) $link->account_id, CarbonImmutable::parse((string) $link->linked_at))) {
                        self::$held[] = (string) $link->account_id;
                    } else {
                        $userIds[] = (string) $link->account_id;
                    }
                }
            }
        } elseif (DB::table(Federation::TABLE)->exists()) {
            // ohne Aussteller lässt sich keine Meldung von Ident zuordnen: nicht still übergehen
            Log::error('glossary.restore.ident_issuer_missing');
        }

        $count = 0;
        $sessions = (string) config('session.table', 'sessions');
        foreach (array_chunk(array_values(array_unique($userIds)), self::CHUNK) as $chunk) {
            foreach (User::query()->whereIn('id', $chunk)->get() as $user) {
                if (! isset($own[(string) $user->id]) && app(AccountManager::class)->isProtected($user)) {
                    self::$held[] = (string) $user->id;

                    continue;
                }
                DB::table($sessions)->where('user_id', $user->id)->delete();
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                EmergencyUsers::change(fn (): ?bool => $user->delete());   // Hooks wie bei jeder Kontolöschung (User::booted)
                $count++;
            }
        }

        return $count;
    }

    /**
     * Konten, deren Sperre bzw. Einschränkung nach der Sicherung aufgehoben wurde und die im strengeren Stand der
     * Sicherung bleiben (P11 Auflage 66): nur IDs, für `glossary:wiederherstellen`, damit die Verwaltung sie prüft.
     *
     * @var list<string>
     */
    public static array $review = [];

    /** @var list<string> Konten, deren Löschung eine Schutzregel beim Anwenden des Löschregisters zurückgehalten hat */
    private static array $held = [];

    /** @return list<string> Konten, die die Verwaltung nach der letzten Wiederherstellung prüfen soll */
    public static function review(): array
    {
        return self::$review;
    }

    /** Seit der Sicherung geleerte Einträge des Sicherheitsprotokolls, die sich nicht abgleichen lassen (Auflage 116) */
    private static int $emptied = 0;

    public static function emptied(): int
    {
        return self::$emptied;
    }

    /**
     * Einträge seit der Sicherung, von denen nur die leere Hülle bleibt: Der Core leert beim Löschen eines Kontos seine
     * Einträge aus der Zeit vor Core 0.11 ganz, auch jene zu anderen Konten. Ältere Hüllen (Ablauf der Frist) zählen nicht.
     */
    private static function emptiedSince(CarbonImmutable $since): int
    {
        if (! Schema::hasColumn('security_events', 'erased_at')) {
            return 0;
        }
        $last = (int) DB::table('security_events')->where('occurred_at', '<', $since->utc()->toDateTimeString())->max('id');

        return DB::table('security_events')->where('id', '>', $last)->where('erased_at', '>=', $since->utc()->toDateTimeString())->count();
    }

    /**
     * Schritt nach dem Zurückspielen (nach dem Löschregister, vor der ersten Anfrage): Sperrstand abgleichen, alle
     * laufenden Inaktivitätshinweise zurücksetzen, dann Löschfristen anwenden – ohne den Teil zu inaktiven Konten
     * (P11 Auflage 65, Entscheid 18.12.2026): Anmeldungen stehen nicht im Sicherheitsprotokoll, `last_login_on` aus der
     * Sicherung lässt sich also nicht nachführen. Der nächste tägliche Lauf sendet Betroffenen einen neuen Hinweis mit
     * voller Frist; niemand wird wegen eines Hinweises aus der Zeit vor der Wiederherstellung gelöscht.
     */
    public static function afterRestore(CarbonImmutable $createdAt): void
    {
        $state = self::reconcileAccountState($createdAt);
        self::$review = array_values(array_unique([...self::$held, ...$state['review']]));
        self::$held = [];
        self::$emptied = self::emptiedSince($createdAt);
        IdentLinkEffects::restSince($createdAt);
        $links = self::dropDissolvedLinks($createdAt);
        self::dropDecisions();
        self::resetFactorsAgain($createdAt);
        self::replaceAgain($createdAt);
        $notices = User::query()->toBase()->whereNotNull('inactivity_notice_sent_at')->update(['inactivity_notice_sent_at' => null]);
        Artisan::call('glossary:loeschfristen', ['--ohne-inaktivitaet' => true]);
        Log::warning('glossary.restore.after', [
            'konten_abgeglichen' => $state['changed'],
            'hinweise_zurueckgesetzt' => $notices,
            'konten_zu_pruefen' => count(self::$review),
            'eintraege_geleert' => self::$emptied,
            'verknuepfungen_geloest' => $links,
            'sicherung_vom' => $createdAt->toIso8601ZuluString(),
        ]);
    }

    /**
     * Freigaben und Entscheide zu Verknüpfungen aus der Sicherung (#836): Ob sie seither genutzt oder aufgehoben sind, lässt sich nicht
     * nachführen. Alle verfallen, die Sperren bleiben; die Person fordert einen neuen Code an.
     */
    private static function dropDecisions(): void
    {
        DB::table('identity_link_requests')->delete();
        DB::table(IdentityLinks::BLOCKS)->update(['released_until' => null, 'released_to_id' => null]);
    }

    /**
     * Seit der Sicherung zurückgesetzte zweite Faktoren (#894): Mit der Sicherung käme der alte zurück, etwa der des verlorenen Handys. Er entfällt
     * wieder, und die Anmeldung bleibt zu, bis die Verwaltung einen neuen Link auslöst. Offene Anträge und Links aus der Sicherung verfallen.
     */
    private static function resetFactorsAgain(CarbonImmutable $since): void
    {
        $waiting = FactorReset::query()->whereIn('status', FactorReset::OPEN)->whereNotNull('reset_at')->pluck('account_id')->all();
        FactorReset::query()->whereIn('status', FactorReset::OPEN)->update(['status' => 'expired', 'token_hash' => null, 'code_hash' => null]);
        $events = self::linkEvents($since)->whereIn('action', ['accounts.factor_reset', 'mfa.reset'])->orderBy('occurred_at')->orderBy('id')->get(['target_id', 'actor_id', 'occurred_at'])->keyBy('target_id');
        foreach (User::query()->whereKey($events->keys()->filter(fn ($id): bool => Str::isUuid((string) $id))->all())->get() as $user) {
            $event = $events[(string) $user->id];
            app(TwoFactor::class)->reset($user);
            IdentSessions::end((string) $user->id);
            // wer zurückgesetzt hat, ändert das Passwort weiterhin 24 Stunden nicht (ZF6)
            (new FactorReset)->forceFill(['account_id' => (string) $user->id, 'status' => 'expired', 'expires_at' => now(), 'attempts' => 0,
                'requested_by_id' => is_string($event->actor_id) && Str::isUuid($event->actor_id) && $event->actor_id !== (string) $user->id ? $event->actor_id : null,
                'reset_at' => CarbonImmutable::parse((string) $event->occurred_at, 'UTC')->setTimezone((string) config('app.timezone'))])->save();
            $waiting[] = (string) $user->id;
        }
        self::$review = array_values(array_unique([...self::$review, ...array_map(strval(...), $waiting)]));
    }

    /** Seit der Sicherung durch ein neues Konto ersetzt (#836): Das bisherige bleibt zum Löschen vorgemerkt und ohne Adresse; zur Prüfung. */
    private static function replaceAgain(CarbonImmutable $since): void
    {
        $ids = self::linkEvents($since)->where('action', 'identity.account_replaced')->distinct()->pluck('target_id')->map(strval(...))->filter(fn (string $id): bool => Str::isUuid($id))->all();
        foreach (User::query()->whereKey($ids)->get() as $user) {
            app(AccountManager::class)->releaseEmail($user);
            self::$review = array_values(array_unique([...self::$review, (string) $user->id]));
        }
    }

    /**
     * Verknüpfungen mit Ident, die nach der Sicherung gelöst wurden, wieder entfernen (#185): Sonst meldete die gelöste
     * Identität sich nach einer Wiederherstellung erneut an. Hat die Benutzerverwaltung gelöst, braucht eine neue Verknüpfung
     * auch danach ihre Freigabe (Core #453, VK4), selbst wenn die Verknüpfung jünger ist als die Sicherung (P27 Auflage 139).
     * Wurde nur eine von mehreren gelöst, sagt das Protokoll nicht welche: Das Konto kommt zur Prüfung.
     */
    public static function dropDissolvedLinks(CarbonImmutable $since): int
    {
        $ambiguous = self::linkEvents($since)->where('action', 'identity.ambiguous')->pluck('target_id')->map(strval(...))->unique()->all();
        self::$review = array_values(array_unique([...self::$review, ...$ambiguous]));

        $links = DB::table(Federation::TABLE)->whereNotIn('account_id', $ambiguous)->get(['id', 'issuer', 'account_id', 'subject', 'linked_at'])
            ->filter(fn (object $link): bool => self::dissolved((string) $link->account_id, CarbonImmutable::parse((string) $link->linked_at)->max($since)));   // `linked_at` steht in der Zeitzone der Anwendung
        foreach ($links as $link) {
            DB::table(Federation::TABLE)->where('id', $link->id)->delete();
        }

        $issuer = IdentAccounts::issuer();
        $subjects = $links->where('issuer', $issuer)->pluck('subject', 'account_id');   // fehlt die Verknüpfung in der Sicherung, bleibt nur die Sperre des Kontos; es kommt zur Prüfung
        $byManagement = self::linkEvents($since)->where('action', 'identity.unlinked')->whereNotIn('target_id', $ambiguous)->orderBy('occurred_at')->get(['target_id', 'details', 'occurred_at', 'actor_id'])
            ->filter(fn (object $e): bool => preg_match('/"by":\s*"(management|operator)"|"cause":\s*"reconciliation"|"anlass":\s*"'.RestingAccounts::CAUSE.'"/', (string) $e->details) === 1)->keyBy('target_id');
        foreach ($issuer !== null ? $byManagement : [] as $accountId => $event) {
            if (User::query()->whereKey($accountId)->exists()) {
                // Wer gelöst oder den Abgleich bestätigt hat, entscheidet später nicht (#836)
                $reconciled = preg_match('/"cause":\s*"reconciliation"/', (string) $event->details) === 1;
                $involved = match (true) {
                    is_string($event->actor_id) && Str::isUuid($event->actor_id) => [$event->actor_id],
                    $reconciled => self::confirmedBy($since, (string) $accountId, (string) $event->details),
                    default => [],
                };
                // wer den Abgleich bestätigt hat, gibt auch nicht selbst frei (VK14)
                IdentityLinks::block($issuer, (string) $accountId, triggeredBy: $reconciled ? $involved : null, subject: isset($subjects[$accountId]) ? (string) $subjects[$accountId] : null, unlinkedAt: CarbonImmutable::parse((string) $event->occurred_at, 'UTC'),
                    involved: $involved);
                self::$review = array_values(array_unique([...self::$review, (string) $accountId]));   // ob das Konto seit dem Lösen benutzt wurde, weiss die Sicherung nicht (#836)
            }
        }

        return $links->count();
    }

    /**
     * Wer Schritt 2 des Abgleichs bestätigt hat (Core #517): niemand, wenn er sich selbst bestätigt hat. Null, wenn das Protokoll es nicht
     * sagt: Dann entscheidet niemand, und die Person bestätigt ihr Konto selbst, notfalls mit einem neuen Passwort (VK4 h).
     *
     * @return list<string>|null
     */
    private static function confirmedBy(CarbonImmutable $since, string $accountId, string $details): ?array
    {
        $entry = json_decode($details, true);
        $confirmation = $entry['confirmation'] ?? null;
        if ($confirmation === 'automatic') {
            return [];
        }
        $case = $entry['case'] ?? null;
        if ($confirmation !== 'person' || ! is_string($case)) {
            return null;
        }
        $entries = self::linkEvents($since)->where('action', 'identity.unlink_confirmed')->where('target_id', $accountId)->get(['actor_id', 'details'])
            ->filter(fn (object $e): bool => (json_decode((string) $e->details, true)['case'] ?? null) === $case);
        $people = $entries->pluck('actor_id')->filter(fn ($id): bool => is_string($id) && Str::isUuid($id))->map(strval(...))->unique()->values()->all();

        return $people === [] || count($people) < $entries->count() ? null : array_values($people);   // eine Person ohne Namen: nicht feststellbar
    }

    private static function linkEvents(CarbonImmutable $since): Builder
    {
        return DB::table('security_events')->where('result', 'ok')->whereNotNull('target_id')->where('occurred_at', '>=', $since->utc()->toDateTimeString());
    }

    /**
     * Wurde diese Verknüpfung laut Sicherheitsprotokoll gelöst (`identity.unlinked` nach dem Verknüpfen)? Das Protokoll
     * bleibt beim Zurückspielen auf dem laufenden Stand, die Verknüpfungen kommen aus der Sicherung.
     */
    private static function dissolved(string $accountId, CarbonImmutable $since): bool
    {
        return self::linkEvents($since)->where('action', 'identity.unlinked')->where('target_id', $accountId)->pluck('details')
            ->contains(fn ($details): bool => str_contains((string) $details, '"'.IdentLogin::PROVIDER.'"'));
    }

    /** @return int Anzahl angepasster Konten ({@see reconcileAccountState()}) */
    public static function reapplyAccountState(CarbonImmutable $since): int
    {
        return self::reconcileAccountState($since)['changed'];
    }

    /**
     * Sperren, Löschvormerkungen und Einschränkungen der Bearbeitung, die nach der Sicherung gesetzt wurden, wieder
     * herstellen. Massgebend ist je Konto und Gruppe der neueste erfolgreiche Eintrag im Sicherheitsprotokoll seit dem
     * Zeitpunkt der Sicherung. Aufhebungen von Sperren und Einschränkungen werden nicht nachgespielt: Das Konto bleibt
     * im strengeren Stand der Sicherung, bis die Verwaltung es wieder freigibt; seine ID steht unter `review`
     * (P11 Auflage 66). Eine aufgehobene Löschvormerkung dagegen gilt (P11 Auflage 60): Sonst löschte
     * `glossary:loeschfristen` ein Konto, das die Verwaltung bewusst wiederhergestellt hat. Es bleibt gesperrt, wie
     * nach {@see AccountManager::restoreDeletion()}.
     *
     * @return array{changed: int, review: list<string>}
     */
    public static function reconcileAccountState(CarbonImmutable $since): array
    {
        if (! Schema::hasTable('security_events') || ! Schema::hasColumn('security_events', 'target_id')) {
            return ['changed' => 0, 'review' => []];
        }
        $actions = array_merge(...array_values(array_map('array_keys', self::STATE_ACTIONS)));
        $rows = DB::table('security_events')
            ->where('occurred_at', '>=', $since->utc()->toDateTimeString())
            ->where('target_type', 'account')->whereNotNull('target_id')
            ->whereIn('action', $actions)
            ->where(fn ($q) => $q->whereNull('result')->orWhere('result', 'ok'))
            ->orderBy('occurred_at')->orderBy('id')
            ->get(['action', 'target_id', 'occurred_at', 'actor_id', 'details']);

        /** @var array<string, array<string, object{action: string, target_id: string, occurred_at: string, actor_id: ?string, details: ?string}>> $latest */
        $latest = [];
        /** @var object{action: string, target_id: string, occurred_at: string, actor_id: ?string, details: ?string} $row */
        foreach ($rows as $row) {
            foreach (self::STATE_ACTIONS as $group => $map) {
                if (array_key_exists((string) $row->action, $map)) {
                    $latest[(string) $row->target_id][$group] = $row;
                }
            }
        }

        $review = self::reapplyOwnership($since);   // zuerst: Fristen und Ruhen hängen davon ab, wem das Konto gehört
        $changed = 0;
        foreach ($latest as $id => $groups) {
            if (! Str::isUuid($id)) {
                continue;
            }
            $user = User::query()->find($id);
            if ($user === null) {
                continue;
            }
            $values = [];
            foreach ($groups as $group => $row) {
                if (self::STATE_ACTIONS[$group][(string) $row->action] !== true) {
                    if ($group === 'ident') {
                        if ($user->ident_ended_at !== null) {
                            // sonst löschte der tägliche Lauf ein Konto, das die Person seither wieder nutzt; es bleibt gesperrt
                            $values += RestingAccounts::NONE;
                            $review[] = (string) $user->id;
                        }
                    } elseif ($group === 'deletion' && $user->deletion_scheduled_at !== null) {
                        $values['deletion_scheduled_at'] = null;
                        $values['deletion_scheduled_by_id'] = null;
                    } elseif ($group === 'restriction' && ! $user->is_processing_restricted && ($grace = self::detail($row->details, 'nachfrist_bis')) !== null) {
                        // die Nachfrist läuft weiter, sonst löschte der nächste Lauf vor dem mitgeteilten Datum (#872)
                        $values['restriction_grace_until'] = CarbonImmutable::parse($grace)->setTimezone((string) config('app.timezone'));
                        $values['restriction_case_ref'] = self::detail($row->details, 'geschaeft');
                    } elseif ((in_array($group, ['block', 'ident_block'], true) && $user->status === 'blocked') || ($group === 'restriction' && $user->is_processing_restricted)) {
                        $review[] = (string) $user->id;
                    }

                    continue;
                }
                $at = CarbonImmutable::parse((string) $row->occurred_at, 'UTC')->setTimezone((string) config('app.timezone'));   // `users` steht in Ortszeit
                if ($group === 'ident') {
                    if (($until = self::detail($row->details, 'nachfrist_bis')) !== null) {
                        $at = CarbonImmutable::parse($until)->subDays(RestingAccounts::DAYS)->setTimezone((string) config('app.timezone'));   // Rest der Nachfrist (#872)
                    }
                    if ($user->ident_ended_at === null || $row->action === 'account.ident_restarted') {
                        $values = ['ident_ended_at' => $at, 'ident_last_ended_at' => $at] + ($user->is_from_ident ? ['status' => 'blocked'] : []) + $values;
                    }

                    continue;
                }
                if ($group === 'ident_block') {
                    if ($user->ident_blocked_at === null) {
                        $values = ['status' => 'blocked', 'ident_blocked_at' => $at] + $values;
                    }

                    continue;
                }
                // auch ein ruhendes oder von Ident gesperrtes Konto: Die Sperre der Verwaltung steht daneben, sonst gäbe die nächste Anmeldung es frei
                if ($group !== 'restriction' && $user->blocked_at === null) {
                    $values['status'] = 'blocked';
                    $values['blocked_at'] = $user->blocked_at ?? $at;
                    $values['blocked_reason'] = $group === 'block' && isset(AccountManagement::LOCK_REASONS[$cause = (string) self::detail($row->details, 'cause')]) ? $cause : $user->blocked_reason;
                }
                if ($group === 'deletion' && $user->deletion_scheduled_at === null) {
                    $values['deletion_scheduled_at'] = $at;
                    $values['deletion_scheduled_by_id'] = is_string($row->actor_id) && Str::isUuid($row->actor_id) ? $row->actor_id : null;
                }
                if ($group === 'restriction') {   // auch wenn das Konto in der Sicherung schon eingeschränkt war: neue Nummer, neuer Rest
                    $values['is_processing_restricted'] = true;
                    $values['restriction_started_at'] = $at;
                    $values['restriction_case_ref'] = self::detail($row->details, 'geschaeft') ?? ProcessingRestriction::LEGACY_CASE;
                    $values['restriction_review_on'] = self::detail($row->details, 'ueberpruefung') ?? CarbonImmutable::today()->addDays(ProcessingRestriction::EXPIRED_REVIEW_DAYS)->toDateString();
                    // eine laufende Nachfrist ruht seither mit ihrem Rest
                    $left = self::detail($row->details, 'nachfrist_rest');
                    $values['restriction_grace_left_days'] = $left !== null ? (int) $left : null;
                    $values['restriction_grace_until'] = null;
                }
            }
            if ($values !== []) {
                EmergencyUsers::change(fn (): bool => $user->forceFill($values)->save());
                IdentSessions::end((string) $user->id);
                $changed++;
            }
        }

        return ['changed' => $changed, 'review' => array_values(array_unique($review))];
    }

    /** Einzelne Angabe aus einem Eintrag des Sicherheitsprotokolls. */
    private static function detail(?string $details, string $key): ?string
    {
        $value = json_decode((string) $details, true)[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Konten aus Ident, die seit der Sicherung eigene geworden sind (GR8): übernommen, oder ausserhalb des Ruhens von Ident
     * gelöst. Sonst löschte sie der tägliche Lauf nach den Fristen für Konten aus Ident. Was seither sonst geschah, etwa
     * eine neue Verknüpfung, ändert daran nichts; darum zählt der ganze Verlauf, nicht nur der neueste Eintrag.
     *
     * @return list<string> IDs zur Prüfung
     */
    private static function reapplyOwnership(CarbonImmutable $since): array
    {
        $events = self::linkEvents($since)->whereIn('action', [...array_keys(self::STATE_ACTIONS['ident']), 'identity.unlinked'])
            ->orderBy('occurred_at')->orderBy('id')->get(['action', 'target_id', 'details'])->groupBy('target_id');
        $own = [];
        foreach ($events as $id => $rows) {
            $user = Str::isUuid((string) $id) ? User::query()->where('is_from_ident', true)->find($id) : null;
            if ($user === null) {
                continue;
            }
            $rests = $user->ident_ended_at !== null;
            $adopted = false;
            $anonymous = false;
            $taken = false;
            foreach ($rows as $row) {
                $details = json_decode((string) $row->details, true);
                $details = is_array($details) ? $details : [];
                if ($row->action === 'account.ident_adopted') {
                    $adopted = $taken = true;
                    $anonymous = $anonymous || ($details['anonymisiert'] ?? false) === true;
                } elseif ($row->action === 'identity.unlinked' && ! $rests && ($details['provider'] ?? null) === IdentLogin::PROVIDER) {
                    $adopted = true;
                }
                $rests = $row->action === 'account.ident_ended' || ($rests && in_array($row->action, ['identity.unlinked', 'account.ident_restarted'], true));
            }
            if ($adopted) {
                if ($anonymous) {
                    RestingAccounts::forgetContributions($user);
                }
                // Übernommen: Die Sicherung trägt noch die Adresse aus Ident, meist ein Postfach der Schule. Gesperrt, bis die
                // Verwaltung geprüft hat; sonst öffnete «Passwort vergessen» dort das Konto (Auflage 161).
                $user->forceFill(['is_from_ident' => false] + ($taken ? ['status' => 'blocked', 'blocked_at' => $user->blocked_at ?? now()] : []))->save();
                $own[] = (string) $user->id;
            }
        }

        return $own;
    }

    /**
     * Format einer Angabe für `glossary:wiederherstellen`: Kennung bzw. Datei einer Sicherung des Core oder ZIP aus
     * `glossary:dump`. null = unbekannt.
     *
     * @return array{format: string, id: string|null}|null
     */
    public static function format(string $argument): ?array
    {
        if (Str::isUuid($argument)) {
            return ['format' => self::FORMAT_CORE, 'id' => strtolower($argument)];
        }
        $base = basename($argument);
        foreach ([BackupStore::EXTENSION, BackupStore::MANIFEST] as $suffix) {
            if (str_ends_with($base, $suffix) && Str::isUuid(substr($base, 0, -strlen($suffix)))) {
                return ['format' => self::FORMAT_CORE, 'id' => strtolower(substr($base, 0, -strlen($suffix)))];
            }
        }
        if (is_file($argument) && is_readable($argument)) {
            $head = (string) file_get_contents($argument, false, null, 0, 4);
            if ($head === "PK\x03\x04") {
                return ['format' => self::FORMAT_LEGACY, 'id' => null];
            }
        }

        return null;
    }
}
