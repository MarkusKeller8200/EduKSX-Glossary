<?php

namespace App\Http\Controllers\Auth;

use App\Access\Audit;
use App\Access\RoleManager;
use App\Http\Controllers\Controller;
use App\Mail\ConfirmRegistration;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Support\Registration;
use EduKSX\Core\Spam\SpamGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Selbstregistrierung mit Double-Opt-in (#41, docs/KONZEPT-BENUTZER.md 5.1): Spam-Schutz, Kenntnisnahme der
 * Datenschutzerklärung, Bestätigungslink 60 Minuten. Nur mit eingerichtetem Mailversand. Die Antwort verrät nicht,
 * ob eine Adresse schon ein Konto hat.
 */
class RegisterController extends Controller
{
    /** Gleiche Meldung für neue und bekannte Adressen. */
    private const SENT = 'Fast geschafft: Wir haben einen Bestätigungslink an die angegebene Adresse gesendet (60 Minuten gültig).';

    public function __construct(private readonly RoleManager $roles) {}

    public function create(): Response
    {
        abort_unless(Registration::open(), 404);

        return Inertia::render('auth/register', [
            // Spam-Schutz aus Core (#739): Vorgabe Honeypot ohne externen Dienst, Turnstile nur nach Freigabe je Instanz
            'spam' => SpamGuard::fields(),
            'datenschutzVersion' => (string) config('glossary.privacy_version'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Registration::open(), 404);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'datenschutz' => ['accepted'],
            'news' => ['boolean'],
        ], [
            'datenschutz.accepted' => 'Bitte die Kenntnisnahme der Datenschutzerklärung bestätigen.',
        ]);
        // Laravel macht aus dem leeren Honeypot-Feld null (ConvertEmptyStringsToNull); SpamGuard erwartet '' (Core #380)
        if ($request->exists(SpamGuard::HONEYPOT_FIELD) && $request->input(SpamGuard::HONEYPOT_FIELD) === null) {
            $request->merge([SpamGuard::HONEYPOT_FIELD => '']);
        }
        SpamGuard::check($request);

        $email = strtolower((string) $data['email']);
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            $user = new User([
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'email' => $email,
                'password' => $data['password'],
            ]);
            $user->forceFill([
                'status' => 'pending',
                'privacy_notice_version' => (string) config('glossary.privacy_version'),
                'privacy_notice_acknowledged_at' => now(),
                // News (#169): freiwillig, Vorgabe nein; Antwort mit Zeitpunkt
                'has_news_opt_in' => (bool) ($data['news'] ?? false),
                'news_answered_at' => now(),
            ])->save();
            Audit::log($user, $user, 'account.registered');
            $this->roles->assignDefault($user, 'Registrierung');
            $this->sendConfirmation($user);
        } elseif ($user->isPending()) {
            $this->sendConfirmation($user);   // Link erneut senden, Angaben nicht überschreiben
        }
        // bestehendes aktives Konto: nichts verraten, nichts ändern

        return redirect('/anmelden')->with('status', self::SENT);
    }

    /** Bestätigungslink (signiert, 60 Minuten). */
    public function verify(Request $request, string $user, string $hash): RedirectResponse
    {
        $account = User::query()->find($user);
        if ($account === null || ! hash_equals(sha1($account->email), $hash)) {
            return redirect('/anmelden')->withErrors(['email' => 'Der Link ist ungültig. Bitte nochmals registrieren.']);
        }
        $invited = [];
        if ($account->isPending()) {
            $account->forceFill(['status' => 'active', 'email_verified_at' => now()])->save();
            Audit::log($account, $account, 'account.verified');
            // Einladung an diese Adresse: kein automatischer Beitritt mehr, die Person nimmt sie selbst an (#461,
            // P9 Auflage 44); über die Domain nur ein Vorschlag unter «Meine Organisation» (RO14 SG5)
            $invited = app(OrganizationService::class)->pendingInvitationNames($account);
        }

        return redirect('/anmelden')->with('status', 'E-Mail-Adresse bestätigt. Sie können sich jetzt anmelden.'
            .($invited !== [] ? ' Einladung in die Organisation «'.implode('», «', $invited).'» – nach der Anmeldung unter «Mein Konto → Meine Organisation» annehmen oder ablehnen.' : ''));
    }

    /** Bestätigungslink senden; ein Ausfall des Mailversands blockiert die Registrierung nicht. */
    public static function sendConfirmation(User $user): void
    {
        $url = URL::temporarySignedRoute('register.verify', now()->addMinutes(60), [
            'user' => $user->id, 'hash' => sha1($user->email),
        ]);
        try {
            Mail::to($user->email)->send(new ConfirmRegistration($url));
        } catch (Throwable $e) {
            Log::warning('Bestätigungsmail fehlgeschlagen', ['exception' => $e::class, 'message' => $e->getMessage()]);
        }
    }
}
