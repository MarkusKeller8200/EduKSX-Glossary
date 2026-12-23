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
use Closure;
use EduKSX\Core\Events\IdentReconciliation;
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
        $rests = self::locked($user, function (User $user): bool {
            if ($user->ident_ended_at !== null) {
                return false;
            }
            // `blocked_at` bleibt leer: So bleibt unterscheidbar, ob zusätzlich die Verwaltung oder Ident gesperrt hat
            $user->forceFill(['ident_ended_at' => now()] + ($user->is_from_ident ? ['status' => 'blocked'] : []))->save();
            Audit::log(null, $user, 'account.ident_ended', null, 'ok', IdentLogin::LABEL);

            return $user->is_from_ident;
        });
        if ($rests === true) {
            self::notify($user);
        }
        app(AccountManager::class)->endSessions($user);
    }

    /**
     * Anmeldung über Ident mit gültiger Zuweisung: Das Konto gilt weiter. Eine Sperre der Verwaltung bleibt.
     *
     * @return bool false: Das Konto gibt es nicht mehr (der Löschlauf war schneller)
     */
    public static function resume(User $user): bool
    {
        return self::locked($user, function (User $user): bool {
            if ($user->ident_ended_at !== null) {
                $wakes = self::rests($user) && $user->blocked_at === null && $user->deletion_scheduled_at === null;
                $user->forceFill(['ident_ended_at' => null] + ($wakes ? ['status' => 'active'] : []))->save();
                Audit::log(null, $user, 'account.ident_resumed', null, 'ok', IdentLogin::LABEL);
            }

            return true;
        }) === true;
    }

    /**
     * Mit dem aktuellen, gesperrten Stand des Kontos arbeiten: Anmeldung, Übernahme, Sperre, Meldung von Ident und
     * Löschlauf können sich überschneiden. null, wenn es das Konto nicht mehr gibt.
     *
     * @template T
     *
     * @param  Closure(User): T  $work
     * @return T|null
     */
    public static function locked(User $user, Closure $work): mixed
    {
        $result = DB::transaction(function () use ($user, $work): mixed {
            $fresh = User::query()->whereKey($user->id)->lockForUpdate()->first();

            return $fresh !== null ? $work($fresh) : null;
        });
        if ($result !== null) {
            $user->refresh();
        }

        return $result;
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
     * eigenem Passwort und einer eigenen, eben bestätigten Adresse an: Das Postfach aus Ident gehört meist der Schule. Das
     * Glossary meldet ihr die Übernahme nicht.
     *
     * @return bool false: inzwischen nicht mehr übernehmbar
     */
    public static function adopt(User $user, string $email, string $firstName, string $lastName, #[\SensitiveParameter] string $password, bool $keepContributions): bool
    {
        return self::locked($user, function (User $user) use ($email, $firstName, $lastName, $password, $keepContributions): bool {
            if (! self::adoptable($user) || self::taken($email)) {
                return false;
            }
            if (! $keepContributions) {
                self::forgetContributions($user);   // vor dem neuen Namen: Bezeichnungen in Revisionen tragen den bisherigen
            }
            if (IdentityLinks::forgetAccount((string) $user->id) > 0) {
                Audit::log($user, $user, 'identity.unlinked', ['provider' => IdentLogin::PROVIDER]);   // hält nach dem Zurückspielen einer Sicherung
            }
            IdentReconciliation::forgetAccount((string) $user->id);
            DB::table('user_identities')->where('user_id', $user->id)->delete();   // auch ein Microsoft-Konto der Schule öffnet es nicht mehr
            $user->forceFill(['email' => $email, 'first_name' => $firstName, 'last_name' => $lastName, 'password' => $password, 'has_password' => true,
                'status' => 'active', 'is_from_ident' => false, 'ident_ended_at' => null, 'email_verified_at' => now(), 'last_login_on' => today(), 'inactivity_notice_sent_at' => null,
                'privacy_notice_version' => (string) config('glossary.privacy_version'), 'privacy_notice_acknowledged_at' => now()])->save();
            Audit::log($user, $user, 'account.ident_adopted', ['anonymisiert' => ! $keepContributions]);

            return true;
        }) === true;
    }

    /** Gehört die Adresse schon zu einem Konto, auch zu diesem? */
    public static function taken(string $email): bool
    {
        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->exists();
    }

    /** Vorschläge und Änderungen ohne Bezug zur Person. */
    public static function forgetContributions(User $user): void
    {
        Journal::forget($user);
        ProposalService::forget($user);
    }

    /** Ist die Frist wirklich abgelaufen? Mit Sperre: Wer während des Löschlaufs zurückkehrt, behält das Konto. */
    public static function deleteIfDue(User $user, Closure $delete): void
    {
        self::locked($user, function (User $user) use ($delete): null {
            if (self::due()->whereKey($user->id)->exists()) {
                $delete($user);
            }

            return null;
        });
    }

    /**
     * Konten, deren Frist abgelaufen ist. Ohne Rollen aus Ident keine: Dann holt auch eine gültige Anmeldung kein Konto
     * zurück; die Frist wirkt wieder nach dem Einschalten.
     *
     * @return Builder<User>
     */
    public static function due(): Builder
    {
        return User::query()->when(! IdentRoles::enabled(), fn (Builder $q) => $q->whereRaw('1 = 0'))->where('is_from_ident', true)->where('is_processing_restricted', false)->where('ident_ended_at', '<', now()->subDays(self::DAYS));
    }

    /** Eigene Konten verlieren nach der Frist die Verknüpfung; Anzahl. */
    public static function unlinkDue(bool $dry): int
    {
        if (! IdentRoles::enabled()) {
            return 0;   // wie bei due()
        }
        $due = fn (): Builder => User::query()->where('is_from_ident', false)->where('is_processing_restricted', false)->where('ident_ended_at', '<', now()->subDays(self::DAYS));
        $users = $due()->get();
        foreach ($dry ? [] : $users as $user) {
            self::locked($user, function (User $user) use ($due): null {
                if ($due()->whereKey($user->id)->doesntExist()) {
                    return null;
                }
                $link = IdentLogin::current($user);
                if ($link !== null && IdentityLinks::drop($link)) {
                    Audit::log(null, $user, 'identity.unlinked', ['provider' => IdentLogin::PROVIDER], 'ok', 'Löschfrist');
                    SecurityNotice::sendTo($user, SecurityNotice::IDENT_UNLINKED_ENDED);
                }
                $user->forceFill(['ident_ended_at' => null])->save();

                return null;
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
        if (! self::available($user) || ! MailConnections::configured()) {
            return;   // gesperrt oder eingeschränkt: Weder Übernahme noch Frist gelten
        }
        try {
            Mail::to($user->email)->send(new AccountResting(self::url($user), (string) self::until($user)?->format('d.m.Y'), Registration::open()));
        } catch (Throwable $e) {
            report($e);   // die Frist läuft trotzdem: Ohne Rolle der Schule fehlt der Grund, das Konto länger zu behalten
        }
    }
}
