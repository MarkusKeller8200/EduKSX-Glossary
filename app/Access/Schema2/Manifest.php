<?php

namespace App\Access\Schema2;

use App\Access\CoreAccess;
use App\Access\Permission;
use App\Support\DeveloperMode;
use EduKSX\Core\Access\RoleCatalog;
use EduKSX\Core\Accounts\AccountRights;
use EduKSX\Core\Mail\MailLog;
use EduKSX\Core\Service\IdentServiceTokens;

/**
 * Entwurf des Berechtigungsmanifests nach Schema 2 (Rollenkonzept des Core, Etappe 6b, Modus `hybrid`; #682).
 *
 * Das Manifest steht nur unter `eduksx.access`, wenn das Rollenmodell aus Core eingeschaltet ist
 * ({@see CoreAccess::apply()}, #682 Abschnitt 8); sonst gilt das bisherige Modell unverändert (E32). Grundlage:
 * EduKSX-Architektur KONZEPT-ROLLEN §8b (RO12–RO14, #262):
 *
 * - Grundrechte des Kontos (RO12, GK1–GK10): {@see self::BASIC_RIGHTS} stehen nicht im Manifest; das Glossary prüft
 *   sie selbst, nur für aktive Personenkonten. Servicekonten brauchen für Vorschläge das Recht `proposals.create` (GK5).
 * - «Organisation gründen» ist kein Grundrecht, sondern Selbstgründung nach RO14 ({@see self::SELF_FOUNDING}).
 * - Moderation ist eine fachliche Plattformrolle nach RO13 ({@see self::PROFESSIONAL_PLATFORM_ROLES}), im Manifest
 *   unter `functional_platform_roles` (Core #326, E87): Wer `users.manage` hat ({@see self::GRANT_ABILITY}), vergibt
 *   sie ohne zweite Person; der Plattformbetrieb sichtet nachträglich ({@see PlatformGrantNotice}). Redaktion,
 *   Benutzerverwaltung und Servicekonten sind Plattformrollen nach E41.
 *
 * Zuordnung und Schnitt nach docs/PLAN-RECHTE-MATRIX-2026-12.md, Abschnitte 2 und 6.2. Die Rechte `settings.update`
 * und `system.manage` haben die Schutzklasse `system` und stehen in keiner Modulrolle (R8).
 */
final class Manifest
{
    /**
     * Bisheriges Recht → Recht im Manifest. Die Grundrechte fehlen (Lücke 1). Recht 12 hat zwei Rechte: eines der
     * Plattform und eines der Organisation (R45, Plan 6.2).
     *
     * @var array<string, list<string>>
     */
    public const PERMISSIONS = [
        'moderate' => ['proposals.review'],
        'edit-terms' => ['terms.update'],
        'publish' => ['terms.publish'],
        'edit-official' => ['terms.update_official'],
        'manage-users' => ['users.manage'],
        'import' => ['terms.import'],
        'lists' => ['lists.update'],
        'service-tokens' => ['service_accounts.manage', 'org_service_accounts.manage'],
        'settings' => ['settings.update'],
        'system' => ['system.manage'],
        // Entwicklermodus (#884, #901): eigene Modulrolle ohne Betriebsrolle (KONZEPT-ROLLEN §4)
        'system.develop' => [self::DEVELOP_ABILITY],
        // Personen in Protokollen (#766): eigene Modulrolle, auch die Betriebsrolle hat das Recht nicht von selbst
        Permission::LOG_PERSONS => [Permission::LOG_PERSONS],
    ];

    /**
     * Grundrechte des Kontos (RO12): bisheriges Recht → betroffene Daten (Ausweis nach GK7, docs/ROLLEN-RECHTE.md).
     *
     * @var array<string, string>
     */
    public const BASIC_RIGHTS = [
        'propose' => 'eigene Vorschläge zu öffentlichen Begriffen, Anzeigename der einreichenden Person',
        'export' => 'veröffentlichte Begriffe, ohne Angaben über Autorinnen und Autoren',
        'personal-display' => 'eigene Darstellung der Begriffe (nur für die eigene Person)',
    ];

    /** Selbstgründung einer Organisation (RO14, SG1–SG7): kein Grundrecht und kein Recht im Manifest. */
    public const SELF_FOUNDING = 'create-organization';

    /** Recht für Servicekonten, die Vorschläge einreichen (GK5); für Personen bleibt es ein Grundrecht. */
    public const SERVICE_PERMISSIONS = ['propose' => 'proposals.create'];

    /** Fachliche Plattformrollen mit leichter Stufe der Vergabe (RO13, FP1–FP10; Core E87, E88). */
    public const PROFESSIONAL_PLATFORM_ROLES = ['moderator'];

    /**
     * Plattformrecht der Rechteverwaltung, das fachliche Plattformrollen vergibt (`eduksx.access_platform.grant_ability`,
     * FP3). Die Rolle mit diesem Recht (`user_manager`) vergibt der Plattformbetrieb nach E41.
     */
    public const GRANT_ABILITY = 'users.manage';

    /** @var array<string, list<string>> Modulrollen nach Plan 6.2, ohne Grundrechte */
    public const ROLES = [
        'moderator' => ['proposals.review', 'terms.update'],
        'editor' => ['proposals.review', 'terms.update', 'terms.publish', 'terms.update_official', 'terms.import', 'lists.update'],
        'user_manager' => ['users.manage', ...AccountRights::MANAGEMENT],   // Benutzerverwaltung des Core (#894)
        'service_manager' => ['service_accounts.manage'],
        'org_service_manager' => ['org_service_accounts.manage'],
        'org_manager' => [self::ORGANIZATION_ABILITY],
        'proposal_service' => ['proposals.create'],   // nur Servicekonten (GK5, FP8: Vergabe nach E41)
        // Betriebsrolle der Plattform (`eduksx.access_platform.operator_role`, #682 S2): nur von Hand nach E41, nie
        // übernommen (R8). Ihr Recht steht stellvertretend für «Allgemeine Einstellungen» und «System und Sicherheit»
        'operator' => [self::OPERATOR_ABILITY],
        // Entwicklermodus (#901): nur dieses eine Recht, kein Zugang zu Daten; nicht die bisherige Rolle {@see self::OPERATOR_ROLE}
        'developer' => [self::DEVELOP_ABILITY],
        'log_reader' => [Permission::LOG_PERSONS, MailLog::RECIPIENTS],   // #766: allein ohne Wirkung, ergänzt die Betriebsrolle
    ];

    /**
     * Plattformrolle des Plattformbetriebs (`eduksx.access_platform.operator_role`). Sie vergibt und bestätigt
     * Plattformrollen auf den Seiten «Rechte» des Core (E41) und erhält im Glossary die Rechte 13 und 14.
     */
    public const PLATFORM_OPERATOR_ROLE = 'operator';

    /**
     * Recht der Betriebsrolle. Abweichung vom Plan (S2): Rechte der Schutzklasse `system` verweigert der Core immer
     * und lässt sie in keiner Modulrolle zu (R8, `AccessManifest::problems()`); `settings.update` und `system.manage`
     * bleiben darum `system` und unbenutzt. Das Glossary bildet die Rechte 13 und 14 auf dieses privilegierte Recht ab
     * ({@see self::OPERATOR_PERMISSIONS}).
     */
    public const OPERATOR_ABILITY = 'platform.operate';

    /**
     * Recht des Entwicklermodus (EduKSX-Architektur KONZEPT-ROLLEN §4, #901). Es wirkt nur auf dev und test
     * ({@see DeveloperMode}) und öffnet die Administration nicht.
     */
    public const DEVELOP_ABILITY = DeveloperMode::PERMISSION;

    /**
     * Zugangsrolle ohne Rechte für alle Mitarbeitenden einer Schule, nie für Lernende, Eltern oder Externe (#185): Mit ihr
     * entsteht bei der ersten Anmeldung über EduKSX-Ident ein Konto mit Grundrechten (RO12). Erst mit
     * `GLOSSARY_IDENT_ZUGANGSROLLE` im Manifest: Ident muss zuerst die Freigabe je Schule verlangen (EduKSX-Ident #161).
     */
    public const MEMBER_ROLE = 'member';

    /** Rechte, die nur die Betriebsrolle hat (Rechte 13 und 14, Schutzklasse `system` im Glossary). */
    public const OPERATOR_PERMISSIONS = ['settings', 'system'];

    /** Bisherige Rolle, deren Recht 12 nur in der eigenen Organisation gilt (Plan U3). */
    public const ORGANIZATION_ROLE = 'org-admin';

    /**
     * Recht, die eigene Organisation im Glossary zu verwalten (#186): nur für Organisationen, die EduKSX-Ident führt. In allen
     * anderen steht die Aufgabe in der Mitgliedschaft.
     */
    public const ORGANIZATION_ABILITY = 'organizations.manage';

    /**
     * Recht hinter dem Scope `glossary:terms.read` für Dienste, die EduKSX-Ident führt (#188, RO26 DT2): Darstellung einer
     * Organisation lesen. Keine Rolle enthält es. Nur mit `EDUKSX_IDENT_SERVICE_TOKENS` im Manifest, damit sich dieses ohne den
     * Schalter nicht ändert.
     */
    public const SERVICE_READ_ABILITY = 'terms.read';

    /** Funktionsrolle des Katalogs, über die `org_service_manager` in der Organisation zugewiesen wird. */
    public const ORGANIZATION_FUNCTION_ROLE = 'org_admin';

    /** Fest im Code, ausserhalb der Modulrollen (Plan, Abschnitt 3): Plattformbetrieb, nicht übernommen. */
    public const OPERATOR_ROLE = 'developer';

    /**
     * Manifest nach Schema 2 (Aufbau: `EduKSX\Core\Access\AccessManifest`).
     *
     * @return array{schema: int, mode: string, abilities: array<string, array<string, mixed>>, roles: array<string, list<string>>, access_role?: string, functional_platform_roles: list<string>, function_roles: array<string, list<string>>}
     */
    public static function definition(): array
    {
        $member = config('glossary.ident.member_role') === true;

        return [
            'schema' => 2,
            'mode' => 'hybrid',
            'abilities' => [
                'proposals.create' => self::platform('Vorschläge einreichen (Servicekonten)', 'functional', 'write', ['service']),
                'proposals.review' => self::platform('Vorschläge prüfen', 'functional', 'write'),
                'terms.update' => self::platform('Begriffe bearbeiten (Entwurf)', 'functional', 'write', ['person', 'service']),
                'terms.publish' => self::platform('Veröffentlichen und zurückziehen', 'functional', 'write', ['person', 'service']),
                'terms.update_official' => self::platform('Offizielle Felder ändern', 'functional', 'write'),
                'terms.import' => self::platform('Excel-Import', 'functional', 'write'),
                'lists.update' => self::platform('Listen (Kategorien, Herkunft) pflegen', 'functional', 'write'),
                'users.manage' => self::platform('Benutzer und Rollen verwalten', 'access', 'admin'),
                AccountRights::VIEW => self::platform('Konten ansehen', 'access', 'read'),
                AccountRights::LOCK => self::platform('Konten sperren und entsperren', 'access', 'admin'),
                AccountRights::RESET_FACTOR => self::platform('Zweiten Faktor eines Kontos zurücksetzen', 'access', 'admin'),
                'service_accounts.manage' => self::platform('Servicekonten und Token verwalten', 'technical', 'admin'),
                'settings.update' => self::platform('Allgemeine Einstellungen', 'technical', 'admin', protection: 'system'),
                'system.manage' => self::platform('System und Sicherheit', 'technical', 'admin', ['person', 'service'], 'system'),
                self::OPERATOR_ABILITY => self::platform('Plattformbetrieb: Einstellungen, System und Sicherheit', 'technical', 'admin'),
                self::DEVELOP_ABILITY => self::platform('Entwicklermodus (nur dev und test)', 'technical', 'read'),
                Permission::LOG_PERSONS => self::platform('Personen in Protokollen der Administration sehen', 'technical', 'read'),
                MailLog::RECIPIENTS => self::platform('Empfänger im Mail-Protokoll sehen (maskiert)', 'technical', 'read'),
                self::ORGANIZATION_ABILITY => self::organization('Organisation verwalten (Mitglieder, Darstellung)', 'access'),
                'org_service_accounts.manage' => self::organization('Servicekonten der Organisation verwalten', 'technical'),
                ...(IdentServiceTokens::enabled() ? [self::SERVICE_READ_ABILITY => self::serviceRead()] : []),
            ],
            'roles' => $member ? self::ROLES + [self::MEMBER_ROLE => []] : self::ROLES,
            ...($member ? ['access_role' => self::MEMBER_ROLE] : []),   // Zugangsrolle (GR1, EduKSX-Core #493)
            'functional_platform_roles' => self::PROFESSIONAL_PLATFORM_ROLES,
            // Organisations-Admin des Katalogs (Plan U3); Plattformrollen stehen hier nie (R45)
            'function_roles' => ['org_admin' => ['org_service_manager', 'org_manager'], ...($member ? self::memberRoles() : [])],
        ];
    }

    /** @return array<string, list<string>> alle zuweisbaren Funktionsrollen unter «Mitarbeitende» (`staff`) */
    private static function memberRoles(): array
    {
        $staff = array_filter(RoleCatalog::assignable(), fn (string $key): bool => in_array('staff', RoleCatalog::ancestors($key), true));

        return array_fill_keys($staff, [self::MEMBER_ROLE]);
    }

    /**
     * Zerlegt die Rechte einer bisherigen Rolle nach Kategorie in Modulrollen (Plan U1, U2, U4). Ein Teil ohne
     * passende Modulrolle mit genau denselben Rechten erscheint unter `unmapped` (keine stille Ausweitung, U5).
     *
     * @param  list<string>  $permissions  bisherige Rechte der Rolle
     * @return array{platform: list<string>, organization: list<string>, unmapped: list<string>}
     */
    public static function split(string $roleKey, array $permissions): array
    {
        $out = ['platform' => [], 'organization' => [], 'unmapped' => []];
        $parts = ['functional' => [], 'access' => [], 'technical' => []];
        foreach ($permissions as $permission) {
            if (Permission::isBasic($permission) || ! isset(self::PERMISSIONS[$permission])) {
                continue;
            }
            if (Permission::classOf($permission) === Permission::SYSTEM) {
                $out['unmapped'][] = $permission;   // nur Plattformbetrieb (R8)

                continue;
            }
            $ability = self::PERMISSIONS[$permission][0];
            if ($permission === 'service-tokens' && $roleKey === self::ORGANIZATION_ROLE) {
                $ability = 'org_service_accounts.manage';
            }
            $category = (string) self::definition()['abilities'][$ability]['category'];
            array_push($parts[$category], $ability, ...($ability === self::GRANT_ABILITY ? AccountRights::MANAGEMENT : []));
        }
        foreach ($parts as $abilities) {
            if ($abilities === []) {
                continue;
            }
            sort($abilities);
            $role = self::roleWith($abilities);
            if ($role === null) {
                array_push($out['unmapped'], ...self::previous($abilities));
            } elseif ($role === 'org_service_manager') {
                $out['organization'][] = $role;
            } else {
                $out['platform'][] = $role;
            }
        }

        return $out;
    }

    /**
     * Bisherige Rechte, die eine Modulrolle gewährt (für den Test «nie mehr als vorher», U5).
     *
     * @return list<string>
     */
    public static function previousRightsOf(string $role): array
    {
        return self::previous(self::ROLES[$role] ?? []);
    }

    /**
     * @param  list<string>  $abilities  sortiert
     */
    private static function roleWith(array $abilities): ?string
    {
        foreach (self::ROLES as $role => $granted) {
            sort($granted);
            if ($granted === $abilities) {
                return $role;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $abilities
     * @return list<string>
     */
    private static function previous(array $abilities): array
    {
        $out = [];
        foreach ([...self::PERMISSIONS, ...array_map(fn (string $a): array => [$a], self::SERVICE_PERMISSIONS)] as $permission => $mapped) {
            if (array_intersect($mapped, $abilities) !== []) {
                $out[] = $permission;
            }
        }

        return $out;
    }

    /**
     * Recht in der eigenen Organisation: privilegiert, mit Step-up.
     *
     * @return array<string, mixed>
     */
    private static function organization(string $label, string $category): array
    {
        return [
            'context' => 'organization', 'label' => $label, 'category' => $category, 'protection' => 'privileged',
            'actors' => ['person'], 'scope_types' => ['organization'], 'scope_action' => 'admin',
            'inheritable' => false, 'delegable' => false, 'sensitive' => false, 'approval' => false,
            'step_up' => true, 'expiry_required' => false, 'audit' => true,
        ];
    }

    /**
     * Lesendes Recht nur für Dienste in ihrer Organisation; jeder Zugriff steht im Protokoll.
     *
     * @return array<string, mixed>
     */
    private static function serviceRead(): array
    {
        return [
            'context' => 'organization', 'label' => 'Begriffe in der Darstellung der Organisation lesen (Dienste)', 'category' => 'functional', 'protection' => 'normal',
            'actors' => ['service'], 'scope_types' => ['organization'], 'scope_action' => 'read',
            'inheritable' => false, 'delegable' => false, 'sensitive' => false, 'approval' => false,
            'step_up' => false, 'expiry_required' => true, 'audit' => true,
        ];
    }

    /**
     * Recht der Plattform: ohne Geltungsbereiche, mindestens privilegiert, mit Step-up (E65), Vergabe nach E41.
     *
     * @param  list<string>  $actors
     * @return array<string, mixed>
     */
    private static function platform(string $label, string $category, string $scopeAction, array $actors = ['person'], string $protection = 'privileged'): array
    {
        return [
            'context' => 'platform', 'label' => $label, 'category' => $category, 'protection' => $protection,
            'actors' => $actors, 'scope_types' => [], 'scope_action' => $scopeAction,
            'inheritable' => false, 'delegable' => false, 'sensitive' => false, 'approval' => false,
            'step_up' => true, 'expiry_required' => true, 'audit' => true,
        ];
    }
}
