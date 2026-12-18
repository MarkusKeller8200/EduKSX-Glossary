<?php

namespace App\Access\Schema2;

use App\Models\Role;
use EduKSX\Core\Access\RoleTakeoverSource;
use Illuminate\Support\Facades\DB;

/**
 * Quelle für die Übernahme der bisherigen Rollen als Vorschläge (Core `eduksx:rollen-uebernehmen`, E83; #682,
 * Plan Abschnitt 6.3).
 *
 * Vorbau, ausgeschaltet: Die Klasse ist nicht im Container gebunden. Sie liest den Stand der Datenbank (U1), zerlegt
 * jede Rolle nach Kategorie ({@see Manifest::split()}) und liefert je Konto und Teil einen Eintrag mit dem Schlüssel
 * `<bisherige Rolle>:<Modulrolle>`. {@see self::map()} liefert dazu die Zuordnung für `eduksx.access_takeover.map`.
 * Als Referenz des Kontos dient die ID, nie Name oder Adresse. Die Rolle `developer` und Teile ohne passende
 * Modulrolle werden nicht übernommen; {@see self::preview()} nennt sie mit Anzahl (U7, Vorschau ohne Änderung).
 */
final class PreviousRoles implements RoleTakeoverSource
{
    /**
     * @return iterable<array{organization_id?: string|null, subject: string, role: string}>
     */
    public function accounts(): iterable
    {
        $splits = self::splits();
        $organizations = DB::table('organization_members')->where('status', 'active')
            ->pluck('organization_id', 'user_id')->all();
        $rows = DB::table('user_roles')->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('users.status', 'active')
            ->orderBy('user_roles.user_id')->get(['user_roles.user_id', 'user_roles.role_id']);
        foreach ($rows as $row) {
            $split = $splits[(string) $row->role_id] ?? null;
            if ($split === null) {
                continue;
            }
            foreach ($split['platform'] as $role) {
                yield ['organization_id' => null, 'subject' => (string) $row->user_id, 'role' => $split['key'].':'.$role];
            }
            $organization = $organizations[(string) $row->user_id] ?? null;
            foreach ($split['organization'] as $role) {
                if ($organization !== null) {
                    yield ['organization_id' => (string) $organization, 'subject' => (string) $row->user_id, 'role' => $split['key'].':'.$role];
                }
            }
        }
    }

    /**
     * Zuordnung für `eduksx.access_takeover.map`: Teile der Plattform auf die Plattformrolle, Teile der Organisation
     * auf die Funktionsrolle des Katalogs.
     *
     * @return array<string, string|array{platform: string}>
     */
    public static function map(): array
    {
        $map = [];
        foreach (self::splits() as $split) {
            foreach ($split['platform'] as $role) {
                $map[$split['key'].':'.$role] = ['platform' => $role];
            }
            foreach ($split['organization'] as $role) {
                $map[$split['key'].':'.$role] = Manifest::ORGANIZATION_FUNCTION_ROLE;
            }
        }

        return $map;
    }

    /**
     * Vorschau ohne Änderung: je bisherige Rolle die neuen Modulrollen, die nicht übernommenen Rechte und die Anzahl
     * Konten. Keine Personendaten.
     *
     * @return list<array{role: string, platform: list<string>, organization: list<string>, unmapped: list<string>, accounts: int}>
     */
    public static function preview(): array
    {
        $counts = DB::table('user_roles')->selectRaw('role_id, count(*) as anzahl')->groupBy('role_id')
            ->pluck('anzahl', 'role_id')->all();
        $out = [];
        foreach (self::splits(withOperator: true) as $id => $split) {
            $out[] = ['role' => $split['key'], 'platform' => $split['platform'], 'organization' => $split['organization'],
                'unmapped' => $split['unmapped'], 'accounts' => (int) ($counts[$id] ?? 0)];
        }

        return $out;
    }

    /**
     * @return array<string, array{key: string, platform: list<string>, organization: list<string>, unmapped: list<string>}>
     */
    private static function splits(bool $withOperator = false): array
    {
        $out = [];
        foreach (Role::query()->orderBy('sort_order')->get() as $role) {
            if ($role->key === Manifest::OPERATOR_ROLE && ! $withOperator) {
                continue;
            }
            $split = Manifest::split($role->key, $role->permissionKeys());
            if ($role->key === Manifest::OPERATOR_ROLE) {
                $split = ['platform' => [], 'organization' => [], 'unmapped' => $role->permissionKeys()];
            }
            $out[(string) $role->id] = ['key' => $role->key, ...$split];
        }

        return $out;
    }
}
