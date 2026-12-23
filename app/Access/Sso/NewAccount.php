<?php

namespace App\Access\Sso;

use App\Access\Audit;
use App\Access\RoleManager;
use App\Models\User;
use EduKSX\Core\Federation\ModuleAssignment;
use Illuminate\Support\Str;

/**
 * Neues Konto bei der ersten Anmeldung mit EduKSX-Ident (#185, Plan Etappe 2 R6 und R7). Vorname, Name und die bestätigte
 * E-Mail-Adresse kommen einmal beim Anlegen von Ident; spätere Änderungen dort überschreiben nichts. Ist die Adresse schon
 * vergeben, entsteht nichts und niemand wird verknüpft: Die Person sieht dieselbe Seite wie ohne Zuweisung (Auflage 134).
 */
final class NewAccount
{
    public const WELCOME = 'Willkommen! Ihr Konto im Glossary ist angelegt. Bitte Vorname und Name unter «Mein Konto» prüfen. '
        .'Hatten Sie schon ein Konto mit einer anderen E-Mail-Adresse? Dann löschen Sie dieses neue Konto, melden sich mit dem '
        .'bisherigen an und verknüpfen es dort mit EduKSX-Ident.';

    /** @param  array<string, ?string>  $profile */
    public static function possible(#[\SensitiveParameter] array $profile, ?ModuleAssignment $assignment): bool
    {
        $email = self::email($profile);

        return IdentRoles::enabled() && $assignment !== null && $email !== null && ! User::query()->where('email', $email)->exists();
    }

    /** @param  array<string, ?string>  $profile */
    public static function create(#[\SensitiveParameter] array $profile): User
    {
        $user = new User([
            'first_name' => mb_substr(trim((string) ($profile['given_name'] ?? '')), 0, 80),
            'last_name' => mb_substr(trim((string) ($profile['family_name'] ?? '')), 0, 80),
            'email' => (string) self::email($profile),
        ]);
        // kein eigenes Passwort: zufälliger, unbekannter Wert; setzen über «Passwort vergessen»
        $user->forceFill(['password' => Str::password(48), 'has_password' => false, 'status' => 'active', 'email_verified_at' => now()])->save();
        Audit::log($user, $user, 'account.registered', ['provider' => IdentLogin::PROVIDER]);
        app(RoleManager::class)->assignDefault($user, 'Registrierung (EduKSX-Ident)');

        return $user;
    }

    /**
     * Fehlt der Schlüssel, nennt Ident die Adresse nicht als bestätigt.
     *
     * @param  array<string, ?string>  $profile
     */
    private static function email(#[\SensitiveParameter] array $profile): ?string
    {
        $email = Str::lower(trim((string) ($profile['email'] ?? '')));

        return $email !== '' && mb_strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }
}
