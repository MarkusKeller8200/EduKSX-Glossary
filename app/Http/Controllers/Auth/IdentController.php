<?php

namespace App\Http\Controllers\Auth;

use App\Access\Audit;
use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentLogin;
use App\Http\Controllers\Controller;
use App\Mail\SecurityNotice;
use App\Models\User;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * EduKSX-Ident in «Mein Konto» (#185): verknüpfen und lösen. Anmeldung und Rückkehr laufen über die Routen von
 * eduksx/core.
 */
class IdentController extends Controller
{
    public function __construct(private readonly FederatedAccounts $accounts) {}

    /** Verknüpfen vorbereiten: Passwort und, falls eingerichtet oder nötig, zweiten Faktor bestätigen, danach zu Ident. */
    public function startLink(Request $request): Response
    {
        abort_unless(IdentLogin::enabled(), 404);
        $user = $this->currentUser($request);
        abort_if($user->is_processing_restricted, 423, 'Die Bearbeitung dieses Kontos ist eingeschränkt.');
        $data = $request->validate(['password' => ['required', 'string', 'max:1000'], 'code' => ['nullable', 'string', 'max:20']]);
        if (! $user->has_password) {
            throw ValidationException::withMessages(['ident' => 'Zum Verknüpfen zuerst ein eigenes Passwort setzen («Passwort vergessen»).']);
        }
        if ($user->needsTwoFactor() && ! $user->hasTwoFactor()) {
            throw ValidationException::withMessages(['ident' => 'Zum Verknüpfen zuerst den zweiten Faktor einrichten.']);
        }
        if (! IdentLogin::reachable()) {
            throw ValidationException::withMessages(['ident' => 'EduKSX-Ident antwortet nicht. Bitte später nochmals versuchen.']);
        }
        $this->confirm($user, (string) $data['password'], $user->hasTwoFactor() ? (string) ($data['code'] ?? '') : null);
        try {
            // volle Seitennavigation: die Adresse liegt bei Ident
            return Inertia::location(IdentLogin::startLink($request, $user));
        } catch (FederationFailed) {
            throw ValidationException::withMessages(['ident' => 'EduKSX-Ident antwortet nicht. Bitte später nochmals versuchen.']);
        }
    }

    /** Erprobung auf test (Core #402, #405): zweiten Faktor bei Ident frisch bestätigen. */
    public function confirmAtIdent(Request $request): Response
    {
        abort_unless((IdentLogin::trialState($request, $this->currentUser($request))['moeglich'] ?? false) === true, 404);
        IdentLogin::dropLink($request);
        $request->session()->put(IdentLogin::SESSION_CONFIRMING, true);

        return Inertia::location(route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]));
    }

    /** Verknüpfung lösen: nur die eigene, mit Passwort und solange das Passwort als Anmeldung bleibt. */
    public function unlink(Request $request, string $link): RedirectResponse
    {
        $user = $this->currentUser($request);
        $own = DB::table(Federation::TABLE)->where('id', $link)->where('account_id', (string) $user->id);
        abort_unless($own->exists(), 404);
        $data = $request->validate(['password' => ['required', 'string', 'max:1000']]);
        if (! $user->has_password) {
            throw ValidationException::withMessages(['ident' => 'Das ist die letzte Anmeldemethode. Zuerst ein Passwort setzen («Passwort vergessen»).']);
        }
        $this->confirm($user, (string) $data['password'], null);
        $own->delete();
        IdentLogin::dropClaims($request);
        Audit::log($user, $user, 'identity.unlinked', ['provider' => IdentLogin::PROVIDER]);
        SecurityNotice::sendTo($user, SecurityNotice::IDENT_UNLINKED);

        return back()->with('status', 'Verknüpfung mit '.IdentLogin::LABEL.' gelöst.');
    }

    /** Auf der Bestätigungsseite abbrechen: nichts verknüpfen und bei Ident abmelden (geteiltes Gerät). */
    public function abort(Request $request): Response
    {
        return IdentLogin::abortLink($request);
    }

    /** Passwort und, wenn verlangt, zweiten Faktor prüfen; höchstens 5 Fehlversuche je Konto in 5 Minuten. */
    private function confirm(User $user, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $code): void
    {
        $key = 'ident-link|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['ident' => 'Zu viele Versuche. Bitte in '.RateLimiter::availableIn($key).' Sekunden nochmals.']);
        }
        if (! $this->accounts->verifyPassword($user, $password)) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages(['ident' => 'Das Passwort stimmt nicht.']);
        }
        if ($code !== null && ! $this->accounts->verifySecondFactor($user, $code)) {
            RateLimiter::hit($key, 300);

            throw ValidationException::withMessages(['ident' => 'Der Code stimmt nicht.']);
        }
        RateLimiter::clear($key);
    }
}
