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
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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

    /** Anlass im Protokoll, wenn das Glossary die Verknüpfung nach der Frist selbst löst */
    public const CAUSE = 'period_ended';

    /** Konto aus Ident ohne Anmeldung: Löschung nach so vielen Monaten, mit Vorankündigung */
    public const INACTIVE_MONTHS = 12;

    /** So lange nach einer Sperre aus Ident hebt eine Anmeldung sie noch nicht auf */
    public const LOGIN_MINUTES = 10;

    /** Keine Meldung offen */
    public const NONE = ['ident_ended_at' => null, 'ident_last_ended_at' => null];

    public static function rests(User $user): bool
    {
        return $user->is_from_ident && $user->ident_ended_at !== null;
    }

    public static function until(User $user): ?CarbonImmutable
    {
        return $user->ident_ended_at?->addDays(self::DAYS);
    }

    /** Meldung von Ident: Sitzungen enden sofort; ein Konto aus Ident ruht. Eine Wiederholung verlängert die Frist nicht, nur ihr Zeitpunkt zählt ({@see self::wake()}). */
    public static function end(User $user): void
    {
        $rests = self::locked($user, function (User $user): bool {
            if ($user->ident_ended_at !== null) {
                $user->forceFill(['ident_last_ended_at' => now()])->save();

                return false;
            }
            // die Sperren bleiben leer: So bleibt unterscheidbar, ob zusätzlich die Verwaltung oder Ident gesperrt hat
            $user->forceFill(['ident_ended_at' => now(), 'ident_last_ended_at' => now()] + ($user->is_from_ident ? ['status' => 'blocked'] : []))->save();
            Audit::log(null, $user, 'account.ident_ended', null, 'ok', IdentLogin::LABEL);

            return $user->is_from_ident;
        });
        if ($rests === true) {
            self::notify($user);
        }
        app(AccountManager::class)->endSessions($user);
    }

    /**
     * Die eingeschränkte Bearbeitung ist aufgehoben: Die Frist beginnt neu, nach einer erneuten Einschränkung nur mit dem Rest der Nachfrist (#872). Während der Einschränkung ging keine Mitteilung
     * hinaus, und das Konto liess sich weder übernehmen noch löschen; sonst löschte es schon der nächste Lauf.
     *
     * @return bool true: Die Person erhielt die Mitteilung «Ihr Konto ruht»
     */
    public static function restart(User $user, int $days = self::DAYS): bool
    {
        $rests = DB::transaction(function () use ($user, $days): bool {
            $since = now()->subDays(self::DAYS - $days);
            // zuerst die Vermerke, wie der Core; er löscht nach dem Beginn, der dort steht
            $marks = IdentReconciliation::installed() ? DB::table(IdentReconciliation::MARKS)->where('account_id', (string) $user->id)->lockForUpdate()->pluck('id', 'organization_id') : collect();
            if (self::deletedInIdent($user)) {
                return false;   // in Ident gelöscht: keine neue Frist
            }

            return self::locked($user, function (User $user) use ($marks, $since): bool {
                if ($user->ident_ended_at === null) {
                    return false;
                }
                $user->forceFill(['ident_ended_at' => $since])->save();
                Audit::log(null, $user, 'account.ident_restarted', ['nachfrist_bis' => CarbonImmutable::parse($since)->addDays(self::DAYS)->toIso8601String()]);   // damit das mitgeteilte Datum eine Wiederherstellung übersteht
                if ($marks->has(IdentReconciliation::REST_SCOPE)) {
                    DB::table(IdentReconciliation::MARKS)->where('id', $marks->get(IdentReconciliation::REST_SCOPE))->update(['first_seen_at' => $since->utc()->toDateTimeString()]);
                }

                return $user->is_from_ident;
            }) === true;
        });

        return $rests && self::notify($user);
    }

    /** Gibt es dieses Konto in Ident nicht mehr, laut Abgleich oder nach einer zurückgehaltenen Meldung? */
    public static function deletedInIdent(User $user): bool
    {
        return IdentReconciliation::isSuspended((string) $user->id) || self::deletionHeld($user);
    }

    /** Hat Ident die Löschung gemeldet, und eine Schutzregel hielt sie zurück? */
    public static function deletionHeld(User $user): bool
    {
        return (IdentHeld::open()[(string) $user->id] ?? null) === IdentHeld::DELETE;
    }

    /**
     * Anmeldung über Ident mit gültiger Zuweisung: Das Konto gilt weiter. Eine Sperre der Verwaltung bleibt.
     *
     * @param  bool  $signedIn  die Person hat sich eben bei Ident angemeldet: Ident sperrt sie nicht mehr (MX13)
     * @return bool false: Das Konto gibt es nicht mehr (der Löschlauf war schneller)
     */
    public static function resume(User $user, bool $signedIn = false): bool
    {
        return self::locked($user, function (User $user) use ($signedIn): bool {
            // kurz nach der Meldung kann die Anmeldung noch von vorher stammen
            $lifts = $signedIn && $user->ident_blocked_at?->lte(now()->subMinutes(self::LOGIN_MINUTES)) === true;
            if ($lifts) {
                $user->forceFill(['ident_blocked_at' => null])->save();
                Audit::log(null, $user, 'account.ident_unblocked', null, 'ok', IdentLogin::LABEL);
            }
            if ($user->ident_ended_at !== null) {
                self::clear($user);
            }
            if ($lifts && ! $user->isBlocked() && $user->deletion_scheduled_at === null) {
                $user->forceFill(['status' => 'active'])->save();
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
        return self::rests($user) && self::until($user)?->isFuture() === true && ! $user->isBlocked()
            && $user->deletion_scheduled_at === null && ! $user->is_processing_restricted;
    }

    /**
     * Übernehmen gibt es nur, wo sich Personen selbst registrieren können (AN4), und nie, wenn es das Konto in Ident nicht mehr
     * gibt: Dahinter kann eine verlangte Löschung stehen (GR8). Löschen kann die Person es weiterhin sofort.
     */
    public static function adoptable(User $user): bool
    {
        return self::available($user) && Registration::open() && ! IdentReconciliation::isSuspended((string) $user->id);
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
        $adopt = function (User $user) use ($email, $firstName, $lastName, $password, $keepContributions): bool {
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
                'status' => 'active', 'is_from_ident' => false, 'email_verified_at' => now(), 'last_login_on' => today(), 'inactivity_notice_sent_at' => null,
                'privacy_notice_version' => (string) config('glossary.privacy_version'), 'privacy_notice_acknowledged_at' => now()] + self::NONE)->save();
            Audit::log($user, $user, 'account.ident_adopted', ['anonymisiert' => ! $keepContributions]);

            return true;
        };

        return DB::transaction(function () use ($user, $adopt): bool {
            // zuerst die Vermerke, wie der Core: Beendet der Abgleich das Ruhen gerade, wartet die Übernahme auf sein Ergebnis
            DB::table(IdentReconciliation::MARKS)->where('account_id', (string) $user->id)->lockForUpdate()->get(['id']);

            return self::locked($user, $adopt) === true;
        });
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
     * zurück; die Frist wirkt wieder nach dem Einschalten. Was der Abgleich als ausgetreten vermerkt, löscht der Core selbst nach
     * derselben Frist: Nur er kennt seine Notbremse ({@see self::reconciled()}).
     *
     * @return Builder<User>
     */
    public static function due(): Builder
    {
        return User::query()->when(! IdentRoles::enabled(), fn (Builder $q) => $q->whereRaw('1 = 0'))->where('is_from_ident', true)->where('is_processing_restricted', false)->where('ident_ended_at', '<', now()->subDays(self::DAYS))
            ->whereNotIn('id', self::reconciled(IdentReconciliation::REST_SCOPE));
    }

    /**
     * Konten, deren Frist der eingeschaltete Abgleich führt. Gibt es ein Konto aus Ident dort gar nicht mehr, bestätigt er den
     * Austritt nicht weiter: Dann führt sie wieder das Glossary, sonst bliebe es für immer im Ruhen. Hält die Notbremse, wartet
     * alles. Ein eigenes Konto behält in diesem Fall die Verknüpfung, sonst fiele mit ihr auch die Sperre weg.
     *
     * @return list<string>
     */
    private static function reconciled(string $scope): array
    {
        if (! IdentReconciliation::enabled()) {
            return [];
        }
        $marked = fn (string $scope): array => DB::table(IdentReconciliation::MARKS)->where('organization_id', $scope)->pluck('account_id')->map(strval(...))->filter(fn (string $id): bool => Str::isUuid($id))->all();
        $unknown = $marked(IdentReconciliation::ACCOUNT_SCOPE);

        return array_values(match (true) {
            $scope === IdentReconciliation::LINK_SCOPE => [...$marked($scope), ...$unknown],
            IdentReconciliation::openHolds() > 0 => $marked($scope),
            default => array_diff($marked($scope), $unknown),
        });
    }

    /**
     * Der Abgleich bestätigt die Konten als aktiv: Die Person arbeitet an einer anderen Schule (EduKSX-Core #495). Wer seit `$before`
     * noch einmal gemeldet wurde, ruht weiter, die Antwort könnte älter sein. Die Zeilen sind dabei gesperrt, eine gleichzeitige
     * Meldung wartet. Ein eigenes Konto ruht nicht; bei ihm endet nur die Frist bis zum Lösen der Verknüpfung.
     *
     * @param  list<string>  $ids
     * @return list<string> Konten, die wieder nutzbar sind; eine Sperre oder Löschung der Verwaltung bleibt
     */
    public static function wake(array $ids, CarbonImmutable $before): array
    {
        return DB::transaction(function () use ($ids, $before): array {
            $before = $before->setTimezone((string) config('app.timezone'))->toDateTimeString();   // `users` steht in der Zeitzone der Anwendung
            $users = User::query()->whereIn('id', array_filter($ids, Str::isUuid(...)))->whereNotNull('ident_ended_at')
                ->whereRaw('coalesce(ident_last_ended_at, ident_ended_at) < ?', [$before])->orderBy('id')->lockForUpdate()->get();

            return array_values($users->filter(self::clear(...))->map(fn (User $user): string => (string) $user->id)->all());
        });
    }

    /** Offene Meldung aufheben, bei gesperrter Zeile. true: Das Konto ruhte und ist wieder nutzbar. */
    private static function clear(User $user): bool
    {
        $wakes = self::rests($user) && ! $user->isBlocked() && $user->deletion_scheduled_at === null;
        $user->forceFill(self::NONE + ($wakes ? ['status' => 'active'] : []))->save();
        Audit::log(null, $user, 'account.ident_resumed', null, 'ok', IdentLogin::LABEL);

        return $wakes;
    }

    /**
     * Eigene Konten verlieren nach der Frist die Verknüpfung; Anzahl. Wie nach dem Abgleich verknüpft erst eine Freigabe neu, und für
     * diese Identität entsteht bis dahin kein neues Konto (KONZEPT-ANMELDUNG VK14 d, #834).
     */
    public static function unlinkDue(bool $dry): int
    {
        if (! IdentRoles::enabled()) {
            return 0;   // wie bei due()
        }
        $due = fn (): Builder => User::query()->where('is_from_ident', false)->where('is_processing_restricted', false)->where('ident_ended_at', '<', now()->subDays(self::DAYS))
            ->whereNotIn('id', self::reconciled(IdentReconciliation::LINK_SCOPE));
        $users = $due()->get();
        foreach ($dry ? [] : $users as $user) {
            self::locked($user, function (User $user) use ($due): null {
                if ($due()->whereKey($user->id)->doesntExist()) {
                    return null;
                }
                $link = IdentLogin::current($user);
                $identity = $link !== null ? DB::table(Federation::TABLE)->where('id', $link)->first(['issuer', 'subject']) : null;
                if ($identity !== null && IdentityLinks::drop((string) $link)) {
                    IdentityLinks::block((string) $identity->issuer, (string) $user->id, subject: (string) $identity->subject, involved: []);   // niemand hat gelöst, jede zweite Person darf bestätigen (#836)
                    Audit::log(null, $user, 'identity.unlinked', ['provider' => IdentLogin::PROVIDER, 'anlass' => self::CAUSE], 'ok', 'Löschfrist');
                    SecurityNotice::sendTo($user, SecurityNotice::IDENT_UNLINKED_ENDED);
                }
                $user->forceFill(self::NONE)->save();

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

    private static function notify(User $user): bool
    {
        if (! self::available($user) || ! MailConnections::configured()) {
            return false;   // gesperrt oder eingeschränkt: Weder Übernahme noch Frist gelten
        }
        try {
            Mail::to($user->email)->send(new AccountResting(self::url($user), (string) self::until($user)?->format('d.m.Y'), self::adoptable($user)));
        } catch (Throwable $e) {
            report($e);   // die Frist läuft trotzdem: Ohne Rolle der Schule fehlt der Grund, das Konto länger zu behalten

            return false;
        }

        return true;
    }
}
