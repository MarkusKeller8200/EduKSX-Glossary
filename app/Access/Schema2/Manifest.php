<?php

namespace App\Access\Schema2;

use App\Access\Permission;

/**
 * Entwurf des Berechtigungsmanifests nach Schema 2 (Rollenkonzept des Core, Etappe 6b, Modus `hybrid`; #682).
 *
 * Vorbau, ausgeschaltet: Das Manifest steht bewusst nicht unter `eduksx.access`, damit das bisherige Modell
 * unverändert gilt (E32). Umgeschaltet wird erst nach dem Entscheid zu EduKSX-Architektur #262:
 *
 * - Lücke 1: Die vier Grundrechte jedes Kontos (`Permission::BASIC`) haben im Modus `hybrid` keinen Platz. Der Entwurf
 *   lässt sie ausserhalb des Manifests (Weg a in #262); sie bleiben Rechte des Glossary für jedes aktive Konto.
 * - Lücke 2: Moderation und Redaktion sind Plattformrollen (E41, E65), ihre Rechte damit `privileged` mit `step_up`.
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
    ];

    /** @var array<string, list<string>> Modulrollen nach Plan 6.2, ohne Grundrechte */
    public const ROLES = [
        'moderator' => ['proposals.review', 'terms.update'],
        'editor' => ['proposals.review', 'terms.update', 'terms.publish', 'terms.update_official', 'terms.import', 'lists.update'],
        'user_manager' => ['users.manage'],
        'service_manager' => ['service_accounts.manage'],
        'org_service_manager' => ['org_service_accounts.manage'],
    ];

    /** Bisherige Rolle, deren Recht 12 nur in der eigenen Organisation gilt (Plan U3). */
    public const ORGANIZATION_ROLE = 'org-admin';

    /** Funktionsrolle des Katalogs, über die `org_service_manager` in der Organisation zugewiesen wird. */
    public const ORGANIZATION_FUNCTION_ROLE = 'org_admin';

    /** Fest im Code, ausserhalb der Modulrollen (Plan, Abschnitt 3): Plattformbetrieb, nicht übernommen. */
    public const OPERATOR_ROLE = 'developer';

    /**
     * Manifest nach Schema 2 (Aufbau: `EduKSX\Core\Access\AccessManifest`).
     *
     * @return array{schema: int, mode: string, abilities: array<string, array<string, mixed>>, roles: array<string, list<string>>, function_roles: array<string, list<string>>}
     */
    public static function definition(): array
    {
        return [
            'schema' => 2,
            'mode' => 'hybrid',
            'abilities' => [
                'proposals.review' => self::platform('Vorschläge prüfen', 'functional', 'write'),
                'terms.update' => self::platform('Begriffe bearbeiten (Entwurf)', 'functional', 'write', ['person', 'service']),
                'terms.publish' => self::platform('Veröffentlichen und zurückziehen', 'functional', 'write', ['person', 'service']),
                'terms.update_official' => self::platform('Offizielle Felder ändern', 'functional', 'write'),
                'terms.import' => self::platform('Excel-Import', 'functional', 'write'),
                'lists.update' => self::platform('Listen (Kategorien, Herkunft) pflegen', 'functional', 'write'),
                'users.manage' => self::platform('Benutzer und Rollen verwalten', 'access', 'admin'),
                'service_accounts.manage' => self::platform('Servicekonten und Token verwalten', 'technical', 'admin'),
                'settings.update' => self::platform('Allgemeine Einstellungen', 'technical', 'admin', protection: 'system'),
                'system.manage' => self::platform('System und Sicherheit', 'technical', 'admin', ['person', 'service'], 'system'),
                'org_service_accounts.manage' => [
                    'context' => 'organization', 'label' => 'Servicekonten der Organisation verwalten',
                    'category' => 'technical', 'protection' => 'privileged', 'actors' => ['person'],
                    'scope_types' => ['organization'], 'scope_action' => 'admin',
                    'inheritable' => false, 'delegable' => false, 'sensitive' => false, 'approval' => false,
                    'step_up' => true, 'expiry_required' => false, 'audit' => true,
                ],
            ],
            'roles' => self::ROLES,
            // Organisations-Admin des Katalogs (Plan U3); Plattformrollen stehen hier nie (R45)
            'function_roles' => ['org_admin' => ['org_service_manager']],
        ];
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
            $abilities = self::PERMISSIONS[$permission];
            $ability = $abilities[0];
            if ($permission === 'service-tokens' && $roleKey === self::ORGANIZATION_ROLE) {
                $ability = $abilities[1];
            }
            $category = (string) self::definition()['abilities'][$ability]['category'];
            $parts[$category][] = $ability;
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
        foreach (self::PERMISSIONS as $permission => $mapped) {
            if (array_intersect($mapped, $abilities) !== []) {
                $out[] = $permission;
            }
        }

        return $out;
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
