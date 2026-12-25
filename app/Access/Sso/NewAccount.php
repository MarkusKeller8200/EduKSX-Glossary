<?php

namespace App\Access\Sso;

use App\Access\Audit;
use App\Access\RoleManager;
use App\Models\User;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Federation\AccountNotice;
use EduKSX\Core\Federation\AccountOffer;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Neues Konto bei der ersten Anmeldung mit EduKSX-Ident (#185, Plan Etappe 2 R6 und R7). Den Ablauf führt der Core
 * (KONZEPT-ANMELDUNG FA8, #826): Die Anmeldung nennt weder Name noch Adresse; erst nach der bestätigten Hinweisseite holt eine
 * zweite Anfrage Vorname, Name und die bestätigte E-Mail-Adresse, einmal zum Anlegen. Spätere Änderungen in Ident überschreiben
 * nichts. Fehlt die Adresse oder ist sie vergeben, entsteht nichts und niemand wird verknüpft (Auflage 134).
 */
final class NewAccount
{
    /** Attribut der Anfrage: Die zweite Anfrage führt zu keinem Konto, es bleibt nur das Verknüpfen eines bestehenden. */
    public const LINK = 'ident.link_instead';

    /** Attribut der Anfrage: Ident nennt keine bestätigte Adresse, darum entsteht kein Konto */
    public const NO_EMAIL = 'ident.no_email';

    /** Fester Code im Sicherheitsprotokoll, ohne Angaben zur Person; die Systemseite zählt damit */
    public const NO_EMAIL_REASON = 'account_not_allowed';

    /** An wen sich die Person wendet (FA8) */
    public const NO_EMAIL_TEXT = 'Es wurde kein Konto angelegt: EduKSX-Ident nennt für Sie keine bestätigte E-Mail-Adresse. Bitte wenden Sie sich an die Stelle Ihrer Schule, die Ihr Konto bei EduKSX-Ident führt. Haben Sie im Glossary schon ein Konto, melden Sie sich mit E-Mail und Passwort an.';

    /** Die Person will ihr bestehendes Konto verknüpfen: Ablauf; bis dahin erscheint die Hinweisseite nicht nochmals */
    private const SESSION = 'ident.link_existing';

    private const MINUTES = 10;

    /** Texte der Hinweisseite (GR6); die Arten der Angaben nennt die Seite selbst, nie ihre Werte. */
    public static function notice(): AccountNotice
    {
        return new AccountNotice(
            purpose: 'Damit Sie unter eigenem Namen Vorschläge einreichen können. Die E-Mail-Adresse ist Ihr Anmeldename und dient Mitteilungen zu Ihren Vorschlägen und zum Konto sowie dazu, den Zugang wiederherzustellen.',
            visibleTo: 'Die Benutzerverwaltung des Glossary. Reichen Sie einen Vorschlag ein, sieht auch die Moderation Ihren Namen.',
            retention: 'Solange Sie das Konto nutzen. Führt Ihre Schule Sie nicht mehr, ruht es und wird nach '.RestingAccounts::DAYS.' Tagen gelöscht. Ohne Anmeldung löschen wir es nach '
                .RestingAccounts::INACTIVE_MONTHS.' Monaten, mit Vorankündigung per E-Mail.',
            rights: 'Auskunft und Löschung finden Sie jederzeit unter «Mein Konto».',
            correction: 'Vorname, Name und E-Mail-Adresse ändern Sie unter «Mein Konto». Die Angaben in EduKSX-Ident berichtigt Ihre Schule; Änderungen dort übernimmt das Glossary nicht.',
            privacyUrl: route('privacy', absolute: false),
        );
    }

    /**
     * @param  array<string, ?string>  $profile
     * @param  string|null  $replaced  Konto, das dieses ersetzt (#836): Seine Adresse wird dafür frei
     */
    public static function possible(#[\SensitiveParameter] array $profile, ?string $replaced = null): bool
    {
        $email = self::email($profile);

        return IdentRoles::enabled() && $email !== null && ! User::query()->where('email', $email)->when($replaced !== null, fn ($q) => $q->whereKeyNot($replaced))->exists();
    }

    /** @param  array<string, ?string>  $profile */
    public static function hasEmail(#[\SensitiveParameter] array $profile): bool
    {
        return self::email($profile) !== null;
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

    /** Wartet die Hinweisseite auf eine Antwort? Auch nach ihrem Ablauf, damit das Abbrechen noch bei Ident abmeldet. */
    public static function asking(Request $request): bool
    {
        return $request->session()->has(AccountOffer::SESSION);
    }

    /** Hinweisseite und Token der ersten Anfrage verwerfen. */
    public static function forget(Request $request): void
    {
        AccountOffer::close($request);
        IdentClaims::releaseHeld($request);
        $request->session()->forget(self::SESSION);
    }

    /** Bestehendes Konto verknüpfen: nur nach einer neuen Anmeldung bei Ident, nie mit der dort offenen Sitzung (Auflage 113). */
    public static function linkInstead(Request $request): Response
    {
        self::forget($request);
        IdentLogin::dropLink($request);
        $request->session()->put(self::SESSION, now()->addMinutes(self::MINUTES)->getTimestamp());

        return Federation::start($request, IdentLogin::PROVIDER, freshLogin: true, linkLabel: true);
    }

    /** Kommt die Person zum Verknüpfen zurück? Gilt einmal. */
    public static function linking(Request $request): bool
    {
        return (int) $request->session()->pull(self::SESSION) >= now()->getTimestamp();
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
