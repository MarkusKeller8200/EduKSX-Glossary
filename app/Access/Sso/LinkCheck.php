<?php

namespace App\Access\Sso;

use App\Models\User;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\Identity;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Vor dem Verknüpfen aus «Mein Konto» zeigen, mit welchem Konto von EduKSX-Ident (#808, KONZEPT-ANMELDUNG VK13). Ab Werk aus
 * (`GLOSSARY_IDENT_KONTO_ZEIGEN`). Die bestätigte E-Mail-Adresse liegt bis zum Entscheid, höchstens 10 Minuten, verschlüsselt in
 * der Sitzung; sie wird nur angezeigt, nie
 * ins Konto übernommen, protokolliert oder mit einem Konto abgeglichen. Das ID-Token der Sitzung nennt sie ebenfalls (docs/DATENSCHUTZ.md).
 */
final class LinkCheck
{
    private const SESSION = 'ident.link_check';

    /** Attribut der Anfrage: `state` der Rückkehr, gesetzt von IdentLinkFailure; der Core entfernt ihn vor dem Abschluss aus der Abfrage */
    public const RETURN = 'ident.return_state';

    /** Zuerst fragen? Nur mit bestätigter Adresse von Ident; ohne sie läuft das Verknüpfen weiter (VK13). */
    public static function needed(Request $request): bool
    {
        return IdentRoles::enabled() && is_string($request->attributes->get(Federation::LINK_LABEL));
    }

    /** @param  int  $until  Ablauf der Bestätigung mit Passwort; die Frage verlängert ihn nie */
    public static function ask(Request $request, User $user, Identity $identity, int $until): void
    {
        $request->session()->put(self::SESSION, Crypt::encryptString((string) json_encode([
            'user' => (string) $user->id,
            'reference' => self::reference($identity),
            'label' => $request->attributes->get(Federation::LINK_LABEL),
            'until' => $until,
            'logout' => FederatedSessions::describe($identity),   // Abmelden bei Ident verwirft die Frage
        ])));
    }

    /** Adresse des Ident-Kontos für die Seite; null, wenn nichts (mehr) zu bestätigen ist. */
    public static function label(Request $request): ?string
    {
        $label = self::state($request)['label'] ?? null;

        return is_string($label) ? $label : null;
    }

    /** Bis wann gilt die Bestätigung mit dem Passwort? null, wenn nichts zu bestätigen ist. */
    public static function until(Request $request): ?int
    {
        return self::state($request)['until'] ?? null;
    }

    /**
     * Bestätigt: zurück zu Ident, wo die Sitzung offen ist. Rollen und Sitzung kommen dann aus einem neuen Token; die Adresse
     * ist ab jetzt weg.
     *
     * @throws FederationFailed
     */
    public static function confirm(Request $request): string
    {
        $state = self::state($request) ?? throw FederationFailed::because('link_expired');
        $location = (string) Federation::start($request, IdentLogin::PROVIDER)->headers->get('Location');
        unset($state['label']);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $returnState = $query['state'] ?? '';
        $request->session()->put(self::SESSION, Crypt::encryptString((string) json_encode(['confirmed' => is_string($returnState) ? $returnState : ''] + $state)));

        return $location;
    }

    /** Kehrt genau diese Person mit genau diesem Ident-Konto von der eben bestätigten Weiterleitung zurück? Gilt einmal, nie für eine spätere Anmeldung. */
    public static function confirmed(Request $request, User $user, Identity $identity): bool
    {
        $state = self::state($request);
        self::forget($request);

        return $state !== null && ($state['confirmed'] ?? '') !== '' && hash_equals($state['confirmed'], (string) $request->attributes->get(self::RETURN, '')) && $state['user'] === (string) $user->id
            && hash_equals($state['reference'], self::reference($identity));
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION);
    }

    /** @return array{user: string, reference: string, until: int, label?: string, confirmed?: string, logout?: array<mixed>}|null */
    private static function state(Request $request): ?array
    {
        $value = $request->session()->get(self::SESSION);
        if (! is_string($value)) {
            return null;
        }
        try {
            $state = json_decode(Crypt::decryptString($value), true);
        } catch (DecryptException) {
            $state = null;
        }
        if (! is_array($state) || ! is_string($state['reference'] ?? null) || (int) ($state['until'] ?? 0) < now()->getTimestamp()
            || FederatedSessions::loggedOut((array) ($state['logout'] ?? []))
            || ! $request->user() instanceof User || ($state['user'] ?? null) !== (string) $request->user()->id) {
            self::forget($request);   // abgelaufen oder inzwischen jemand anderes: die Adresse sofort verwerfen

            return null;
        }

        /** @var array{user: string, reference: string, until: int, label?: string, confirmed?: string, logout?: array<mixed>} $state */
        return $state;
    }

    private static function reference(Identity $identity): string
    {
        return hash_hmac('sha256', 'link|'.$identity->issuer.'|'.$identity->subject, (string) config('app.key'));
    }
}
