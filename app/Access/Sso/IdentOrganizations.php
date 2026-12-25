<?php

namespace App\Access\Sso;

use App\Access\Schema2\Manifest;
use App\Models\Organization;
use App\Models\User;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\FederationAudit;
use EduKSX\Core\Federation\Identity;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Organisation aus dem Token von EduKSX-Ident (#186, Plan Etappe 2 R4 und R5; EduKSX-Architektur KONZEPT-ANMELDUNG §4b
 * OA3 bis OA9). Die Zuordnung steht in `organizations.platform_id` und entsteht nur von Hand (`glossary:plattform-id`), nie
 * über den Namen.
 */
final class IdentOrganizations
{
    /** Attribut der laufenden Anfrage: gefundene Organisation, damit nicht jede Prüfung neu liest */
    private const SERVED = 'glossary.ident.served';

    /** Prüfwert der Organisation während einer offenen Verknüpfung (#858) */
    private const SESSION_LINKING = 'ident.link_organization';

    /** Führt EduKSX-Ident diese Organisation? Dann vergibt nur Ident Aufgaben darin (MX9). */
    public static function leads(Organization $organization): bool
    {
        return IdentRoles::enabled() && $organization->platform_id !== null;
    }

    /** Organisation des Glossary zur Kennung aus Ident; null, wenn keine zugeordnet oder sie gesperrt ist (MX13). */
    public static function served(?string $identId): ?Organization
    {
        if ($identId === null) {
            return null;
        }
        $id = strtolower($identId);
        $known = request()->attributes->get(self::SERVED);
        if (is_array($known) && array_key_exists($id, $known)) {
            return $known[$id];
        }
        $organization = Organization::query()->where('platform_id', $id)->whereNull('locked_at')->first();
        request()->attributes->set(self::SERVED, [$id => $organization]);

        return $organization;
    }

    /** Nennt das Token eine Organisation, die das Glossary nicht führt (OA5)? Ohne Organisation (Plattformrollen): nein. */
    public static function refuses(Identity $identity): bool
    {
        return IdentRoles::enabled() && $identity->organizationId !== null && self::served($identity->organizationId) === null;
    }

    /** Einheitliche Meldung (OA8), derselbe Text wie im Core: nennt keine Organisation und keinen Grund. */
    public static function refused(): string
    {
        return (string) __('eduksx::auth.federation_organization_refused');
    }

    /** Anmeldung abweisen: immer dieselbe Meldung; im Protokoll ohne Kennung, Token und Organisation (OA8). */
    public static function refuse(Request $request): Response
    {
        FederationAudit::record('login.failed', IdentLogin::PROVIDER, null, 'organization_mismatch');

        return $request->user() !== null ? redirect('/konto')->withErrors(['ident' => self::refused()]) : redirect('/anmelden')->withErrors(['email' => self::refused()]);
    }

    /** Kennung der Organisation im geprüften Token der laufenden Sitzung (OA9); null ohne. */
    public static function sessionId(?Request $request = null): ?string
    {
        $claim = ($request ?? request())->attributes->get(AccessGates::ROLE_CLAIM);

        return $claim instanceof RoleClaim && $claim->source === AccessState::IDENT ? strtolower($claim->organizationId) : null;
    }

    /** Organisation, für die diese Sitzung gilt (OA9), nur für das angemeldete Konto selbst. */
    public static function ofSession(User $user): ?Organization
    {
        return IdentRoles::session($user) ? self::served(self::sessionId()) : null;
    }

    /**
     * Verweis auf die Organisation der eben geprüften Anmeldung, nur zum Vergleich beim Verknüpfen (VK4 e, #858): in der Sitzung als
     * Prüfwert, höchstens so lange gültig wie die offene Verknüpfung ({@see FederatedLogin::TTL}), nie am Konto und nie als Kennung.
     */
    public static function rememberForLink(Request $request, Identity $identity): void
    {
        self::forgetForLink($request);
        if ($identity->organizationId !== null) {
            $request->session()->put(self::SESSION_LINKING, ['reference' => self::reference($identity->organizationId), 'until' => now()->getTimestamp() + FederatedLogin::TTL]);
        }
    }

    public static function forgetForLink(Request $request): void
    {
        $request->session()->forget(self::SESSION_LINKING);
    }

    /**
     * Gilt die laufende Anfrage für diese Organisation (VK4 e)? Bestätigt die Person des Zielkontos selbst, zählt das Token ihrer Anmeldung,
     * sonst die Sitzung der handelnden Person der Verwaltung. Ohne Organisation im Token oder mit einer anderen: nein.
     */
    public static function actsFor(Organization $organization, User $target): bool
    {
        $request = request();
        $user = $request->user();
        if ($organization->platform_id === null || self::served($organization->platform_id) === null) {
            return false;
        }
        if ($user instanceof User && $user->id !== $target->id) {
            return self::ofSession($user)?->is($organization) === true;
        }
        $known = $request->hasSession() ? $request->session()->get(self::SESSION_LINKING) : null;

        return is_array($known) && ($known['until'] ?? 0) >= now()->getTimestamp() && hash_equals(self::reference($organization->platform_id), (string) ($known['reference'] ?? ''));
    }

    private static function reference(string $identId): string
    {
        return hash_hmac('sha256', 'link-organization|'.strtolower($identId), (string) config('app.key'));
    }

    /**
     * Organisations-Admin aus Ident: Die Rolle gilt in dieser Sitzung für diese Organisation, mit dem dort belegten zweiten
     * Faktor. Steht an der Stelle des Vermerks in der Mitgliedschaft, den es in einer von Ident geführten Organisation nicht gibt.
     */
    public static function administers(User $user, Organization $organization): bool
    {
        return $organization->platform_id !== null && IdentRoles::session($user) && IdentRoles::factorProven()
            && self::sessionId() === strtolower($organization->platform_id) && AccessGates::shows(Manifest::ORGANIZATION_ABILITY);
    }
}
