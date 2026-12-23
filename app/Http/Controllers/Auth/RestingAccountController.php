<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Sso\RestingAccounts;
use App\Http\Controllers\Controller;
use App\Mail\ConfirmAdoption;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ruhendes Konto übernehmen oder löschen (#186, GR8): nur mit dem signierten Link aus der Mitteilung, der die E-Mail-Adresse
 * belegt. Der Aufruf allein ändert nichts (Vorschau von Mailprogrammen).
 */
class RestingAccountController extends Controller
{
    private const INVALID = 'Der Link ist abgelaufen oder ungültig.';

    public function show(string $user, string $hash): Response|RedirectResponse
    {
        $account = self::account($user, $hash);
        if ($account === null) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }

        return self::page($account, $hash);
    }

    /** Schritt 1 der Übernahme: Die eigene Adresse bestätigen. Dieselbe Antwort, auch wenn sie schon vergeben ist. */
    public function adopt(Request $request, string $user, string $hash): RedirectResponse
    {
        $account = self::account($user, $hash);
        if ($account === null || ! RestingAccounts::adoptable($account)) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }
        $new = mb_strtolower(trim((string) $request->validate(['email' => ['required', 'email', 'max:190']])['email']));
        if ($new === mb_strtolower($account->email)) {
            throw ValidationException::withMessages(['email' => 'Bitte eine eigene Adresse angeben, nicht die aus EduKSX-Ident.']);
        }
        if (! RestingAccounts::taken($new)) {
            $url = URL::temporarySignedRoute('account.resting.confirmed', now()->addMinutes(60), ['user' => $user, 'hash' => $hash, 'neu' => Crypt::encryptString($new)]);
            try {
                Mail::to($new)->send(new ConfirmAdoption($url));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return redirect('/anmelden')->with('status', 'Lässt sich das Konto mit dieser Adresse übernehmen, erhalten Sie dort in Kürze einen Link (60 Minuten gültig).');
    }

    /** Schritt 2: über den Link an die eigene Adresse. */
    public function confirmed(Request $request, string $user, string $hash): Response|RedirectResponse
    {
        $account = self::account($user, $hash);
        $email = self::address($request);
        if ($account === null || $email === null || ! RestingAccounts::adoptable($account)) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }

        return self::page($account, $hash, $email);
    }

    public function complete(Request $request, string $user, string $hash): RedirectResponse
    {
        $account = self::account($user, $hash);
        $email = self::address($request);
        if ($account === null || $email === null) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'beitraege' => ['boolean'],
            'datenschutz' => ['accepted'],
        ], ['datenschutz.accepted' => 'Bitte die Kenntnisnahme der Datenschutzerklärung bestätigen.']);
        if (! RestingAccounts::adopt($account, $email, (string) $data['first_name'], (string) $data['last_name'], (string) $data['password'], (bool) ($data['beitraege'] ?? false))) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }

        return redirect('/anmelden')->with('status', 'Das Konto gehört jetzt Ihnen. Sie können sich mit Ihrer eigenen E-Mail-Adresse und dem Passwort anmelden.');
    }

    public function destroy(string $user, string $hash): RedirectResponse
    {
        $account = self::account($user, $hash);
        if ($account === null) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }
        try {
            app(AccountManager::class)->delete($account, $account);
        } catch (AccessDenied $e) {
            return redirect('/anmelden')->withErrors(['email' => $e->getMessage()]);
        }

        return redirect('/anmelden')->with('status', 'Ihr Konto ist gelöscht.');
    }

    /** @param  string|null  $email  bestätigte eigene Adresse */
    private static function page(User $account, string $hash, ?string $email = null): Response
    {
        $signed = fn (string $route, array $more = []): string => URL::temporarySignedRoute($route, now()->addHour(), ['user' => $account->id, 'hash' => $hash, ...$more]);

        return response()->view('auth.account-resting', [
            'user' => $account,
            'deleteOn' => RestingAccounts::until($account)?->format('d.m.Y'),
            'adoptable' => RestingAccounts::adoptable($account),
            'email' => $email,
            'adoptUrl' => $email === null ? $signed('account.resting.adopt') : $signed('account.resting.complete', ['neu' => Crypt::encryptString($email)]),
            'deleteUrl' => $signed('account.resting.delete'),
        ])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    /** Bestätigte Adresse aus dem signierten Link. */
    private static function address(Request $request): ?string
    {
        try {
            return Crypt::decryptString($request->string('neu')->value());
        } catch (DecryptException) {
            return null;
        }
    }

    private static function account(string $id, string $hash): ?User
    {
        $account = User::query()->find($id);

        return $account !== null && hash_equals(sha1($account->email), $hash) && RestingAccounts::available($account) ? $account : null;
    }
}
