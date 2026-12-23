<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccountManager;
use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\LinkCheck;
use App\Access\Sso\NewAccount;
use App\Http\Controllers\Controller;
use App\Mail\SecurityNotice;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationAudit;
use EduKSX\Core\Federation\FederationFailed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        if (IdentLogin::current($user) !== null) {
            throw ValidationException::withMessages(['ident' => 'Ihr Konto ist schon mit EduKSX-Ident verknüpft. Lösen Sie zuerst die bisherige Verknüpfung.']);
        }
        if (($reason = IdentLinkEffects::blocksLinking($user)) !== null) {
            throw ValidationException::withMessages(['ident' => $reason]);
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

    /** Vor dem Verknüpfen: mit welchem Konto von Ident (#808)? */
    public function linkCheck(Request $request): Response
    {
        $label = LinkCheck::label($request);

        return $label !== null
            ? response()->view('auth.ident-link-check', ['label' => $label])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private')
            : redirect('/konto');
    }

    public function confirmLinkCheck(Request $request): Response
    {
        return $this->continueAtIdent($request, fn (): string => LinkCheck::confirm($request));
    }

    /** Anderes Konto von Ident verwenden: neue Anmeldung dort, keine Verknüpfung. */
    public function otherLinkCheck(Request $request): Response
    {
        return $this->continueAtIdent($request, fn (): string => IdentLogin::linkOther($request, $this->currentUser($request)));
    }

    public function cancelLinkCheck(Request $request): Response
    {
        LinkCheck::forget($request);

        return redirect('/konto')->with('status', 'Nicht verknüpft. Beim Abmelden im Glossary werden Sie auch bei EduKSX-Ident abgemeldet.');
    }

    /** @param  Closure(): string  $location */
    private function continueAtIdent(Request $request, Closure $location): Response
    {
        if (LinkCheck::label($request) === null) {
            return redirect('/konto')->withErrors(['ident' => 'Die Bestätigung ist abgelaufen. Bitte das Verknüpfen neu starten.']);
        }
        abort_if($this->currentUser($request)->is_processing_restricted, 423, 'Die Bearbeitung dieses Kontos ist eingeschränkt.');
        try {
            return redirect()->away($location());
        } catch (FederationFailed) {
            return redirect()->route('ident.link-check')->withErrors(['ident' => 'EduKSX-Ident antwortet nicht. Bitte später nochmals versuchen.']);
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

    /**
     * Verknüpfung lösen (Core #453): nur die eigene, mit Passwort und eingerichtetem zweitem Faktor und solange das Passwort
     * als Anmeldung bleibt. Sitzungen über Ident enden, auch die laufende.
     */
    public function unlink(Request $request, string $link): Response
    {
        $user = $this->currentUser($request);
        $own = DB::table(Federation::TABLE)->where('id', $link)->where('account_id', (string) $user->id);
        abort_unless($own->exists(), 404);
        $data = $request->validate(['password' => ['required', 'string', 'max:1000'], 'code' => ['nullable', 'string', 'max:20']]);
        if (! $user->has_password) {
            throw ValidationException::withMessages(['ident' => 'Das ist die letzte Anmeldemethode. Zuerst ein Passwort setzen («Passwort vergessen»).']);
        }
        if ($user->needsTwoFactor() && ! $user->hasTwoFactor()) {
            throw ValidationException::withMessages(['ident' => 'Zum Lösen zuerst den zweiten Faktor einrichten.']);
        }
        $this->confirm($user, (string) $data['password'], $user->hasTwoFactor() ? (string) ($data['code'] ?? '') : null);
        if ($link !== IdentLogin::current($user)) {
            return $this->unlinkFormer($request, $user, $link);
        }
        if ($user->hasTwoFactor()) {
            StepUp::confirmed($request);   // eben bestätigt; der Core nähme denselben Code nicht ein zweites Mal
        }
        try {
            LinkManagement::unlinkOwn($request, IdentLogin::PROVIDER, (string) $data['password']);
        } catch (FederationFailed $e) {
            throw ValidationException::withMessages(['ident' => $e->reason === 'unlink_by_management'
                ? 'Diese Verknüpfung löst nur die Benutzerverwaltung. Bitte wenden Sie sich dorthin.'
                : 'Die Verknüpfung liess sich nicht lösen. Bitte später nochmals versuchen.']);
        }
        SecurityNotice::sendTo($user, SecurityNotice::IDENT_UNLINKED);
        if (IdentLogin::signsOut($request)) {
            return IdentLogin::logout($request);   // diese Sitzung stammt aus der Verknüpfung; auch bei Ident abmelden
        }

        return back()->with('status', 'Verknüpfung mit '.IdentLogin::LABEL.' gelöst.');
    }

    /**
     * Verknüpfung mit einem früheren Aussteller oder bei ausgeschalteter Anbindung lösen: Dafür kennt der Core keinen
     * Anbieter mehr (P27 Auflagen 141, 143). Woher eine Sitzung stammt, ist dann nicht sicher; alle des Kontos enden.
     */
    private function unlinkFormer(Request $request, User $user, string $link): Response
    {
        DB::transaction(function () use ($user, $link): void {
            DB::table(Federation::TABLE)->where('id', $link)->where('account_id', (string) $user->id)->delete();
            FederationAudit::link('identity.unlinked', IdentLogin::PROVIDER, (string) $user->id, new Actor('user', (string) $user->id), 'self');
            app(AccountManager::class)->endSessions($user);
        });
        SecurityNotice::sendTo($user, SecurityNotice::IDENT_UNLINKED);
        IdentLogin::forget($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/anmelden')->with('status', 'Verknüpfung mit '.IdentLogin::LABEL.' gelöst. Bitte neu anmelden.');
    }

    /** Nach dem Abmelden: Hinweis, dass die Sitzung bei Ident noch offen sein kann (Core #456). */
    public function signedOut(Request $request): Response
    {
        return IdentLogin::signedOut($request);
    }

    /** Hinweis vor dem Anlegen eines Kontos bei der ersten Anmeldung (#185, GR6). */
    public function newAccount(Request $request): Response
    {
        return $request->user() === null && NewAccount::asking($request)
            ? response()->view('auth.ident-new-account')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private')
            : redirect('/anmelden');
    }

    public function confirmNewAccount(Request $request): Response
    {
        if ($request->user() !== null || ! NewAccount::asking($request)) {
            return redirect('/anmelden')->withErrors(['email' => 'Die Bestätigung ist abgelaufen. Bitte neu mit EduKSX-Ident anmelden.']);
        }
        try {
            return NewAccount::confirm($request);
        } catch (FederationFailed) {
            return redirect('/anmelden')->withErrors(['email' => 'EduKSX-Ident antwortet nicht. Bitte später nochmals versuchen.']);
        }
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
