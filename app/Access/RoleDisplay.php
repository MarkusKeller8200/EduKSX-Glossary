<?php

namespace App\Access;

use App\Access\Schema2\Manifest;
use App\Access\Sso\IdentRoles;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Rollen für die Anzeige in der Kopfzeile und unter «Mein Konto» (#838). Mit dem Rollenmodell des Core
 * ({@see CoreAccess::active()}) die wirksamen Rollen der laufenden Sitzung, sonst die Rollen des Glossary. Nur Anzeige:
 * Was jemand darf, entscheiden allein die Gates.
 */
final class RoleDisplay
{
    /** Rollen des Glossary (Schlüssel) → Bezeichnung in der Kopfzeile; angezeigt wird die höchste (#146). */
    private const LEGACY = [
        'developer' => 'Developer',
        'admin' => 'Admin',
        'moderator' => 'Moderator',
        'org-admin' => 'Organisations-Admin',
        'user' => 'Benutzer',
        'guest' => 'Gast',
    ];

    /** Zugangsrolle: Konto mit Grundrechten, von der Schule in EduKSX-Ident gegeben (GR9) */
    private const ACCESS = 'Zugang über die Schule';

    /** Modulrollen nach Manifest → Bezeichnung, die höchste zuerst. */
    public const LABELS = [
        'operator' => 'Betrieb',
        'user_manager' => 'Benutzerverwaltung',
        'editor' => 'Redaktion',
        'moderator' => 'Moderation',
        'service_manager' => 'Servicekonten',
        'org_manager' => 'Organisation verwalten',
        'org_service_manager' => 'Servicekonten der Organisation',
        'log_reader' => 'Personen in Protokollen',   // ergänzt die Betriebsrolle (#766)
        'developer' => 'Entwicklung',   // nur der Entwicklermodus (#901), nicht das bisherige «Developer»
        Manifest::MEMBER_ROLE => self::ACCESS,
    ];

    /** Bezeichnung in der Kopfzeile: die höchste Rolle. */
    public static function highest(User $user): string
    {
        if (CoreAccess::active()) {
            $highest = self::effective($user)[0]['name'] ?? null;

            return $highest !== null && $highest !== self::ACCESS ? $highest : (array_filter($user->permissions(), Permission::isBasic(...)) !== [] ? 'Benutzer' : 'ohne Rolle');
        }
        $keys = $user->roleKeys();
        foreach (self::LEGACY as $key => $label) {
            if (in_array($key, $keys, true)) {
                return $label;
            }
        }

        return 'ohne Rolle';
    }

    /**
     * Wirksame Rollen der laufenden Sitzung mit Herkunft und letztem Tag (`bis`; null = unbefristet).
     *
     * @return list<array{name: string, ident: bool, bis: string|null}>
     */
    public static function effective(User $user): array
    {
        $roles = CoreAccess::rolesInEffect($user);
        $ident = IdentRoles::session($user);
        $out = [];
        foreach (self::LABELS as $role => $label) {
            if (array_key_exists($role, $roles)) {
                // der Ablauf ist exklusiv: Endet die Rolle um Mitternacht, ist der Vortag der letzte Tag
                $out[] = ['name' => $label, 'ident' => $ident, 'bis' => $roles[$role] === null ? null
                    : CarbonImmutable::instance($roles[$role])->subSecond()->setTimezone((string) config('app.timezone'))->toDateString()];
            }
        }

        return $out;
    }
}
