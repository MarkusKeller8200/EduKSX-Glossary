<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccountManager;
use App\Access\PasswordPolicy;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentRoles;
use App\Access\Sso\MicrosoftLogin;
use App\Access\Sso\NewAccount;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Registration;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Anmeldung der lokalen Konten (DEC-014): E-Mail und Passwort, höchstens 5 Versuche pro Minute je E-Mail und
 * Adresse; mit eingerichtetem zweitem Faktor folgt die Code-Abfrage (#11).
 */
class LoginController extends Controller
{
    /** Zurückgesetzter zweiter Faktor (#894, PP6): Vor dem neuen öffnet keine Anmeldung eine Sitzung. */
    public const USE_LINK = 'Ihr zweiter Faktor wurde zurückgesetzt. Richten Sie zuerst über den Link in der E-Mail einen neuen ein. Ist der Link abgelaufen, wenden Sie sich an die Administration.';

    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'registrierung' => Registration::open(),
            // «Passwort vergessen» braucht nur den Mailversand, nicht die offene Registrierung (#402)
            'passwortVergessen' => MailConnections::configured(),
            'microsoft' => app(MicrosoftLogin::class)->enabled(),
            'ident' => IdentLogin::enabled(),
            // ruht die Verknüpfung, nennt der Core den Grund und die Stelle (Core #453, VK9); sonst gilt der allgemeine Text
            'identFehler' => $request->session()->has(Federation::FAILURE),
            // ebenso, wenn kein neues Konto entstand (#826): Mit E-Mail und Passwort käme diese Person nicht weiter
            'identGrund' => collect(['eduksx::auth.federation_link_ambiguous', 'eduksx::auth.federation_account_failed', 'eduksx::auth.federation_organization_refused'])->map(fn (string $key): string => (string) __($key))->push(NewAccount::NO_EMAIL_TEXT)
                ->first(fn (string $text): bool => $text === $request->session()->get(Federation::FAILURE)),
            // gilt das Konto bei Ident hier nicht, führt ein Link dort zur Kontoauswahl (#891, Core #508)
            'identAnderesKonto' => $request->session()->get(Federation::OTHER_ACCOUNT),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower((string) $credentials['email']);
        // Drosselung aus eduksx/core (#699): 5 Fehlversuche je Konto und Adresse, 20 je Adresse, je 60 Sekunden; nach 10 in 15 Minuten ist
        // die Anmeldung mit Passwort für dieses Konto 15 Minuten gesperrt (Core #385), bei unbekannten Adressen ebenso
        $blocked = LoginThrottle::blockedFor($email, $request->ip());
        if ($blocked > 0) {
            throw ValidationException::withMessages([
                'email' => 'Zu viele Versuche. Bitte in '.($blocked > 90 ? (int) ceil($blocked / 60).' Minuten' : $blocked.' Sekunden').' nochmals.',
            ]);
        }

        $user = User::query()->where('email', $email)->first();
        if ($user === null || ! Hash::check((string) $credentials['password'], $user->password)) {
            LoginThrottle::hit($email, $request->ip(), $user === null ? null : (string) $user->id);
            event(new Failed('web', $user, ['email' => $email]));   // Metriken (#192); ohne Passwort

            throw ValidationException::withMessages(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        }
        LoginThrottle::clear($email, $request->ip());
        if ($user->isPending()) {
            RegisterController::sendConfirmation($user);

            throw ValidationException::withMessages(['email' => 'Bitte zuerst die E-Mail-Adresse bestätigen – der Link ist nochmals unterwegs.']);
        }
        if (! $user->maySignIn()) {
            throw ValidationException::withMessages(['email' => 'Anmeldung nicht möglich. Bitte an die Administration wenden.']);
        }
        if (AccountManager::mustUseLink($user)) {
            throw ValidationException::withMessages(['email' => self::USE_LINK]);
        }

        IdentLogin::forget($request);   // Reste einer angefangenen Anmeldung mit Ident gelten nicht für diese Sitzung

        // Passwort kürzer als die neue Regel (#585): nur Hinweis, keine Sperre
        $weak = PasswordPolicy::weakNotice($user, (string) $credentials['password']);

        // Zweiter Faktor eingerichtet → erst nach dem Code anmelden (#11)
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put(['login.id' => $user->id]);
            if ($weak !== null) {
                $request->session()->put('login.password_notice', $weak);
            }

            return redirect('/anmelden/code');
        }

        // Noch ohne zweiten Faktor: anmelden; wer privilegierte Rechte hat, muss ihn danach einrichten (#37)
        // ohne «Angemeldet bleiben» (#699): die Sitzung endet nach den Regeln von SessionTimeout (eduksx/core)
        Auth::login($user);
        $request->session()->regenerate();
        IdentRoles::signedInLocally($user);
        $user->forceFill(['last_login_on' => today(), 'inactivity_notice_sent_at' => null])->save();   // nur das Datum (Löschfristen, #39, #42)

        $response = $user->mayAdministrate() ? redirect()->intended('/admin') : redirect()->intended('/');

        return $weak !== null ? $response->with('status', $weak) : $response;
    }

    public function destroy(Request $request): SymfonyResponse
    {
        // Mit Ident angemeldet (#185): Core beendet zuerst die Sitzung hier (und protokolliert), dann folgt Ident
        if (IdentLogin::signsOut($request)) {
            return IdentLogin::logout($request);
        }
        Auth::guard('web')->logout();
        Federation::invalidate($request->session());   // samt neuem Token; behält den Vermerk zu einer offenen Sitzung bei Ident (#895)

        return redirect('/');
    }
}
