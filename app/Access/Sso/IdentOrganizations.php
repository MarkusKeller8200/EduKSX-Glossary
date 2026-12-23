<?php

namespace App\Access\Sso;

use App\Models\Organization;
use App\Models\User;
use App\Organizations\OrganizationService;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Federation\FederationAudit;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\ModuleAssignment;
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

    /** Attribut der laufenden Anfrage, nie in der Sitzung */
    private const ASSIGNED = 'glossary.ident.organization';

    /** Führt EduKSX-Ident diese Organisation? Dann vergibt nur Ident Aufgaben darin (MX9). */
    public static function leads(Organization $organization): bool
    {
        return IdentRoles::enabled() && $organization->platform_id !== null;
    }

    /** Organisation des Glossary zur Kennung aus Ident; null, wenn keine zugeordnet oder sie gesperrt ist (MX13). */
    public static function served(?string $identId): ?Organization
    {
        return $identId === null ? null : Organization::query()->where('platform_id', strtolower($identId))->whereNull('locked_at')->first();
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

    /** Name der Organisation, für die diese Sitzung gilt (OA9). */
    public static function sessionName(User $user, Request $request): ?string
    {
        return IdentRoles::session($user) ? self::served(self::sessionId($request))?->name : null;
    }

    /**
     * Organisations-Admin aus Ident: Die Rolle gilt in dieser Sitzung für diese Organisation, mit dem dort belegten zweiten
     * Faktor. Steht an der Stelle des Vermerks in der Mitgliedschaft, den es in einer von Ident geführten Organisation nicht gibt.
     */
    public static function administers(User $user, Organization $organization): bool
    {
        return $organization->platform_id !== null && IdentRoles::session($user) && IdentRoles::factorProven()
            && self::sessionId() === strtolower($organization->platform_id) && AccessGates::shows('org_service_accounts.manage');
    }

    /** Nur mit einer Rolle in der Organisation entsteht eine Mitgliedschaft; die blosse Zugehörigkeit in Ident genügt nicht. */
    public static function remember(Request $request, ?ModuleAssignment $assignment): void
    {
        $request->attributes->set(self::ASSIGNED, $assignment?->organizationId);
    }

    public static function assigned(Request $request): ?string
    {
        $id = $request->attributes->get(self::ASSIGNED);

        return is_string($id) ? $id : null;
    }

    /** Mitgliedschaft nach der Anmeldung nachführen; Hinweis, wenn eine eigene Mitgliedschaft im Glossary dem entgegensteht. */
    public static function follow(User $user, ?string $identId): ?string
    {
        $organization = IdentRoles::enabled() ? self::served($identId) : null;   // ohne Organisation im Token bleibt alles (Auflage 133)
        if ($organization === null || app(OrganizationService::class)->followIdent($user, $organization)) {
            return null;
        }

        return 'Sie gehören im Glossary noch zu einer anderen Organisation. Damit die Darstellung und die Rollen Ihrer Schule gelten, treten Sie dort unter «Meine Organisation» aus und melden sich neu mit EduKSX-Ident an.';
    }
}
