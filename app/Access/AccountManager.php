<?php

namespace App\Access;

use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentRoles;
use App\Access\Sso\IdentSessions;
use App\Access\Sso\RestingAccounts;
use App\Glossary\TwoFactor;
use App\Mail\SecurityNotice;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Konten sperren, entsperren und den zweiten Faktor zurücksetzen (#37, docs/KONZEPT-BENUTZER.md 5.3 und 5.4).
 * Schutzregeln wie beim RoleManager; jede Aktion steht im Audit-Protokoll. $actor = null ist der Serverprozess.
 */
final class AccountManager
{
    private const NOT_RESPONSIBLE = 'Die handelnde Person (--durch) braucht ein aktives Konto mit dem Recht «Benutzer und Rollen verwalten».';

    /** Ende der Adresse eines ersetzten Kontos: nie zustellbar (RFC 2606), der Teil davor ist Zufall */
    private const REPLACED = '@ersetzt.invalid';

    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function block(?User $actor, User $target): void
    {
        $this->authorize($actor, $target, 'account.blocked', fn () => $this->assertBlockable($actor, $target));
        $this->applyBlock($target);
    }

    /**
     * Sperren unter «Benutzer» nach den Regeln des Core (#894): eigener zweiter Faktor eben bestätigt, Grund aus einer festen Liste. Die eigenen
     * Schutzregeln gelten zuerst und nennen den genauen Grund einer Abweisung; den Eintrag im Protokoll schreibt der Core (`accounts.locked`).
     */
    public function lock(Request $request, User $target, string $reason): void
    {
        $actor = self::actor($request);
        $this->authorize($actor, $target, 'account.blocked', fn () => $this->assertBlockable($actor, $target), log: false);
        if ($target->blocked_at === null && ! $target->maySignIn()) {
            // ruht, unbestätigt oder von Ident gesperrt: Für den Core ist es schon gesperrt, die Sperre der Verwaltung kommt daneben (MX13)
            if (! isset(AccountManagement::LOCK_REASONS[$reason]) || ! StepUp::isFresh($request)) {
                throw new AccessDenied('Bitte einen Grund wählen und mit dem zweiten Faktor bestätigen.');
            }
            Audit::log($actor, $target, 'account.blocked', ['cause' => $reason]);
            $this->applyBlock($target, $reason);

            return;
        }
        app(AccountManagement::class)->lock($request, (string) $target->id, $reason);
        $target->refresh();
    }

    /** Entsperren unter «Benutzer» nach den Regeln des Core (#894); `$check` sagt bei einem geschützten Konto, wie die Anfrage geprüft wurde (ZF11). */
    public function unlock(Request $request, User $target, ?RequestCheck $check = null): void
    {
        $actor = self::actor($request);
        $this->authorize($actor, $target, 'account.unblocked', fn () => $this->assertUnblockable($actor, $target), log: false);
        app(AccountManagement::class)->unlock($request, (string) $target->id, $check);
        $target->refresh();
    }

    /** @internal ohne Prüfung und ohne Eintrag im Protokoll */
    public function applyBlock(User $target, ?string $reason = null): void
    {
        RestingAccounts::locked($target, fn (User $user): bool => $user->forceFill(['status' => 'blocked', 'blocked_at' => now(), 'blocked_reason' => $reason])->save());
        $this->endSessions($target);
    }

    private function assertBlockable(?User $actor, User $target): void
    {
        if ($actor !== null && $actor->id === $target->id) {
            throw new AccessDenied('Das eigene Konto kann nicht gesperrt werden.');
        }
        $this->assertNotLast($target, 'gesperrt');
    }

    private static function actor(Request $request): User
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor : throw new AccessDenied('Dafür fehlt das Recht «Benutzer und Rollen verwalten».');
    }

    /**
     * Von Ident gemeldete Sperre (#185): gilt auch bei eingeschränkter Bearbeitung, sonst bliebe der Zugang offen. Nur das
     * letzte Konto der Verwaltung ist geschützt. Sie steht neben einer Sperre der Verwaltung und neben dem Ruhen (MX13, GR8) und
     * endet mit der nächsten Anmeldung über Ident ({@see RestingAccounts::resume()}): Ident meldet das Aufheben nicht.
     */
    public function blockByIdent(User $target): void
    {
        RestingAccounts::locked($target, function (User $user): bool {
            if ($user->ident_blocked_at === null || $user->status !== 'blocked') {
                $this->assertNotLast($user, 'gesperrt');
                Audit::log(null, $user, 'account.ident_blocked', null, 'ok', IdentLogin::LABEL);
            }
            $user->forceFill(['status' => 'blocked', 'ident_blocked_at' => now()])->save();   // zählt ab der letzten Meldung

            return true;
        });
        $this->endSessions($target);
    }

    /** Dürfte das Konto nur von Hand gelöscht werden (letztes Konto der Verwaltung, eingeschränkte Bearbeitung)? */
    public function isProtected(User $target): bool
    {
        return $target->is_processing_restricted || $this->isLastAdministrator($target);
    }

    /** Könnte ohne dieses Konto niemand mehr verwalten? */
    public function isLastAdministrator(User $target): bool
    {
        try {
            $this->assertNotLast($target, 'gesperrt');
        } catch (AccessDenied) {
            return true;
        }

        return false;
    }

    public function unblock(?User $actor, User $target): void
    {
        $this->authorize($actor, $target, 'account.unblocked', fn () => $this->assertUnblockable($actor, $target));
        $this->applyUnblock($actor, $target);
    }

    private function assertUnblockable(?User $actor, User $target): void
    {
        if ($target->deletion_scheduled_at !== null) {
            throw new AccessDenied('Das Konto ist zum Löschen vorgemerkt; zuerst wiederherstellen.');
        }
        if (RestingAccounts::rests($target)) {
            throw new AccessDenied('Das Konto ruht, weil die Schule die Person in EduKSX-Ident nicht mehr führt. Nur die Person selbst kann es übernehmen oder sich neu anmelden.');
        }
        // der Serverbefehl bleibt der Ausweg, wenn Ident ausfällt
        if ($actor !== null && $target->blocked_at === null && self::blockedByIdent($target)) {
            throw new AccessDenied('EduKSX-Ident hat das Konto gesperrt. Die Sperre endet, sobald sie dort aufgehoben ist und die Person sich wieder mit EduKSX-Ident anmeldet.');
        }
    }

    /** @internal ohne Prüfung; `$actor` null ist der Serverprozess */
    public function applyUnblock(?User $actor, User $target): void
    {
        // mit dem aktuellen Stand: Meldet Ident gerade eine Sperre, bleibt sie
        RestingAccounts::locked($target, function (User $user) use ($actor): bool {
            $stays = $actor !== null && self::blockedByIdent($user);
            if (! $stays && $user->ident_blocked_at !== null) {
                Audit::log($actor, $user, 'account.ident_unblocked');
            }

            return $user->forceFill(['blocked_at' => null, 'blocked_reason' => null] + ($stays ? [] : ['status' => 'active', 'ident_blocked_at' => null]))->save();
        });
    }

    /** Hält eine Sperre aus Ident das Konto? Nach dem Lösen der Verknüpfung entscheidet wieder die Verwaltung. */
    public static function blockedByIdent(User $user): bool
    {
        return $user->ident_blocked_at !== null && IdentRoles::linked($user);
    }

    /**
     * Zweiten Faktor zurücksetzen (Handy verloren) nach den Regeln des Core (#894, KONZEPT-ANMELDUNG ZF1 bis ZF7, PP6): Die Person richtet den
     * neuen über einen Link per Mail ein, mit ihrem Passwort oder einem Code, den ihr die Verwaltung persönlich gibt. Bis dahin öffnet das Passwort
     * allein nichts ({@see mustUseLink()}). Bei erhöhten Rechten bestätigt zuerst eine zweite Person; sie erhält dann immer den Code. `$check` sagt
     * dort, wie die Anfrage geprüft wurde (ZF11).
     *
     * Eine Verknüpfung mit EduKSX-Ident endet im selben Schritt (VK14, #828): Alles gilt oder nichts, und wer zurücksetzt, gibt die neue
     * Verknüpfung nicht selbst frei.
     *
     * @return array{status: 'pending'|'issued', code: string|null} der Code erscheint nur hier
     */
    public function resetFactor(Request $request, User $target, bool $withCode, ?RequestCheck $check = null): array
    {
        $actor = self::actor($request);
        $this->authorize($actor, $target, 'mfa.reset', function () use ($actor, $target): void {
            if ($actor->id === $target->id) {
                throw new AccessDenied('Den eigenen zweiten Faktor setzt eine andere Person der Administration oder der Serverbefehl zurück.');
            }
            self::assertMail();
        }, log: false);

        return self::unlinking($target, fn (): array => app(AccountManagement::class)->resetFactor($request, (string) $target->id, $withCode, $check));
    }

    /**
     * Als zweite Person bestätigen. Den Code erhält immer sie und gibt ihn der betroffenen Person persönlich (ZF10).
     *
     * @return array{code: string}
     */
    public function confirmReset(Request $request, User $target, string $reset): array
    {
        $actor = self::actor($request);
        $this->authorize($actor, $target, 'mfa.reset', function () use ($actor, $target, $reset): void {
            self::assertMail();
            $first = FactorReset::query()->whereKey($reset)->where('account_id', (string) $target->id)->value('requested_by_id');
            if (is_string($first) && $first !== (string) $actor->id && ! UserAccounts::independent($actor, $first)) {
                throw new AccessDenied('Bestätigen kann nur eine Person, deren Konto seit mindestens 7 Tagen besteht und die ihre Rolle nicht eben von der ersten Person erhalten hat.');
            }
        }, log: false);

        return self::unlinking($target, fn (): array => app(AccountManagement::class)->confirmReset($request, $reset));
    }

    /** Ohne Mail käme der Link nie an, und das Konto bliebe zu. */
    private static function assertMail(): void
    {
        if (! MailConnections::configured()) {
            throw new AccessDenied('Der Mailversand ist nicht eingerichtet; die Person erhielte den Link nicht. Zurücksetzen geht dann nur auf dem Server (php artisan glossary:admin --reset-2fa).');
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    private static function unlinking(User $target, Closure $step): mixed
    {
        $result = null;
        FederatedAccounts::noticeOnUnlink(SecurityNotice::IDENT_UNLINKED_FACTOR, function () use (&$result, $step): void {
            $result = $step();
        });
        $target->refresh();

        return $result;
    }

    /** Zweiter Faktor zurückgesetzt und noch nicht über den Link neu eingerichtet: Bis dahin öffnet keine Anmeldung eine Sitzung (PP6). */
    public static function mustUseLink(User $user): bool
    {
        return AccountManagement::mustUseLink((string) $user->id);
    }

    /**
     * Zweiten Faktor auf dem Server löschen (`glossary:admin --reset-2fa`): der Ausweg, wenn niemand sonst zurücksetzen kann oder der Mailversand
     * fehlt. Ein wartender Link ist danach hinfällig; die Person richtet den Faktor bei der nächsten Anmeldung neu ein. Ist oder war das Konto mit
     * EduKSX-Ident verknüpft, braucht es die handelnde Person und eine Geschäftsnummer (#828).
     */
    public function resetTwoFactorOnServer(User $target, ?User $by = null, ?string $reference = null): void
    {
        $linked = self::hasIdentLink($target);
        $this->authorize(null, $target, 'mfa.reset', function () use ($target, $by, $reference, $linked): void {
            if ($by?->id === $target->id) {
                throw new AccessDenied('Den eigenen zweiten Faktor setzt die Administration oder der Serverbefehl zurück.');
            }
            if ($linked && ($by === null || $reference === null)) {
                throw new AccessDenied('Das Konto ist oder war mit EduKSX-Ident verknüpft. Nötig sind die handelnde Person (--durch) und eine Geschäftsnummer (--auftrag).');
            }
            if ($linked && ! self::mayActOnServer($by)) {
                throw new AccessDenied(self::NOT_RESPONSIBLE);
            }
        }, log: ! $linked);
        if (! $linked || $by === null) {
            DB::transaction(function () use ($target): void {
                $this->twoFactor->reset($target);
                $this->endSessions($target);
                self::closeResets($target);
            });
            SecurityNotice::sendTo($target, SecurityNotice::TWO_FACTOR_RESET);

            return;
        }
        try {
            FederatedAccounts::noticeOnUnlink(SecurityNotice::IDENT_UNLINKED_FACTOR, fn () => DB::transaction(function () use ($target, $by, $reference): void {
                $this->clearLinkedFactor($target, $by, $reference);
                self::closeResets($target);
                Audit::log($by, $target, 'mfa.reset', self::onServer($by) + ['reason' => 'Geschäftsnummer '.$reference]);
            }));
        } catch (ValidationException $e) {
            $target->refresh();
            Audit::log($by, $target, 'mfa.reset', ['reason' => 'Verknüpfung nicht gelöst'], 'failed');

            throw new AccessDenied($e->getMessage());
        }
        SecurityNotice::sendTo($by, SecurityNotice::ACTED_ON_SERVER);
    }

    /** Wartende Vorgänge des Core gelten nach dem Serverbefehl nicht mehr. Wer zurückgesetzt hat, bleibt vermerkt (ZF6, ZF10: so lange kein Passwort-Link). */
    private static function closeResets(User $target): void
    {
        $resets = FactorReset::query()->where('account_id', (string) $target->id);
        (clone $resets)->where('status', 'pending')->update(['status' => 'expired']);
        $resets->whereNotNull('reset_at')->where('status', '<>', 'used')->update(['status' => 'used', 'token_hash' => null, 'code_hash' => null]);
    }

    /**
     * Zweiten Faktor löschen und die Verknüpfung mit EduKSX-Ident lösen, in der laufenden Transaktion (#828).
     *
     * @internal ohne Prüfung und ohne Eintrag im Protokoll
     */
    public function clearLinkedFactor(User $target, User $by, ?string $reference = null): void
    {
        $active = self::hasActiveIdentLink($target);
        try {
            $this->twoFactor->reset($target);
            $this->endSessions($target);
            LinkManagement::unlinkAfterChange((string) $target->id, LinkManagement::SECOND_FACTOR_RESET, (string) $by->id, $reference, sessionsEnded: config('session.driver') === 'database');
        } catch (FederationFailed|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['account' => $e instanceof InvalidArgumentException
                ? 'Die Geschäftsnummer besteht aus Buchstaben, Ziffern, Punkt, Schrägstrich und Bindestrich, höchstens 50 Zeichen, ohne Namen. Der zweite Faktor ist unverändert.'
                : 'Die Verknüpfung mit EduKSX-Ident liess sich nicht lösen. Der zweite Faktor ist unverändert.']);
        }
        // Ohne bestehende Verknüpfung meldet der Core nichts (P47 Auflage 244)
        if (! $active) {
            DB::afterCommit(fn () => SecurityNotice::sendTo($target, SecurityNotice::TWO_FACTOR_RESET_BLOCKED));
        }
    }

    /**
     * Darf diese Person als handelnde Person (`--durch`) eines Serverbefehls stehen? Der Befehl kann nicht prüfen, wer ihn wirklich aufruft; er
     * nimmt nur ein aktives Konto, das die Änderung auch in der Verwaltung machen dürfte, und benachrichtigt es (P47 Auflage 246). Rechte aus
     * EduKSX-Ident sind ohne Sitzung nicht bekannt (MX14): Ein verknüpftes Konto genügt, das Protokoll hält fest, dass das Recht nicht geprüft ist.
     */
    public static function mayActOnServer(?User $person): bool
    {
        return $person !== null && $person->maySignIn() && ! $person->is_processing_restricted
            && ($person->isDeveloper() || $person->hasPermission('manage-users') || IdentRoles::linked($person));
    }

    /** @return array<string, string> Angaben zum Serverbefehl für das Protokoll */
    public static function onServer(?User $by): array
    {
        return ['durch' => 'Serverbefehl'] + match (true) {
            $by === null || $by->isDeveloper() || $by->hasPermission('manage-users') => [],
            IdentRoles::linked($by) => ['right' => 'nicht geprüft (Rollen aus EduKSX-Ident)'],
            default => ['right' => 'fehlt'],
        };
    }

    public static function hasActiveIdentLink(User $user): bool
    {
        return DB::table(Federation::TABLE)->where('account_id', (string) $user->id)->exists();
    }

    /** Verknüpfung mit EduKSX-Ident oder eine Sperre nach dem Lösen, unabhängig davon, ob die Anmeldung darüber eingeschaltet ist (#828). */
    public static function hasIdentLink(User $user): bool
    {
        return self::hasActiveIdentLink($user) || IdentityLinks::blocksOf((string) $user->id) !== [];
    }

    /**
     * Wie die Anfrage geprüft wurde, steht bei einem geschützten Konto im Protokoll, bevor der Passwort-Link hinausgeht (ZF11). Die Adresse eines
     * Kontos ändert nur die Person selbst.
     */
    public function requestChecked(Request $request, User $target, ?RequestCheck $check): void
    {
        app(AccountManagement::class)->requestChecked($request, (string) $target->id, $check);
    }

    /**
     * Link zum Zurücksetzen des Passworts senden (#147): durch die Verwaltung, ohne das Passwort zu sehen. Gleicher
     * Link wie «Passwort vergessen» (60 Minuten gültig); auch für Konten ohne eigenes Passwort (Microsoft).
     */
    public function sendPasswordReset(?User $actor, User $target): void
    {
        $this->authorize($actor, $target, 'password.reset_sent', function () use ($actor, $target): void {
            if ($actor !== null && $actor->id === $target->id) {
                throw new AccessDenied('Das eigene Passwort unter «Mein Konto» ändern.');
            }
            if (! $target->isActive()) {
                throw new AccessDenied('Das Konto ist gesperrt oder noch nicht bestätigt.');
            }
            if (! MailConnections::configured()) {
                throw new AccessDenied('Der Mailversand ist nicht eingerichtet.');
            }
            // Wer eben den zweiten Faktor zurückgesetzt hat, hätte sonst beide Faktoren in der Hand (ZF6)
            if ($actor !== null && ! AccountManagement::mayChangeCredentials($actor, (string) $target->id)) {
                throw new AccessDenied('Sie haben beim Zurücksetzen des zweiten Faktors dieses Kontos eben mitgewirkt (24 Stunden, bei geschützten Konten 7 Tage). Den Passwort-Link sendet eine andere Person, oder die Person wählt selbst «Passwort vergessen».');
            }
        });
        Password::sendResetLink(['email' => $target->email]);
    }

    /**
     * Konto löschen (#39): selbst (Konto löschen) oder durch die Verwaltung. Sitzungen enden sofort, Rollen und
     * Anmeldedienste werden entfernt; das Protokoll behält den Eintrag mit der ID. Die Löschung steht zusätzlich im
     * Löschregister des Core (#741): Grund `request` (Gesuch bzw. Verwaltung), `source` (von Ident gemeldet).
     *
     * @param  'request'|'source'  $erasureReason
     */
    public function delete(?User $actor, User $target, string $erasureReason = 'request'): void
    {
        $self = $actor !== null && $actor->id === $target->id;
        $rules = function () use ($target): void {
            $this->assertNotLast($target, 'gelöscht');
        };
        if ($self) {
            try {
                $rules();
            } catch (AccessDenied $e) {
                Audit::log($actor, $target, 'account.deleted', ['reason' => $e->getMessage()], 'denied');

                throw $e;
            }
            Audit::log($actor, $target, 'account.deleted', ['self' => true]);
        } else {
            $this->authorize($actor, $target, 'account.deleted', $rules);
        }

        // vor der Löschung: ist das Register nicht beschreibbar, bricht die Löschung ab (DB-Standard B3)
        CoreBackup::recordAccount((string) $target->id, $erasureReason);
        $this->endSessions($target);
        $target->delete();
    }

    /**
     * Konto durch die Verwaltung löschen (#626, docs/LOESCHKONZEPT.md): sofort gesperrt und vorläufig gelöscht
     * (Sitzungen beendet); endgültig löscht `glossary:loeschfristen` nach der Frist. Bis dahin können Super-Admins
     * (Recht «system») das Konto wiederherstellen.
     */
    public function scheduleDeletion(?User $actor, User $target): void
    {
        $this->authorize($actor, $target, 'account.deletion_scheduled', function () use ($actor, $target): void {
            if ($actor !== null && $actor->id === $target->id) {
                throw new AccessDenied('Das eigene Konto unter «Mein Konto» löschen.');
            }
            if ($target->deletion_scheduled_at !== null) {
                throw new AccessDenied('Das Konto ist bereits zum Löschen vorgemerkt.');
            }
            $this->assertNotLast($target, 'gelöscht');
        });

        $target->forceFill([
            'status' => 'blocked',
            'blocked_at' => $target->blocked_at ?? now(),
            'deletion_scheduled_at' => now(),
            'deletion_scheduled_by_id' => $actor?->id,
        ])->save();
        $this->endSessions($target);
    }

    /**
     * Darf ein neues Konto dieses ersetzen (#836)? Weder soll jemand so eine Sperre umgehen noch die Verwaltung ohne Konto bleiben. Ein
     * Konto, das seit dem Lösen benutzt wird, gehört jemandem, der es nicht verloren hat. Schon ersetzt, etwa nach dem Zurückspielen
     * einer Sicherung, darf es bleiben.
     */
    public function isReplaceable(User $target): bool
    {
        if ($this->isProtected($target) || IdentLinkEffects::blocksLinking($target) !== null) {
            return false;
        }
        $since = IdentLogin::blockedSince($target);

        return self::isReplaced($target)
            || (! $target->isBlocked() && $target->deletion_scheduled_at === null && ! IdentReconciliation::isSuspended((string) $target->id)
                && ($since === null || $target->last_login_on === null || $target->last_login_on->toDateString() <= $since->toDateString())
                && ! self::hasOpenSession($target));
    }

    /** Die letzte Anmeldung ist nur auf den Tag genau bekannt, und eine offene Sitzung führt sie nicht nach. */
    private static function hasOpenSession(User $target): bool
    {
        return DB::table('sessions')->where('user_id', $target->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->exists();
    }

    /**
     * Für die Person ist auf Entscheid der Benutzerverwaltung ein neues Konto entstanden (#836, KONZEPT-ANMELDUNG VK4 a): Dieses ist
     * gesperrt und zum Löschen vorgemerkt. Seine Adresse weicht immer einem Platzhalter: Sie gehört jetzt zum neuen Konto, und niemand
     * holt dieses zurück. Rechte und Einträge gehen nicht über.
     */
    public function replace(User $target): void
    {
        if (self::isReplaced($target) && $target->deletion_scheduled_at !== null) {
            return;
        }
        if (! $this->isReplaceable($target)) {
            throw new AccessDenied('Das bisherige Konto lässt sich nicht ersetzen.');
        }
        if ($target->deletion_scheduled_at === null) {
            $this->scheduleDeletion(null, $target);
        }
        $this->releaseEmail($target);
    }

    /** Adresse freigeben; Links zum Zurücksetzen gehen an die Adresse und gälten sonst für das neue Konto. */
    public function releaseEmail(User $target): void
    {
        if (self::isReplaced($target)) {
            return;
        }
        DB::table('password_reset_tokens')->where('email', $target->email)->delete();
        $target->forceFill(['email' => Str::lower(Str::random(32)).self::REPLACED, 'email_verified_at' => null])->save();
    }

    public static function isReplaced(User $user): bool
    {
        return str_ends_with($user->email, self::REPLACED);
    }

    /** Adresse zum Anzeigen in der Verwaltung: Der Platzhalter eines ersetzten Kontos sagt niemandem etwas. */
    public static function shownEmail(User $user): string
    {
        return self::isReplaced($user) ? 'durch ein neues Konto ersetzt' : $user->email;
    }

    /** Vorgemerktes Konto wiederherstellen (#626): nur Super-Admins bzw. Server; das Konto bleibt gesperrt. */
    public function restoreDeletion(?User $actor, User $target): void
    {
        try {
            if ($actor !== null && ! $actor->hasPermission('system')) {
                throw new AccessDenied('Wiederherstellen können nur Super-Admins.');
            }
            if ($target->deletion_scheduled_at === null) {
                throw new AccessDenied('Das Konto ist nicht zum Löschen vorgemerkt.');
            }
            if (self::isReplaced($target)) {
                throw new AccessDenied('Die Person hat ein neues Konto erhalten; dieses lässt sich nicht wiederherstellen.');
            }
        } catch (AccessDenied $e) {
            Audit::log($actor, $target, 'account.deletion_restored', ['reason' => $e->getMessage()], 'denied');

            throw $e;
        }
        Audit::log($actor, $target, 'account.deletion_restored');
        $target->forceFill(['deletion_scheduled_at' => null, 'deletion_scheduled_by_id' => null])->save();
    }

    /** Tag der endgültigen Löschung eines vorgemerkten Kontos; null, wenn nicht vorgemerkt. */
    public static function deletionDue(User $user): ?CarbonImmutable
    {
        $due = $user->deletion_scheduled_at?->addDays(Settings::int('retention.account_deletion_days'));

        return $due !== null && $user->restriction_grace_until?->gt($due) === true ? $user->restriction_grace_until : $due;   // Nachfrist (#872)
    }

    /** Alle Sitzungen eines Kontos sofort beenden (Datenbank-Sitzungen). */
    public function endSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            IdentSessions::end((string) $user->id);
        }
        $user->forceFill(['remember_token' => null])->save();
    }

    /**
     * Gemeinsame Regeln: Recht «manage-users»; Developer nur durch Developer bzw. Server.
     *
     * @param  callable(): void  $rules
     */
    /** Darf diese Person das andere Konto verwalten? Dieselben Regeln wie für jede Aktion, ohne Eintrag im Protokoll. */
    public static function mayManage(User $actor, User $target): bool
    {
        try {
            self::assertMayManage($actor, $target);
        } catch (AccessDenied) {
            return false;
        }

        return $actor->id !== $target->id && ! $target->is_processing_restricted;
    }

    private static function assertMayManage(User $actor, User $target): void
    {
        if (! $actor->hasPermission('manage-users')) {
            throw new AccessDenied('Dafür fehlt das Recht «Benutzer und Rollen verwalten».');
        }
        if ($target->isDeveloper() && ! $actor->isDeveloper()) {
            throw new AccessDenied('Developer-Konten verwaltet nur ein Developer oder der Serverbefehl.');
        }
        // Rechte aus Ident sind ohne Sitzung der Person nicht bekannt: Es gilt der strengere Weg (#186, MX14, Auflage 129)
        if (IdentRoles::linked($target) && ! $actor->isDeveloper()) {
            throw new AccessDenied('Dieses Konto ist mit EduKSX-Ident verknüpft. Verwalten kann es hier nur, wer auch zum Plattformbetrieb gehört, oder der Serverbefehl.');
        }
        EmergencyUsers::assertNot($target);
        // Entwicklermodus und «Personen in Protokollen» öffnen allein nichts und schützen ein Konto darum nicht vor der Verwaltung (#901, #766)
        if (array_diff($target->permissions(), $actor->permissions(), Permission::SUPPLEMENTARY) !== []) {
            throw new AccessDenied('Das Konto hat Rechte ausserhalb der eigenen Befugnis.');
        }
    }

    private function authorize(?User $actor, User $target, string $action, callable $rules, bool $log = true): void
    {
        try {
            EmergencyUsers::assertNot($target);
            if ($target->is_processing_restricted) {
                throw new AccessDenied('Die Bearbeitung dieses Kontos ist eingeschränkt.');
            }
            if ($actor !== null) {
                self::assertMayManage($actor, $target);
            }
            $rules();
        } catch (AccessDenied $e) {
            Audit::log($actor, $target, $action, ['reason' => $e->getMessage()], 'denied');

            throw $e;
        }
        if ($log) {
            Audit::log($actor, $target, $action);
        }
    }

    /** Schutzregel: Es bleibt immer ein anderes aktives Konto, das verwalten kann. */
    private function assertNotLast(User $target, string $verb): void
    {
        // nur, was ohne Ident gilt: Ob andere über Ident verwalten können, ist ohne deren Sitzung nicht bekannt (#186)
        $core = CoreAccess::active();
        $developer = fn (User $u): bool => $core ? CoreAccess::isLocalOperator($u) : $u->isDeveloper();
        $manages = fn (User $u): bool => $core ? in_array('manage-users', CoreAccess::localPermissionsOf($u), true) : $u->hasPermission('manage-users');
        if ($developer($target) && ! $this->othersActive($developer, $target)) {
            throw new AccessDenied("Das letzte aktive Developer-Konto kann nicht {$verb} werden.");
        }
        if ($manages($target) && ! $this->othersActive($manages, $target)) {
            throw new AccessDenied("Das letzte aktive Konto mit «Benutzer und Rollen verwalten» kann nicht {$verb} werden.");
        }
    }

    /** @param  callable(User): bool  $match */
    private function othersActive(callable $match, User $except): bool
    {
        if (CoreAccess::active()) {
            $holders = DB::table('access_platform_assignments')->select('subject')->union(DB::table('access_assignments')->select('subject'))->pluck('subject')->all();

            return User::query()->whereIn('id', array_filter($holders, Str::isUuid(...)))->where('id', '!=', $except->id)->where('status', 'active')
                ->get()->contains(fn (User $u): bool => $match($u));
        }
        $ids = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->whereIn('roles.key', [Role::DEVELOPER])
            ->orWhereIn('user_roles.role_id', DB::table('role_permissions')->where('permission', 'manage-users')->select('role_id'))
            ->distinct()->pluck('user_roles.user_id')->all();

        return User::query()->whereIn('id', $ids)->where('id', '!=', $except->id)->where('status', 'active')
            ->get()->contains(fn (User $u): bool => $match($u));
    }
}
