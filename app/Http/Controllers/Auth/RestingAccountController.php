<?php

namespace App\Http\Controllers\Auth;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Sso\RestingAccounts;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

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
        $signed = fn (string $route): string => URL::temporarySignedRoute($route, now()->addHour(), ['user' => $user, 'hash' => $hash]);

        return response()->view('auth.account-resting', [
            'user' => $account,
            'deleteOn' => RestingAccounts::until($account)?->format('d.m.Y'),
            'adoptable' => RestingAccounts::adoptable($account),
            'adoptUrl' => $signed('account.resting.adopt'),
            'deleteUrl' => $signed('account.resting.delete'),
        ])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private');
    }

    public function adopt(Request $request, string $user, string $hash): RedirectResponse
    {
        $account = self::account($user, $hash);
        if ($account === null || ! RestingAccounts::adoptable($account)) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'beitraege' => ['boolean'],
            'datenschutz' => ['accepted'],
        ], ['datenschutz.accepted' => 'Bitte die Kenntnisnahme der Datenschutzerklärung bestätigen.']);
        if (! RestingAccounts::adopt($account, (string) $data['first_name'], (string) $data['last_name'], (string) $data['password'], (bool) ($data['beitraege'] ?? false))) {
            return redirect('/anmelden')->withErrors(['email' => self::INVALID]);
        }

        return redirect('/anmelden')->with('status', 'Das Konto gehört jetzt Ihnen. Sie können sich mit E-Mail-Adresse und Passwort anmelden.');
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

    private static function account(string $id, string $hash): ?User
    {
        $account = User::query()->find($id);

        return $account !== null && hash_equals(sha1($account->email), $hash) && RestingAccounts::available($account) ? $account : null;
    }
}
