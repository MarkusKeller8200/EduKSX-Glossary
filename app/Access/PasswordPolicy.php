<?php

namespace App\Access;

use App\Models\User;
use EduKSX\Core\Auth\PasswordRules;
use Illuminate\Validation\Rules\Password;

/**
 * Passwortregeln nach Plattform (KONZEPT-ANMELDUNG AN3, #585; NIST SP 800-63B-4). Seit #695 aus eduksx/core
 * (`Auth\PasswordRules`): mindestens 15 Zeichen ohne zweiten Faktor, 12 mit; bis 128 Zeichen; keine Zeichenklassen;
 * Sperrliste bekannter Passwörter (Datei in EDUKSX_PASSWORD_BLOCKLIST). Abgleich mit bekannten Lecks (externer Dienst)
 * nur mit der Einstellung «auth.password_breach_check» bzw. GLOSSARY_PASSWORD_CHECK_EXTERNAL=true (Vorgabe aus, AN5).
 *
 * Im Glossary bleiben die Auswahl nach Konto (minFor, for) und der Hinweis nach der Anmeldung (weakNotice).
 */
final class PasswordPolicy
{
    public const MIN_WITHOUT_SECOND_FACTOR = PasswordRules::MIN_WITHOUT_SECOND_FACTOR;

    public const MIN_WITH_SECOND_FACTOR = PasswordRules::MIN_WITH_SECOND_FACTOR;

    public const MAX = PasswordRules::MAX;

    public static function minFor(?User $user): int
    {
        return $user !== null && $user->hasTwoFactor() ? self::MIN_WITH_SECOND_FACTOR : self::MIN_WITHOUT_SECOND_FACTOR;
    }

    /** Regel für das Passwort dieses Kontos (null = neues Konto, noch ohne zweiten Faktor). */
    public static function for(?User $user): Password
    {
        return PasswordRules::rule($user !== null && $user->hasTwoFactor());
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
