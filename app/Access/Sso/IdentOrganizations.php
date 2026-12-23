<?php

namespace App\Access\Sso;

use App\Access\Schema2\Manifest;
use App\Models\Organization;
use App\Models\User;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\RoleClaim;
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
    /** Einheitliche Meldung (OA8): nennt keine Organisation und keinen Grund. */
    public const REFUSED = 'Die Anmeldung mit EduKSX-Ident hat nicht geklappt. Prüfen Sie in EduKSX-Ident, welche Schule für das Glossary gewählt ist, oder wenden Sie sich an Ihre Schule.';

    /** Attribut der laufenden Anfrage: gefundene Organisation, damit nicht jede Prüfung neu liest */
    private const SERVED = 'glossary.ident.served';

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

    /** Anmeldung abweisen: immer dieselbe Meldung; im Protokoll ohne Kennung, Token und Organisation (OA8). */
    public static function refuse(Request $request): Response
    {
        FederationAudit::record('login.failed', IdentLogin::PROVIDER, null, 'organization_mismatch');

        return $request->user() !== null ? redirect('/konto')->withErrors(['ident' => self::REFUSED]) : redirect('/anmelden')->withErrors(['email' => self::REFUSED]);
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
     * Organisations-Admin aus Ident: Die Rolle gilt in dieser Sitzung für diese Organisation, mit dem dort belegten zweiten
     * Faktor. Steht an der Stelle des Vermerks in der Mitgliedschaft, den es in einer von Ident geführten Organisation nicht gibt.
     */
    public static function administers(User $user, Organization $organization): bool
    {
        return $organization->platform_id !== null && IdentRoles::session($user) && IdentRoles::factorProven()
            && self::sessionId() === strtolower($organization->platform_id) && AccessGates::shows(Manifest::ORGANIZATION_ABILITY);
    }
}
