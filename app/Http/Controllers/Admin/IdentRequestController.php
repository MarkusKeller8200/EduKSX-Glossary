<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountManager;
use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentLogin;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anfrage einer Person nach dem Lösen ihrer Verknüpfung mit EduKSX-Ident (#836, KONZEPT-ANMELDUNG VK4 a, b, d): Eine zweite Person der
 * Benutzerverwaltung gibt den Code ein, sieht, woher er stammt, und entscheidet. Regeln und Protokoll führt der Core
 * ({@see LinkManagement}); wirksam wird der Entscheid mit der nächsten Anmeldung der Person.
 */
class IdentRequestController extends Controller
{
    use ConfirmsManager;

    /** Ergebnis der Prüfung, nur für die nächste Seite; ohne den Code */
    public const RESULT = 'ident.request_result';

    private const UNKNOWN = 'Bei diesem Konto ist nicht festgehalten, wer die Verknüpfung gelöst hat. Darum kann hier niemand entscheiden. Die Person setzt über «Passwort vergessen» ein Passwort und bestätigt das Konto selbst.';

    private const MESSAGES = [
        'confirm_by_other' => 'Das muss eine andere Person der Benutzerverwaltung entscheiden: nicht, wer die Verknüpfung gelöst oder die Freigabe erteilt hat.',
        'confirm_by_person' => 'Dieses Konto hat ein eigenes Passwort. Die Person bestätigt es bei der Anmeldung selbst; das Passwort lässt sich über «Passwort vergessen» neu setzen.',
        'link_request_unknown' => 'Der Code gilt nicht oder nicht mehr, oder die Freigabe ist abgelaufen. Die Person kann einen neuen anfordern.',
        'link_request_other_identity' => 'Der Code stammt von einer anderen Anmeldung als der gelösten. Dafür ist nur das Bestätigen des bisherigen Kontos möglich.',
        'link_target_refused' => 'Das ist mit der erteilten Freigabe oder für dieses andere Konto nicht möglich. Zustimmen kann nur, wer über EduKSX-Ident für dessen Organisation angemeldet ist.',
    ];

    public function __invoke(Request $request, User $user, string $aktion): Response
    {
        abort_unless(IdentLogin::enabled(), 404);
        $actor = $this->currentUser($request);
        $data = $request->validate([
            'anfrage' => ['required', 'string', 'max:20'],
            'ziel' => [$aktion === 'zustimmen' ? 'required' : 'nullable', 'uuid'],
            // was die Person der Verwaltung ausserhalb des Systems geprüft hat, ausdrücklich angekreuzt
            'geprueft' => [$aktion === 'pruefen' ? 'nullable' : 'accepted'],
            'andere' => ['nullable', 'boolean'],
        ], ['geprueft.accepted' => 'Bitte zuerst bestätigen, was Sie geprüft haben.']);
        if (($confirm = $this->confirmManager($request, $actor, $user, reuse: true)) !== null) {
            return $confirm;
        }
        $this->assertExistedBefore($actor, $user);
        $id = (string) $user->id;
        $code = (string) $data['anfrage'];
        try {
            switch ($aktion) {
                case 'pruefen':
                    return back()->with(self::RESULT, ['konto' => $id] + $this->describe($request, $actor, $user, $code));
                case 'bestaetigen':
                    if (! $user->maySignIn()) {
                        throw ValidationException::withMessages(['anfrage' => 'Das Konto ist gesperrt oder ruht. Eine Bestätigung wirkt erst, wenn es sich wieder anmelden kann.']);
                    }
                    if (IdentLinkEffects::blocksLinking($user) !== null) {
                        throw ValidationException::withMessages(['anfrage' => 'Die Person ist der einzige Organisations-Admin ihrer Organisation. Zuerst muss dort ein anderes Mitglied ernannt werden.']);
                    }
                    if (FederatedAccounts::signsInElsewhere($user)) {
                        throw ValidationException::withMessages(['anfrage' => 'Dieses Konto ist mit Microsoft verknüpft. Die Person setzt über «Passwort vergessen» ein eigenes Passwort und bestätigt das Konto damit selbst.']);
                    }
                    LinkManagement::confirmLink($request, $id, IdentLogin::PROVIDER, $code, (bool) ($data['andere'] ?? false));

                    return back()->with('status', 'Konto bestätigt. Die Verknüpfung entsteht, wenn sich die Person das nächste Mal mit EduKSX-Ident anmeldet.');
                case 'neu':
                    if (! app(AccountManager::class)->isReplaceable($user)) {
                        throw ValidationException::withMessages(['anfrage' => 'Dieses Konto lässt sich nicht ersetzen. Es ist gesperrt oder zum Löschen vorgemerkt, wurde seit dem Lösen benutzt, ist das letzte der Verwaltung oder der einzige Organisations-Admin.']);
                    }
                    if (! MailConnections::configured()) {
                        throw ValidationException::withMessages(['anfrage' => 'Ohne eingerichteten Mailversand lässt sich kein neues Konto erlauben: Die Inhaberin oder der Inhaber des bisherigen muss davon erfahren.']);
                    }
                    LinkManagement::allowNewAccount($request, $id, IdentLogin::PROVIDER, $code);

                    return back()->with('status', 'Neues Konto erlaubt. Es entsteht mit der nächsten Anmeldung der Person; dieses hier wird dann gesperrt und zum Löschen vorgemerkt.');
                default:
                    LinkManagement::agreeToTarget($request, $id, IdentLogin::PROVIDER, $code, (string) ($data['ziel'] ?? ''));

                    return back()->with('status', 'Zugestimmt. Die Person meldet sich mit EduKSX-Ident an und bestätigt das andere Konto mit dessen Passwort.');
            }
        } catch (FederationFailed $e) {
            throw ValidationException::withMessages(['anfrage' => ($e->reason === 'confirm_by_other' && IdentLogin::unknownInvolved($user) ? self::UNKNOWN : null) ?? self::MESSAGES[$e->reason] ?? 'Das ist für dieses Konto nicht möglich.']);
        }
    }

    /**
     * Woher die Anfrage stammt und was möglich ist, ohne Kennung bei Ident und ohne Angaben zum anderen Konto (die lädt erst die Seite).
     *
     * @return array{bisherige: bool, passwort: bool, microsoft: bool, nutzbar: bool, ersetzbar: bool, gueltig_bis: string, zustimmbar: bool, ziel: string|null}
     */
    private function describe(Request $request, User $actor, User $user, #[\SensitiveParameter] string $code): array
    {
        $found = LinkManagement::linkRequest($request, (string) $user->id, IdentLogin::PROVIDER, $code);
        $target = $found['target'] !== null ? User::query()->find($found['target']) : null;
        if ($found['target'] !== null && ($target === null || ! AccountManager::mayManage($actor, $target))) {
            throw FederationFailed::because('link_target_refused');
        }

        return [
            'bisherige' => $found['previous'],
            'passwort' => $found['own_login'],
            'nutzbar' => $user->maySignIn(),
            'ersetzbar' => MailConnections::configured() && app(AccountManager::class)->isReplaceable($user),
            'microsoft' => FederatedAccounts::signsInElsewhere($user),
            'gueltig_bis' => CarbonImmutable::parse($found['expires_at'], (string) config('app.timezone'))->toIso8601String(),
            'zustimmbar' => $target !== null && app(FederatedAccounts::class)->mayRedirectLink($user, $target),
            'ziel' => $target !== null ? (string) $target->id : null,
        ];
    }

    /** Wer die Verknüpfung löst, soll sich die zweite Person nicht erst danach anlegen können. */
    private function assertExistedBefore(User $actor, User $user): void
    {
        $since = IdentLogin::blockedSince($user);
        if ($since !== null && $actor->created_at !== null && $actor->created_at->greaterThanOrEqualTo($since)) {
            throw ValidationException::withMessages(['anfrage' => 'Ihr Konto ist jünger als das Lösen der Verknüpfung. Bitte eine andere Person der Benutzerverwaltung fragen.']);
        }
    }
}
