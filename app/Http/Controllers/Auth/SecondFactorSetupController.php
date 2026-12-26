<?php

namespace App\Http\Controllers\Auth;

use App\Access\Audit;
use App\Glossary\TwoFactor;
use App\Http\Controllers\Controller;
use App\Mail\SecurityNotice;
use App\Models\User;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seite hinter dem Link «Zweiter Faktor zurückgesetzt» (#894, KONZEPT-ANMELDUNG PP6): Die Person richtet den neuen Faktor selbst ein, mit
 * ihrem Passwort oder dem Code, den ihr die Verwaltung persönlich gegeben hat. Die Seite nennt nie das Konto. Der Link steht im Pfad; darum
 * geht er in keinen Verweis (`Referrer-Policy`) und nicht ins Zugriffsprotokoll (Dockerfile).
 */
class SecondFactorSetupController extends Controller
{
    private const SESSION = 'factor_setup.secret';

    public const CODES = 'factor_setup.codes';

    private const EXPIRED = 'Der Link ist abgelaufen oder wurde schon verwendet. Bitte an die Administration wenden.';

    public function __construct(private readonly AccountManagement $management, private readonly TwoFactor $twoFactor) {}

    public function show(Request $request, string $token): Response
    {
        $state = $this->management->inspect($token);
        if ($state === null) {
            $request->session()->forget(self::SESSION);

            return redirect('/anmelden')->with('status', self::EXPIRED);
        }
        // nach einem falschen Code derselbe Schlüssel: Er steht schon in der App
        $secret = self::secret($request) ?? Totp::secret();
        $request->session()->put(self::SESSION, Crypt::encryptString($secret));

        Inertia::encryptHistory();
        $response = self::sealed(Inertia::render('auth/second-factor-setup', [
            'aktion' => $request->getPathInfo(),
            'braucht' => $state['needs'],
            'schluessel' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, 'Mein Konto'),   // ohne Adresse: Der Link allein verrät nicht, wessen Konto es ist
        ])->toResponse($request));
        $request->headers->set('Purpose', 'prefetch');   // sonst legte Laravel die Adresse mit dem Link als «vorherige Seite» in die Sitzung

        return $response;
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $here = $request->getPathInfo();   // ohne Verweis und ohne Eintrag in der Sitzung kennt Laravel die Seite nicht
        try {
            $data = $request->validate(['nachweis' => ['required', 'string', 'max:1000'], 'code' => ['required', 'string', 'max:20']]);
        } catch (ValidationException $e) {
            throw $e->redirectTo($here);
        }
        $secret = self::secret($request);
        if ($secret === null) {
            return redirect($here)->with('status', 'Die Seite war zu lange offen. Bitte den Schlüssel nochmals in die App aufnehmen.');
        }
        $codes = null;
        $account = null;
        try {
            $this->management->completeReset($token, (string) $data['nachweis'], function (string $accountId) use ($secret, $data, &$codes, &$account): void {
                $account = User::query()->findOrFail($accountId);
                $codes = $this->twoFactor->confirmSecret($account, $secret, (string) $data['code']);
                if ($codes === null) {
                    throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht. Uhrzeit des Handys prüfen und den aktuellen Code eingeben.']);
                }
                Audit::log($account, $account, 'mfa.enabled');
            });
        } catch (ValidationException $e) {
            // der Core nennt Link und Angabe zusammen; hier steht die Meldung beim Feld
            throw (isset($e->errors()['token']) ? ValidationException::withMessages(['nachweis' => $e->errors()['token']]) : $e)->redirectTo($here);
        }
        $request->session()->forget(self::SESSION);
        if ($account instanceof User) {
            SecurityNotice::sendTo($account, SecurityNotice::TWO_FACTOR_ENABLED);
        }

        return redirect()->route('second-factor.done')->with(self::CODES, $codes);
    }

    /** Wiederherstellungscodes zeigen, einmal und auf einer Adresse ohne Link. */
    public function done(Request $request): Response
    {
        $codes = $request->session()->get(self::CODES);
        if (! is_array($codes)) {
            return redirect('/anmelden');
        }

        Inertia::encryptHistory();

        return self::sealed(Inertia::render('auth/second-factor-done', ['codes' => $codes])->toResponse($request));
    }

    private static function secret(Request $request): ?string
    {
        $value = $request->session()->get(self::SESSION);

        return is_string($value) ? Crypt::decryptString($value) : null;
    }

    private static function sealed(Response $response): Response
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
