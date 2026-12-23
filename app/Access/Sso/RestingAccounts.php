<?php

namespace App\Access\Sso;

use App\Access\AccountManager;
use App\Access\Audit;
use App\Glossary\Journal;
use App\Mail\AccountResting;
use App\Mail\SecurityNotice;
use App\Models\User;
use App\Proposals\ProposalService;
use App\Support\Registration;
use Carbon\CarbonImmutable;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Die Person gehört laut EduKSX-Ident nicht mehr zur Schule (#186, EduKSX-Architektur KONZEPT-ROLLEN §8j GR8). Das Glossary
 * weiss nicht, ob sie an einer anderen Schule weiterarbeitet; nur Ident weiss es. Darum:
 *
 * - Ein Konto aus der ersten Anmeldung über Ident **ruht**: keine Anmeldung, auch nicht mit Passwort, keine Benachrichtigung
 *   ausser einer Mitteilung. Nach {@see self::DAYS} Tagen löscht es `glossary:loeschfristen`. Vorher holt es eine Anmeldung
 *   mit gültiger Zuweisung zurück, oder die Person übernimmt es als eigenes Konto.
 * - Ein eigenes Konto bleibt bestehen und verliert nach derselben Frist nur die Verknüpfung.
 */
final class RestingAccounts
{
    /** Frist in Tagen bis zum Löschen des Kontos bzw. der Verknüpfung */
    public const DAYS = 30;

    /** Konto aus Ident ohne Anmeldung: Löschung nach so vielen Monaten, mit Vorankündigung */
    public const INACTIVE_MONTHS = 12;

    public static function rests(User $user): bool
    {
        return $user->is_from_ident && $user->ident_ended_at !== null;
    }

    public static function until(User $user): ?CarbonImmutable
    {
        return $user->ident_ended_at?->addDays(self::DAYS);
    }

    /** Meldung von Ident: Sitzungen enden sofort; ein Konto aus Ident ruht. Eine Wiederholung verlängert die Frist nicht. */
    public static function end(User $user): void
    {
        if ($user->ident_ended_at === null) {
            // `blocked_at` bleibt leer: So bleibt unterscheidbar, ob zusätzlich die Verwaltung gesperrt hat
            $user->forceFill(['ident_ended_at' => now()] + ($user->is_from_ident ? ['status' => 'blocked'] : []))->save();
            Audit::log(null, $user, 'account.ident_ended', null, 'ok', IdentLogin::LABEL);
            if ($user->is_from_ident) {
                self::notify($user);
            }
        }
        app(AccountManager::class)->endSessions($user);
    }

    /** Anmeldung über Ident mit gültiger Zuweisung: Das Konto gilt weiter. Eine Sperre der Verwaltung bleibt. */
    public static function resume(User $user): void
    {
        if ($user->ident_ended_at === null) {
            return;
        }
        $wakes = self::rests($user) && $user->blocked_at === null && $user->deletion_scheduled_at === null;
        $user->forceFill(['ident_ended_at' => null] + ($wakes ? ['status' => 'active'] : []))->save();
        Audit::log(null, $user, 'account.ident_resumed', null, 'ok', IdentLogin::LABEL);
    }

    /** Lässt sich das ruhende Konto übernehmen oder löschen? Nie nach einer Sperre oder Löschung durch die Verwaltung oder Ident. */
    public static function available(User $user): bool
    {
        return self::rests($user) && self::until($user)?->isFuture() === true && $user->blocked_at === null
            && $user->deletion_scheduled_at === null && ! $user->is_processing_restricted;
    }

    /** Übernehmen gibt es nur, wo sich Personen selbst registrieren können (AN4). */
    public static function adoptable(User $user): bool
    {
        return self::available($user) && Registration::open();
    }

    /**
     * Die Person übernimmt das Konto als eigenes: Verknüpfung, Aussteller und Kennung aus Ident fallen weg, sie meldet sich mit
     * eigenem Passwort an. Die Schule erfährt es nicht.
     */
    public static function adopt(User $user, string $firstName, string $lastName, #[\SensitiveParameter] string $password, bool $keepContributions): void
    {
        DB::transaction(function () use ($user, $firstName, $lastName, $password, $keepContributions): void {
            if (! $keepContributions) {
                Journal::forget($user);   // vor dem neuen Namen: Bezeichnungen in Revisionen tragen den bisherigen
                ProposalService::forget($user);
            }
            IdentityLinks::forgetAccount((string) $user->id);
            $user->forceFill(['first_name' => $firstName, 'last_name' => $lastName, 'password' => $password, 'has_password' => true,
                'status' => 'active', 'is_from_ident' => false, 'ident_ended_at' => null, 'email_verified_at' => now(), 'last_login_on' => today(),
                'privacy_notice_version' => (string) config('glossary.privacy_version'), 'privacy_notice_acknowledged_at' => now()])->save();
            Audit::log($user, $user, 'account.ident_adopted');
        });
    }

    /**
     * Konten, deren Frist abgelaufen ist.
     *
     * @return Builder<User>
     */
    public static function due(): Builder
    {
        return User::query()->where('is_from_ident', true)->where('is_processing_restricted', false)->where('ident_ended_at', '<', now()->subDays(self::DAYS));
    }

    /** Eigene Konten verlieren nach der Frist die Verknüpfung; Anzahl. */
    public static function unlinkDue(bool $dry): int
    {
        $users = User::query()->where('is_from_ident', false)->where('ident_ended_at', '<', now()->subDays(self::DAYS))->get();
        foreach ($dry ? [] : $users as $user) {
            DB::transaction(function () use ($user): void {
                $link = IdentLogin::current($user);
                if ($link !== null && IdentityLinks::drop($link)) {
                    Audit::log(null, $user, 'identity.unlinked', ['provider' => IdentLogin::PROVIDER], 'ok', 'Löschfrist');
                    SecurityNotice::sendTo($user, SecurityNotice::IDENT_UNLINKED_ENDED);
                }
                $user->forceFill(['ident_ended_at' => null])->save();
            });
        }

        return $users->count();
    }

    /** Signierte Adresse der Seite zum Übernehmen oder Löschen, gültig bis zum Ende der Frist. */
    public static function url(User $user): string
    {
        return URL::temporarySignedRoute('account.resting', self::until($user) ?? now(), ['user' => $user->id, 'hash' => sha1($user->email)]);
    }

    private static function notify(User $user): void
    {
        if (! MailConnections::configured()) {
            return;
        }
        try {
            Mail::to($user->email)->send(new AccountResting(self::url($user), (string) self::until($user)?->format('d.m.Y'), Registration::open()));
        } catch (Throwable $e) {
            report($e);   // die Frist läuft trotzdem: Ohne Rolle der Schule fehlt der Grund, das Konto länger zu behalten
        }
    }
}
