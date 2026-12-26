<?php

namespace App\Enums;

use App\Access\Schema2\Manifest;

/**
 * Rolle in einer Organisation.
 * Werte englisch (KONZEPT-KONVENTIONEN K2, #275), Anzeige über label(); Werte bis 0.11.0 über legacyMap().
 */
enum MemberRole: string
{
    use EnumValues;

    case Admin = 'admin';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Organisations-Admin',
            self::Member => 'Mitglied',
        };
    }

    /**
     * Rechte im Manifest, die die Rolle in der eigenen Organisation gibt (#765). In Organisationen, die EduKSX-Ident führt,
     * kommt dasselbe Recht aus der Modulrolle `org_manager`.
     *
     * @return list<string>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Admin => [Manifest::ORGANIZATION_ABILITY],
            self::Member => [],
        };
    }

    /** @return array<string, string> Wert bis 0.11.0 → Wert */
    public static function legacyMap(): array
    {
        return [
            'admin' => 'admin',
            'member' => 'member',
        ];
    }
}
