<?php

namespace App\Access\Sso;

use App\Access\Audit;
use App\Access\RoleManager;
use App\Models\User;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\ModuleAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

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

    /** Hinweis vor dem Anlegen: für welche Identität er gilt, bis wann und ob die Person zugestimmt hat (GR6) */
    private const SESSION = 'ident.new_account';

    private const MINUTES = 10;

    /** Hat genau diese Person das Anlegen eben bestätigt? Gilt einmal; auf einem geteilten Gerät nie für eine andere. */
    public static function confirmed(Request $request, Identity $identity): bool
    {
        $state = $request->session()->pull(self::SESSION);

        return is_array($state) && ($state['confirmed'] ?? false) === true && (int) ($state['until'] ?? 0) >= now()->getTimestamp()
            && hash_equals(self::reference($identity), (string) ($state['reference'] ?? ''));
    }

    /** Zuerst der Hinweis: Bis zur Bestätigung bleibt nur ein Prüfwert in der Sitzung, keine Angabe aus Ident. */
    public static function ask(Request $request, Identity $identity): Response
    {
        $request->session()->put(self::SESSION, ['reference' => self::reference($identity), 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);

        return redirect()->route('ident.new-account');
    }

    public static function asking(Request $request): bool
    {
        $state = $request->session()->get(self::SESSION);

        return is_array($state) && (int) ($state['until'] ?? 0) >= now()->getTimestamp();
    }

    /** Bestätigt: zurück zu Ident, wo die Sitzung offen ist. Die Angaben kommen dann neu und werden nirgends zwischengelagert. */
    public static function confirm(Request $request): Response
    {
        $request->session()->put(self::SESSION, ['confirmed' => true] + (array) $request->session()->get(self::SESSION));

        return Federation::start($request, IdentLogin::PROVIDER);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION);
    }

    private static function reference(Identity $identity): string
    {
        return hash_hmac('sha256', $identity->issuer.'|'.$identity->subject, (string) config('app.key'));
    }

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
        $user->forceFill(['password' => Str::password(48), 'has_password' => false, 'status' => 'active', 'email_verified_at' => now(), 'is_from_ident' => true])->save();
        Audit::log(null, $user, 'account.ident_created', ['provider' => IdentLogin::PROVIDER], 'ok', IdentLogin::LABEL);   // GR9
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
