<?php

namespace App\Access;

use App\Access\Schema2\Manifest;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Access\DescribesRights;
use EduKSX\Core\Access\RightsOverview;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Str;
use Throwable;

/**
 * Texte des Glossary für die Rechteübersicht unter «Mein Konto» (#892, EduKSX-Architektur KONZEPT-ROLLEN §8l). Welche Rollen
 * und Rechte erscheinen, bestimmt mit dem Rollenmodell des Core allein {@see RightsOverview}; ohne es gelten die Rollen des
 * Glossary. Nur Auskunft an die Person selbst: Was jemand darf, entscheiden die Gates.
 */
final class AccessTexts implements DescribesRights
{
    /** Kurzbeschreibung je Modulrolle; Bezeichnungen in {@see RoleDisplay::LABELS} */
    private const DESCRIPTIONS = [
        'operator' => 'Einstellungen, System und Sicherheit des Glossary',
        'user_manager' => 'Konten verwalten und Moderation vergeben',
        'editor' => 'Begriffe bearbeiten, veröffentlichen und importieren',
        'moderator' => 'Vorschläge prüfen und Entwürfe bearbeiten',
        'service_manager' => 'Zugänge für andere Programme verwalten',
        'org_manager' => 'Mitglieder und Darstellung der eigenen Organisation',
        'org_service_manager' => 'Zugänge für Programme der eigenen Organisation',
        'log_reader' => 'Wirkt nur zusammen mit der Rolle «Betrieb»',
        'developer' => 'Entwicklermodus, nur auf dev und test',
        Manifest::MEMBER_ROLE => 'Konto mit Grundrechten, von der Schule in EduKSX-Ident gegeben',
    ];

    /**
     * Übersicht der angemeldeten Person im Aufbau von {@see RightsOverview::current()}; null, wenn sie sich gerade nicht
     * erstellen lässt. «Mein Konto» bleibt dann trotzdem nutzbar.
     *
     * @return array<string, mixed>|null
     */
    public static function overview(User $user): ?array
    {
        if (! CoreAccess::active()) {
            return self::previousModel($user);
        }
        try {
            return RightsOverview::current();
        } catch (ThrottleRequestsException) {
            return null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function describeRole(string $role): ?array
    {
        $name = RoleDisplay::LABELS[$role] ?? null;

        return $name === null ? null : ['name' => $name, 'description' => self::DESCRIPTIONS[$role] ?? null];
    }

    public function describeAbility(string $ability): ?string
    {
        return null;   // die Bezeichnung im Manifest genügt
    }

    public function basicRights(Authenticatable $account): array
    {
        return $account instanceof User ? self::labels(array_filter($account->permissions(), Permission::isBasic(...))) : [];
    }

    public function organizationName(string $organizationId): ?string
    {
        // über Ident gilt die Kennung der Plattform, sonst die eigene ({@see CoreAccess::claimOf()})
        return Str::isUuid($organizationId) ? Organization::query()->where('platform_id', $organizationId)->orWhere('id', $organizationId)->value('name') : null;
    }

    /** Das Glossary führt keine Funktionsadresse der vergebenden Stelle; eine persönliche Adresse steht hier nie (RU6). */
    public function assigningContact(string $organizationId): ?array
    {
        return null;
    }

    /** @return array<string, mixed> Rollen des Glossary (`user_roles`), solange das Rollenmodell des Core aus ist */
    private static function previousModel(User $user): array
    {
        $roles = [];
        foreach ($user->roles()->orderBy('sort_order')->get() as $role) {
            /** @var Role $role */
            $keys = $role->key === Role::DEVELOPER ? Permission::keys() : $role->permissionKeys();
            $roles[] = [
                'name' => $role->name, 'description' => $role->description, 'origin' => 'local', 'valid_from' => null, 'valid_until' => null,
                'rights' => self::labels(array_filter(array_intersect($keys, $user->permissions()), fn (string $key): bool => ! Permission::isBasic($key))),
            ];
        }

        return [
            'session' => 'full', 'organization' => null, 'basic_rights' => (new self)->basicRights($user), 'access_role' => null,
            'roles' => $roles, 'inactive' => [], 'suspended' => [], 'available' => [], 'assigned_by' => null,
        ];
    }

    /**
     * @param  array<string>  $permissions
     * @return list<string>
     */
    private static function labels(array $permissions): array
    {
        return array_values(array_map(fn (string $key): string => Permission::ALL[$key]['label'], array_filter($permissions, fn (string $key): bool => isset(Permission::ALL[$key]))));
    }
}
