<?php

namespace App\Access;

use App\Models\User;
use Illuminate\Validation\Rules\Password;

/**
 * Passwortregeln nach Plattform (KONZEPT-ANMELDUNG AN3, #585; NIST SP 800-63B-4): mindestens 15 Zeichen ohne zweiten
 * Faktor, 12 mit; bis 128 Zeichen; keine Zeichenklassen. Abgleich mit bekannten Lecks (externer Dienst) nur mit
 * GLOSSARY_PASSWORD_CHECK_EXTERNAL=true (Vorgabe aus, AN5).
 */
final class PasswordPolicy
{
    public const MIN_WITHOUT_SECOND_FACTOR = 15;

    public const MIN_WITH_SECOND_FACTOR = 12;

    public const MAX = 128;

    public static function minFor(?User $user): int
    {
        return $user !== null && $user->hasTwoFactor() ? self::MIN_WITH_SECOND_FACTOR : self::MIN_WITHOUT_SECOND_FACTOR;
    }

    /** Regel für das Passwort dieses Kontos (null = neues Konto, noch ohne zweiten Faktor). */
    public static function for(?User $user): Password
    {
        $rule = Password::min(self::minFor($user))->max(self::MAX);

        return (bool) config('glossary.password_check_external', false) ? $rule->uncompromised() : $rule;
    }

    /** Hinweis nach der Anmeldung, wenn das bisherige Passwort die Regel nicht mehr erfüllt (keine Sperre). */
    public static function weakNotice(User $user, string $plain): ?string
    {
        $min = self::minFor($user);
        if (mb_strlen($plain) >= $min) {
            return null;
        }

        return "Ihr Passwort ist kürzer als die neue Mindestlänge von {$min} Zeichen"
            .($user->hasTwoFactor() ? '' : ' (12 Zeichen mit zweitem Faktor)')
            .'. Bitte unter «Konto» ein längeres Passwort setzen.';
    }
}
