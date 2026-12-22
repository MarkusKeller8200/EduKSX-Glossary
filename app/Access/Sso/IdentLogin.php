<?php

namespace App\Access\Sso;

use App\Access\Audit;
use App\Mail\SecurityNotice;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Federation\Discovery;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\IdentAccounts;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Http\Controllers\FederationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anmeldung mit EduKSX-Ident (#185, docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md). Ablauf, Prüfung des ID-Tokens und
 * Verknüpfung führt eduksx/core (Federation); hier steht, was das Glossary dazu braucht: Schalter, Verknüpfen aus
 * «Mein Konto», Zustand der Sitzung und Abmelden.
 */
final class IdentLogin
{
    /** Schlüssel des Anbieters in `eduksx.federation.providers` */
    public const PROVIDER = 'ident';

    public const LABEL = 'EduKSX-Ident';

    /** Wie lange nach der Bestätigung in «Mein Konto» eine Verknüpfung abgeschlossen werden darf. */
    private const LINK_MINUTES = 10;

    /** Bestätigte Verknüpfung aus «Mein Konto»: Konto-ID und Ablauf */
    private const SESSION_LINK = 'ident.link';

    /** Anmeldung mit Ident wartet auf den eigenen zweiten Faktor */
    private const SESSION_PENDING = 'ident.pending';

    /** Erprobung auf test: Bestätigung bei Ident läuft */
    public const SESSION_CONFIRMING = 'ident.confirming';

    /** Erprobung auf test: Zeitpunkt der letzten Bestätigung bei Ident */
    public const SESSION_CONFIRMED = 'ident.confirmed';

    /** Eingeschaltet und gültig eingerichtet? Eine ungültige Einrichtung blendet den Weg aus (Systemseite nennt den Grund). */
    public static function enabled(): bool
    {
        if (! Federation::enabled()) {
            return false;
        }
        try {
            return Federation::provider(self::PROVIDER) !== null;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Erprobung auf test (Core #402, #405): Ident belegt den zweiten Faktor und gibt ein Refresh-Token aus. */
    public static function trial(): bool
    {
        return self::enabled() && Federation::provider(self::PROVIDER)?->isIdent() === true;
    }

    /**
     * Kennungen aus Ident zu diesem Konto (Core #434), nur aus dessen eigenen Verknüpfungen: Deutet der Core die Konto-ID als
     * Kennung eines anderen Kontos, zählt das nicht.
     *
     * @return array{subjects: list<string>, unlinked: bool} `unlinked`: Ident ist eingeschaltet, eine Verknüpfung fehlt
     */
    public static function references(User $user): array
    {
        $id = strtolower((string) $user->id);
        $found = IdentAccounts::of($id);
        $own = $found['linked'] === true && $found['account'] === $id;

        return ['subjects' => $own ? $found['subjects'] : [], 'unlinked' => $found['linked'] !== null && ! $own];
    }

    /**
     * Stand der Erprobung für «Mein Konto», nur Ergebnisse, keine Werte aus dem Token.
     *
     * @return array{faktor: bool, bestaetigt: ?string, moeglich: bool}|null
     */
    public static function trialState(Request $request, User $user): ?array
    {
        $provider = self::trial() && self::session($request) ? Federation::provider(self::PROVIDER) : null;
        if ($provider === null) {
            return null;
        }
        $at = $request->session()->get(self::SESSION_CONFIRMED);

        return [
            'faktor' => Federation::providerFactor($request),
            'bestaetigt' => is_int($at) ? CarbonImmutable::createFromTimestamp($at, (string) config('app.timezone'))->format('H:i:s') : null,
            'moeglich' => ! $user->hasTwoFactor() && IdentClaims::active($request, $provider),
        ];
    }

    /**
     * Verknüpfungen eines Kontos für die Anzeige, ohne Kennung.
     *
     * @return list<array{id: string, anbieter: string, seit: string}>
     */
    public static function links(User $user): array
    {
        return array_values(DB::table(Federation::TABLE)->where('account_id', (string) $user->id)->orderBy('linked_at')->get(['id', 'linked_at'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'anbieter' => self::LABEL,
                'seit' => CarbonImmutable::parse((string) $row->linked_at)->toDateString(),
            ])->all());
    }

    /** Verknüpfen aus «Mein Konto» erlauben, nachdem die Person ihr Konto bestätigt hat; gilt nur für dieses Konto. */
    private static function allowLink(Request $request, User $user): void
    {
        $request->session()->forget(self::SESSION_CONFIRMING);
        $request->session()->put(self::SESSION_LINK, ['user' => (string) $user->id, 'until' => now()->addMinutes(self::LINK_MINUTES)->getTimestamp()]);
    }

    /** Zu Ident zum Verknüpfen, immer mit neuer Anmeldung dort. Wirft FederationFailed, wenn Ident nicht antwortet. */
    public static function startLink(Request $request, User $user): string
    {
        $location = (string) Federation::start($request, self::PROVIDER, freshLogin: true)->headers->get('Location');
        self::allowLink($request, $user);

        return $location;
    }

    /**
     * Abschluss nach geprüfter Identität (Federation::completeUsing). In einer angemeldeten Sitzung wird nie das Konto
     * gewechselt: Mit einer Bestätigung aus «Mein Konto» entsteht die Verknüpfung mit genau diesem Konto, sonst
     * geschieht nichts. Ohne Anmeldung gilt der Ablauf des Core; ist die Identität noch nicht verknüpft, verlangt das
     * Glossary zuerst eine neue Anmeldung bei Ident (geteiltes Gerät).
     */
    public static function complete(Request $request, Identity $identity): Response
    {
        $allowed = $request->session()->pull(self::SESSION_LINK);
        // Verknüpft wird nur nach einer neuen Anmeldung bei Ident, nie mit einer dort noch offenen Sitzung (Auflage 113)
        $user = $request->user();
        if ($user instanceof User) {
            $valid = is_array($allowed) && ($allowed['user'] ?? null) === (string) $user->id && (int) ($allowed['until'] ?? 0) >= now()->getTimestamp() && $identity->freshFactor;

            return $valid ? self::link($request, $user, $identity) : redirect('/konto');
        }
        if (! $identity->freshFactor && IdentityLinks::accountFor($identity) === null) {
            return Federation::start($request, self::PROVIDER, freshLogin: true);
        }

        return FederatedLogin::complete($request, $identity, Federation::accounts() ?? throw FederationFailed::because('not_configured'));
    }

    private static function link(Request $request, User $user, Identity $identity): Response
    {
        // Bei Ident ist jetzt eine Sitzung offen: Abmelden muss auch sie beenden, sonst bliebe sie auf einem geteilten Gerät
        // zurück (P24, Auflage 123). Umgekehrt beendet das Abmelden bei Ident diese Sitzung.
        if (self::session($request)) {
            FederatedSessions::extend($request, $identity);
        } else {
            $request->session()->put(Federation::SESSION_PROVIDER, self::PROVIDER);
            FederatedSessions::begin($request, $identity);
        }
        $accountId = IdentityLinks::accountFor($identity);
        if ($accountId === (string) $user->id) {
            return redirect('/konto')->with('status', self::LABEL.' ist schon verknüpft.');
        }
        try {
            if ($accountId !== null) {
                throw FederationFailed::because('already_linked');
            }
            IdentityLinks::link($identity, (string) $user->id);
        } catch (FederationFailed) {
            Audit::log($user, $user, 'identity.linked', ['provider' => self::PROVIDER, 'reason' => 'gehört zu einem anderen Konto'], 'denied');

            return redirect('/konto')->withErrors(['ident' => 'Dieses Konto bei '.self::LABEL.' ist schon mit einem anderen Konto verknüpft.']);
        }
        Audit::log($user, $user, 'identity.linked', ['provider' => self::PROVIDER]);
        SecurityNotice::sendTo($user, SecurityNotice::IDENT_LINKED);

        return redirect('/konto')->with('status', self::LABEL.' verknüpft.');
    }

    /** Der eigene zweite Faktor steht noch aus: Core hat `login.succeeded` geschrieben, angemeldet ist noch niemand. */
    public static function awaitSecondFactor(Request $request): void
    {
        $request->session()->put(self::SESSION_PENDING, true);
    }

    /** Zweiter Faktor bestätigt: Abschluss einer Anmeldung mit Ident festhalten. */
    public static function completed(Request $request, User $user): void
    {
        self::dropLink($request);
        if ($request->session()->pull(self::SESSION_PENDING) === true) {
            Audit::log($user, $user, 'login.second_factor', ['provider' => self::PROVIDER]);
        }
    }

    /** Code-Abfrage abgebrochen: festhalten und den Anbieter der Sitzung vergessen. */
    public static function aborted(Request $request): void
    {
        $id = $request->session()->get('login.id');
        if ($request->session()->get(self::SESSION_PENDING) === true && is_string($id) && ($user = User::query()->find($id)) !== null) {
            Audit::log($user, $user, 'login.second_factor', ['provider' => self::PROVIDER, 'reason' => 'abgebrochen'], 'failed');
        }
        self::forget($request);
    }

    /**
     * Zustand einer Anmeldung mit Ident aus der Sitzung nehmen: vor jeder anderen Anmeldung, damit das Abmelden nicht zu
     * Ident führt und eine offene Verknüpfung nicht im nächsten Konto landet. Vor jedem Ende der Sitzung ohne die
     * Abmeldung des Core ebenso: Ein Refresh-Token (Erprobung auf test) wird dabei widerrufen.
     */
    public static function forget(Request $request): void
    {
        IdentClaims::forget($request);
        $request->session()->forget([Federation::SESSION_PROVIDER, Federation::SESSION_FACTOR, FederatedSessions::SESSION, FederatedLogin::SESSION, self::SESSION_LINK, self::SESSION_PENDING, self::SESSION_CONFIRMED, self::SESSION_CONFIRMING]);
    }

    /**
     * Angaben und Refresh-Token von Ident verwerfen, die Anmeldung bleibt (P23): nach dem Lösen der Verknüpfung und nach
     * dem Einrichten des eigenen zweiten Faktors. Der Anbieter der Sitzung bleibt, damit das Abmelden zu Ident führt.
     */
    public static function dropClaims(Request $request): void
    {
        IdentClaims::forget($request);
        $request->session()->forget([self::SESSION_CONFIRMED, self::SESSION_CONFIRMING]);
    }

    /** Offene Verknüpfungen verwerfen, die laufende Anmeldung bleibt. */
    public static function dropLink(Request $request): void
    {
        $request->session()->forget([FederatedLogin::SESSION, self::SESSION_LINK]);
    }

    /** Ist die laufende Sitzung über Ident angemeldet? */
    public static function session(Request $request): bool
    {
        return $request->session()->get(Federation::SESSION_PROVIDER) === self::PROVIDER;
    }

    /** Abmelden: Core beendet die Sitzung im Glossary, danach folgt die Abmeldung bei Ident (auch bei Aufrufen von Inertia). */
    public static function logout(Request $request): Response
    {
        $response = app(FederationController::class)->logout($request);

        return $request->header('X-Inertia') !== null ? Inertia::location((string) $response->headers->get('Location')) : $response;
    }

    /** Wartende Verknüpfung verwerfen und bei Ident abmelden; ohne wartende Verknüpfung geschieht nichts. */
    public static function abortLink(Request $request): Response
    {
        if ($request->user() !== null || FederatedLogin::pending($request) === null) {
            return redirect('/anmelden');
        }
        $request->session()->put(Federation::SESSION_PROVIDER, self::PROVIDER);

        return self::logout($request);
    }

    /** Antwortet Ident? Holt die Angaben des Ausstellers (vorgehalten), bevor jemand das Passwort bestätigt. */
    public static function reachable(): bool
    {
        try {
            $provider = Federation::provider(self::PROVIDER);

            return $provider !== null && Discovery::metadata($provider)->authorizationEndpoint !== '';
        } catch (FederationFailed|InvalidArgumentException) {
            return false;
        }
    }
}
