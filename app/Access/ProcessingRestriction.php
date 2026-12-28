<?php

namespace App\Access;

use App\Access\Sso\RestingAccounts;
use App\Mail\RestrictionEnded;
use App\Mail\RestrictionReviewOverdue;
use App\Mail\SecurityNotice;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Closure;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Eingeschränkte Bearbeitung eines Kontos (#312, #872, DB-Standard B13 EB6): Die Daten bleiben gespeichert, werden aber nicht
 * angezeigt, weitergegeben oder geändert; Sitzungen enden. Gesetzt und aufgehoben wird sie nur über den Serverbefehl
 * `glossary:einschraenken`, immer mit Geschäftsnummer und Datum der Überprüfung. Von selbst setzt oder beendet das Glossary sie nie.
 *
 * Löschfristen laufen währenddessen weiter, die Löschung wartet. Ist beim Aufheben eine Frist abgelaufen, folgt einmalig eine
 * Nachfrist von {@see GRACE_DAYS} Tagen mit Mitteilung; schränkt man in dieser Zeit erneut ein, ruht ihr Rest.
 */
final class ProcessingRestriction
{
    public const GRACE_DAYS = 30;

    /** Höchstens so weit voraus liegt die Überprüfung, wenn die Löschfrist schon abgelaufen ist (EB6 e), ebenso bei Altbestand (EB6 g). */
    public const EXPIRED_REVIEW_DAYS = 90;

    /** Tage nach dem Datum der Überprüfung, ab denen sie als überfällig gilt (EB6 d). */
    public const OVERDUE_DAYS = 30;

    /** Sammelnummer für Einschränkungen von vor #872 (EB6 g, siehe Migration) und für Wiederherstellungen ohne Angaben. */
    public const LEGACY_CASE = 'ALTBESTAND-872';

    /** Begründung für ein neues Datum: feste Liste statt Freitext (EB6 d). */
    public const REASONS = ['verfahren' => 'Verfahren noch offen', 'berichtigung' => 'Berichtigung noch offen', 'abklaerung' => 'Abklärung noch offen'];

    private const CASE_PATTERN = '/^(?=[^0-9]*[0-9])[A-Za-z0-9][A-Za-z0-9._\/-]{0,99}$/D';   // wie im Core

    private const NONE = ['restriction_case_ref' => null, 'restriction_started_at' => null, 'restriction_review_on' => null, 'restriction_grace_until' => null, 'restriction_grace_left_days' => null];

    private const LAST = 'Das Konto ist das letzte seiner Art in der Verwaltung und lässt sich erst löschen, wenn es ein anderes gibt. Die Einschränkung bleibt.';

    public function __construct(private readonly AccountManager $accounts) {}

    /** Einschränkung setzen; wirkt sofort. */
    public function restrict(User $target, string $caseRef, string $reviewOn, ?User $by): void
    {
        $this->attempt($target, 'account.processing_restricted', function (User $user) use ($caseRef, $reviewOn, $by): array {
            self::assertResponsible($user, $by, '--durch');
            if ($user->is_processing_restricted) {
                throw new AccessDenied('Die Bearbeitung ist bereits eingeschränkt. Ein neues Datum setzt --ueberpruefen.');
            }
            self::assertCase($caseRef);
            $expired = self::expired($user);
            if ($expired && $user->restriction_grace_until !== null && $user->restriction_case_ref === $caseRef) {
                throw new AccessDenied('Die Löschfrist ist abgelaufen. Eine erneute Einschränkung braucht eine neue Geschäftsnummer.');
            }
            $review = self::reviewDate($reviewOn, $expired);
            // Rest der Nachfrist ruht, sie beginnt nicht neu (EB6 c)
            $left = $expired && $user->restriction_grace_until !== null ? max(0, (int) ceil(now()->diffInDays($user->restriction_grace_until))) : null;
            $user->forceFill([
                'is_processing_restricted' => true,
                'restriction_case_ref' => $caseRef,
                'restriction_started_at' => now(),
                'restriction_review_on' => $review->toDateString(),
                'restriction_grace_left_days' => $left,
                'restriction_grace_until' => null,
            ])->save();

            return AccountManager::onServer($by) + ['geschaeft' => $caseRef, 'ueberpruefung' => $review->toDateString()] + ($left !== null ? ['nachfrist_rest' => (string) $left] : []);
        }, $by);
        $this->accounts->endSessions($target);
    }

    /**
     * Überprüft und verlängert: neues Datum mit Begründung aus {@see REASONS}. Ist die Löschfrist abgelaufen, bestätigt eine zweite Person.
     */
    public function review(User $target, string $reviewOn, string $reason, ?User $by, ?User $second = null): void
    {
        $this->attempt($target, 'account.processing_reviewed', function (User $user) use ($reviewOn, $reason, $by, $second): array {
            self::assertRestricted($user);
            if (! isset(self::REASONS[$reason])) {
                throw new AccessDenied('Nötig ist eine Begründung (--grund): '.implode(', ', array_keys(self::REASONS)).'.');
            }
            self::assertResponsible($user, $by, '--durch');
            $expired = self::expired($user);
            if ($expired) {
                self::assertResponsible($user, $second, '--bestaetigt');
                if ($second?->id === $by?->id) {
                    throw new AccessDenied('Die Löschfrist ist abgelaufen: Die Verlängerung bestätigt eine zweite Person (--bestaetigt).');
                }
            }
            $review = self::reviewDate($reviewOn, $expired);
            $user->forceFill(['restriction_review_on' => $review->toDateString()])->save();
            $details = AccountManager::onServer($by) + ['geschaeft' => $user->restriction_case_ref, 'ueberpruefung' => $review->toDateString()];
            if ($expired) {
                Audit::log($second, $user, 'account.processing_review_confirmed', AccountManager::onServer($second) + $details);
            }

            return $details + ['grund' => self::REASONS[$reason]];
        }, $by);
        self::informActor($second);
    }

    /**
     * Einschränkung aufheben. Ist eine Löschfrist abgelaufen, beginnt die Nachfrist bzw. läuft ihr Rest weiter, mit Mitteilung an die Person.
     * Hat EduKSX-Ident die Löschung gemeldet und hielt die Einschränkung sie zurück, folgt sie jetzt ohne Nachfrist. Kennt der Abgleich das Konto
     * dort nur nicht mehr, gibt es ebenfalls keine Nachfrist; es bleibt gesperrt, bis die Verwaltung das klärt.
     *
     * @return bool false: Die Person liess sich nicht benachrichtigen (keine bestätigte Adresse, kein Mailversand)
     */
    public function lift(User $target, ?User $by): bool
    {
        $notify = false;
        $held = RestingAccounts::deletionHeld($target);
        $this->attempt($target, 'account.processing_unrestricted', function (User $user) use (&$notify, $by, $held): array {
            self::assertResponsible($user, $by, '--durch');
            self::assertRestricted($user);
            if ($held && $this->accounts->isLastAdministrator($user)) {
                throw new AccessDenied(self::LAST);
            }
            $case = $user->restriction_case_ref;
            $started = $user->restriction_started_at;
            $expired = self::expired($user);
            $days = $user->restriction_grace_left_days ?? self::GRACE_DAYS;
            $user->forceFill(['is_processing_restricted' => false] + self::NONE)->save();
            $details = AccountManager::onServer($by) + ['geschaeft' => $case];
            if ($held || ($user->is_from_ident && RestingAccounts::deletedInIdent($user))) {
                return $details + ['grund' => 'in EduKSX-Ident gelöscht'];
            }
            if ($expired) {
                $until = CarbonImmutable::now()->addDays($days);
                $user->forceFill(['restriction_case_ref' => $case, 'restriction_grace_until' => $until])->save();
                $details['nachfrist_bis'] = $until->toIso8601String();
                $notify = true;
            }
            // bei Konten aus EduKSX-Ident ruht oder löscht der Abgleich mit: Auch dort beginnt die Frist, mit eigener Mitteilung
            if ($user->ident_ended_at !== null && ($expired || self::identExpired($user) || $started === null || $user->ident_ended_at->gte($started))
                && RestingAccounts::restart($user, $expired ? $days : self::GRACE_DAYS)) {   // zusammen, sonst löschte der nächste Lauf ohne neue Frist
                $notify = false;
            }

            return $details;
        }, $by);

        if ($held) {
            $this->accounts->delete(null, $target, 'source');
        }

        return ! $notify || self::notify($target);
    }

    /**
     * Die Person verlangt die Löschung (EB6 f): aufheben und löschen in einem Schritt, ohne Nachfrist, mit eigener Geschäftsnummer des Gesuchs.
     * Scheitert die Löschung an einer Schutzregel, bleibt die Einschränkung.
     */
    public function eraseOnRequest(User $target, string $caseRef, ?User $by): void
    {
        try {
            DB::transaction(function () use ($target, $caseRef, $by): void {
                $user = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
                self::assertResponsible($user, $by, '--durch');
                self::assertRestricted($user);
                self::assertCase($caseRef);
                if ($caseRef === $user->restriction_case_ref) {
                    throw new AccessDenied('Das Löschgesuch braucht eine eigene Geschäftsnummer (--auftrag), nicht die der Einschränkung.');
                }
                if ($this->accounts->isLastAdministrator($user)) {
                    throw new AccessDenied(self::LAST);
                }
                Audit::log($by, $user, 'account.processing_unrestricted', AccountManager::onServer($by) + ['geschaeft' => $caseRef, 'grund' => 'Löschgesuch der Person']);
                $user->forceFill(['is_processing_restricted' => false] + self::NONE)->save();
                $this->accounts->delete(null, $user);
            });
            self::informActor($by);
        } catch (AccessDenied $e) {
            self::logDenied($target, 'account.processing_unrestricted', $e, $by);

            throw $e;
        }
    }

    /**
     * Ist eine Löschfrist dieses Kontos abgelaufen? Während der Einschränkung bestehen die Daten dann nur noch ihretwegen. Bei einem ruhenden Konto aus
     * EduKSX-Ident beginnt mit der Nachfrist auch dessen Frist neu: Es zählt darum weiter dazu, sonst gäbe es die Nachfrist mehrmals.
     */
    public static function expired(User $user): bool
    {
        return self::due($user)
            || (($user->restriction_grace_until !== null || $user->restriction_grace_left_days !== null) && RestingAccounts::rests($user));
    }

    /** Abgelaufene Frist ohne Blick auf die Nachfrist. */
    private static function due(User $user): bool
    {
        return $user->deletion_scheduled_at?->addDays(Settings::int('retention.account_deletion_days'))->isPast() === true
            || ($user->status === 'pending' && $user->created_at?->addDays(InactiveAccounts::PENDING_DAYS)->isPast() === true)
            || ($user->is_from_ident && self::identExpired($user))   // ein eigenes Konto verliert nur die Verknüpfung
            || InactiveAccounts::expired($user);
    }

    /**
     * Fällt der Grund der Löschung weg (Anmeldung, Wiederherstellung, Rückkehr an die Schule, bestätigte Registrierung), endet auch die Nachfrist
     * mit ihrer Geschäftsnummer. Aufgerufen nach jedem Speichern eines Kontos.
     */
    public static function settle(User $user): void
    {
        $revived = $user->wasChanged('last_login_on') || ($user->wasChanged('status') && $user->status === 'active')
            || ($user->wasChanged('deletion_scheduled_at') && $user->deletion_scheduled_at === null)
            || ($user->wasChanged('ident_ended_at') && $user->ident_ended_at === null);
        if (! $revived || ($user->restriction_grace_until === null && $user->restriction_grace_left_days === null) || RestingAccounts::rests($user) || self::due($user)) {
            return;
        }
        // eine bestehende Einschränkung behält Nummer und Datum, nur der ruhende Rest entfällt
        $values = $user->is_processing_restricted ? ['restriction_grace_until' => null, 'restriction_grace_left_days' => null] : self::NONE;
        User::query()->whereKey($user->id)->toBase()->update($values);
        $user->forceFill($values);
    }

    private static function identExpired(User $user): bool
    {
        return $user->ident_ended_at?->addDays(RestingAccounts::DAYS)->isPast() === true;
    }

    /**
     * Bedingung für Löschläufe: keine laufende Nachfrist.
     *
     * @param  Builder<User>  $query
     */
    public static function withoutGrace(Builder $query): void
    {
        $query->whereNull('restriction_grace_until')->orWhere('restriction_grace_until', '<', now());
    }

    /** @return Builder<User> Konten, deren Überprüfung ansteht */
    public static function reviewsDue(int $overdueDays = 0): Builder
    {
        return User::query()->where('is_processing_restricted', true)->where('restriction_review_on', '<=', now()->subDays($overdueDays)->toDateString());
    }

    /** Anstehende Überprüfungen einmal je Datum im Sicherheitsprotokoll festhalten; Anzahl offener. Angezeigt werden sie unter «System». */
    public static function recordDueReviews(bool $dry): int
    {
        $users = self::reviewsDue()->get();
        foreach ($dry ? [] : $users as $user) {
            $details = ['geschaeft' => $user->restriction_case_ref, 'ueberpruefung' => $user->restriction_review_on?->toDateString()];
            $once = function (string $action, int $days, ?Closure $before = null) use ($user, $details): void {
                $from = $user->restriction_review_on?->addDays($days);
                if ($from?->isPast() === true && DB::table('security_events')->where('action', $action)->where('target_id', (string) $user->id)
                    ->where('occurred_at', '>=', CarbonImmutable::parse($from)->utc()->toDateTimeString())->doesntExist() && ($before === null || $before() === true)) {
                    Audit::log(null, $user, $action, $details);
                }
            };
            $once('account.processing_review_due', 0);
            $once('account.processing_review_overdue', self::OVERDUE_DAYS);
            // erst nach dem Einreihen der Mail festgehalten: Ohne Adresse oder Versand versucht es der nächste Lauf erneut
            $once('account.processing_review_reported', self::OVERDUE_DAYS, fn (): bool => self::reportOverdue($user));
        }

        return $users->count();
    }

    /**
     * Überfällige Überprüfung an die Funktionsadresse melden (EB6 d, Auflage 262): nur Geschäftsnummer und Datum, kein Name, kein Konto.
     */
    private static function reportOverdue(User $user): bool
    {
        $to = config('eduksx.account_management.contact');
        if (! is_string($to) || filter_var($to, FILTER_VALIDATE_EMAIL) === false || ! MailConnections::configured()) {
            return false;
        }
        try {
            Mail::to($to)->send(new RestrictionReviewOverdue((string) $user->restriction_case_ref, (string) $user->restriction_review_on?->format('d.m.Y')));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /**
     * Regeln, Änderung und Eintrag zusammen; eine Ablehnung steht als «denied» im Protokoll.
     *
     * @param  Closure(User): array<string, string|null>  $work  gibt die Angaben für das Protokoll zurück
     */
    private function attempt(User $target, string $action, Closure $work, ?User $by = null): void
    {
        try {
            DB::transaction(function () use ($target, $action, $work, $by): void {
                $user = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
                EmergencyUsers::assertNot($user);
                Audit::log($by, $user, $action, $work($user));
            });
        } catch (AccessDenied $e) {
            self::logDenied($target, $action, $e, $by);

            throw $e;
        }
        $target->refresh();
        self::informActor($by);
    }

    /** Wer nicht als handelnde Person in Frage kommt, steht auch bei der Abweisung nicht als Urheber: Der Befehl kann nur wiedergeben, wen jemand nennt. */
    private static function logDenied(User $target, string $action, AccessDenied $e, ?User $by): void
    {
        $named = $by?->id !== $target->id && AccountManager::mayActOnServer($by) ? $by : null;
        Audit::log($named, $target, $action, AccountManager::onServer($named) + ['reason' => $e->getMessage()], 'denied');
        self::informActor($named);
    }

    /** Wer als handelnde Person steht, erfährt es: Der Serverbefehl kann nicht prüfen, wer ihn wirklich aufruft (P47 Auflage 246). */
    private static function informActor(?User $by): void
    {
        if ($by !== null) {
            SecurityNotice::sendTo($by, SecurityNotice::ACTED_ON_SERVER);
        }
    }

    private static function assertRestricted(User $user): void
    {
        if (! $user->is_processing_restricted) {
            throw new AccessDenied('Die Bearbeitung dieses Kontos ist nicht eingeschränkt.');
        }
    }

    private static function assertCase(string $caseRef): void
    {
        if (preg_match(self::CASE_PATTERN, $caseRef) !== 1) {
            throw new AccessDenied('Nötig ist eine Geschäftsnummer (--auftrag): Buchstaben, Ziffern, Punkt, Strich und Schrägstrich, mindestens eine Ziffer, höchstens 100 Zeichen, keine Namen.');
        }
    }

    private static function assertResponsible(User $target, ?User $person, string $option): void
    {
        if ($person === null || $person->id === $target->id || ! AccountManager::mayActOnServer($person)) {
            throw new AccessDenied('Nötig ist eine Person mit dem Recht «Benutzer und Rollen verwalten», nicht die betroffene ('.$option.').');
        }
    }

    private static function reviewDate(string $value, bool $expired): CarbonImmutable
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1 ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $value), null, false) : null;
        $latest = $expired ? CarbonImmutable::today()->addDays(self::EXPIRED_REVIEW_DAYS) : CarbonImmutable::today()->addYear();
        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value || ! $date->isFuture() || $date->gt($latest)) {
            throw new AccessDenied($expired
                ? 'Die Löschfrist ist abgelaufen. Nötig ist ein Datum der Überprüfung (--bis=JJJJ-MM-TT) in der Zukunft, höchstens '.self::EXPIRED_REVIEW_DAYS.' Tage voraus.'
                : 'Nötig ist ein Datum der Überprüfung (--bis=JJJJ-MM-TT) in der Zukunft, höchstens ein Jahr voraus.');
        }

        return $date;
    }

    /** Mitteilung mit dem Datum der Löschung, nur an eine bestätigte Adresse (EB6 c). false: nicht möglich. */
    private static function notify(User $user): bool
    {
        if ($user->email_verified_at === null || $user->restriction_grace_until === null || ! MailConnections::configured()) {
            return false;
        }
        // behalten lässt es sich durch eine Anmeldung nur, wenn diese möglich ist
        $inactive = $user->deletion_scheduled_at === null && $user->maySignIn() && InactiveAccounts::expired($user);
        try {
            Mail::to($user->email)->send(new RestrictionEnded($user->restriction_grace_until->format('d.m.Y'), $inactive));
            if ($inactive) {
                $user->forceFill(['inactivity_notice_sent_at' => now()])->save();   // gilt als Hinweis vor der Löschung
            }
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
