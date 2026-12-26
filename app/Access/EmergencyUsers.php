<?php

namespace App\Access;

use App\Models\User;
use App\Support\CoreBackup;
use Closure;

/**
 * Zwei Notfallkonten ohne Person für den Ausfall von EduKSX-Ident (#893, KONZEPT-ANMELDUNG NK1 bis NK6). Ablauf, Protokoll und Meldung
 * führt der Core (`eduksx:notfallkonto`); hier liegen Speichern, Sperren und Löschen in `users`.
 *
 * Kein anderer Weg ändert diese Konten: {@see self::assertUnchanged()} weist jede Änderung ausserhalb von {@see self::change()} ab,
 * gleich woher sie kommt. Ein Notfallkonto hat keine Rolle: Anmelden geht, Rechte folgen erst mit dem Umschalten des
 * Anmeldemodus (#202).
 */
final class EmergencyUsers
{
    /** Diese Felder ändert auch die Anmeldung selbst. */
    private const BY_LOGIN = ['last_login_on', 'inactivity_notice_sent_at', 'two_factor_last_step', 'remember_token', 'updated_at'];

    private const REFUSED = 'Ein Notfallkonto lässt sich nur auf dem Server mit «eduksx:notfallkonto» ändern.';

    private static bool $changing = false;

    public static function find(int $number): ?User
    {
        return User::query()->where('emergency_number', $number)->first();
    }

    public static function store(int $number, string $login, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $totpSecret, int $totpStep): User
    {
        $user = self::find($number) ?? new User;
        self::change(fn (): bool => $user->forceFill([
            'emergency_number' => $number,
            'first_name' => 'Notfallkonto',
            'last_name' => (string) $number,
            'email' => $login,
            'password' => $password,   // Cast `hashed`
            'has_password' => true,
            'status' => 'active',
            'blocked_at' => null,
            'two_factor_secret' => $totpSecret,   // Cast `encrypted`
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $totpStep,
            'two_factor_recovery_codes' => null,
        ])->save());
        app(AccountManager::class)->endSessions($user);

        return $user;
    }

    public static function lock(User $user): void
    {
        self::change(fn (): bool => $user->forceFill(['status' => 'blocked', 'blocked_at' => now()])->save());
        app(AccountManager::class)->endSessions($user);
    }

    public static function remove(User $user): void
    {
        CoreBackup::recordAccount((string) $user->id, 'request');   // nicht beschreibbar = Abbruch, wie bei jedem Konto
        app(AccountManager::class)->endSessions($user);
        self::change(fn (): ?bool => $user->delete());
    }

    /**
     * Änderung an einem Notfallkonto zulassen: nur für die Schritte des Core und nach dem Zurückspielen einer Sicherung.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function change(Closure $work): mixed
    {
        $before = self::$changing;
        self::$changing = true;
        try {
            return $work();
        } finally {
            self::$changing = $before;
        }
    }

    /** Vor jedem Speichern und Löschen eines Kontos ({@see User::booted()}). */
    public static function assertUnchanged(User $user, bool $deleting = false): void
    {
        if (self::$changing || ($user->getOriginal('emergency_number') === null && $user->emergency_number === null)) {
            return;
        }
        if ($deleting || array_diff(array_keys($user->getDirty()), self::BY_LOGIN) !== []) {
            throw new AccessDenied(self::REFUSED);
        }
    }

    /** Verständliche Ablehnung, bevor eine Aktion der Verwaltung beginnt. */
    public static function assertNot(?User $target): void
    {
        if ($target?->isEmergency() === true) {
            throw new AccessDenied(self::REFUSED);
        }
    }
}
