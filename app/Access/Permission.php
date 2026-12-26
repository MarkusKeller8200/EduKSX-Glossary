<?php

namespace App\Access;

use App\Models\User;
use App\Support\DeveloperMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Rechte des Glossary (docs/KONZEPT-BENUTZER.md Abschnitt 3, DEC-017). Rollen bündeln Rechte; geprüft wird immer das
 * Recht (Gate), nie der Rollenname. Drei Schutzklassen:
 *
 * - normal: durch die Rollenverwaltung anpassbar
 * - privileged: nur innerhalb der eigenen Verwaltungsgrenze vergebbar, niemand erhöht eigene Rechte
 * - system: nur Developer, nicht über die Rollen-Matrix änderbar
 */
final class Permission
{
    public const NORMAL = 'normal';

    public const PRIVILEGED = 'privileged';

    public const SYSTEM = 'system';

    /** @var array<string, array{label: string, class: string}> */
    public const ALL = [
        'propose' => ['label' => 'Vorschläge einreichen', 'class' => self::NORMAL],
        'export' => ['label' => 'Exportieren (Excel, CSV, PDF)', 'class' => self::NORMAL],
        'personal-display' => ['label' => 'Persönliche Darstellung', 'class' => self::NORMAL],
        'create-organization' => ['label' => 'Organisation gründen', 'class' => self::NORMAL],
        'moderate' => ['label' => 'Vorschläge prüfen', 'class' => self::NORMAL],
        'edit-terms' => ['label' => 'Begriffe bearbeiten (Entwurf)', 'class' => self::NORMAL],
        'publish' => ['label' => 'Veröffentlichen und zurückziehen', 'class' => self::PRIVILEGED],
        'edit-official' => ['label' => 'Offizielle Felder ändern', 'class' => self::PRIVILEGED],
        'manage-users' => ['label' => 'Benutzer und Rollen verwalten', 'class' => self::PRIVILEGED],
        'import' => ['label' => 'Excel-Import', 'class' => self::PRIVILEGED],
        'lists' => ['label' => 'Listen (Kategorien, Herkunft) pflegen', 'class' => self::PRIVILEGED],
        'service-tokens' => ['label' => 'Servicekonten und Token verwalten', 'class' => self::PRIVILEGED],
        'settings' => ['label' => 'Allgemeine Einstellungen', 'class' => self::SYSTEM],
        'system' => ['label' => 'System und Sicherheit', 'class' => self::SYSTEM],
        // Name nach EduKSX-Architektur KONZEPT-ROLLEN §4; wirkt nur auf dev und test (App\Support\DeveloperMode, #884)
        'system.develop' => ['label' => 'Entwicklermodus (nur dev und test)', 'class' => self::SYSTEM],
        self::LOG_PERSONS => ['label' => 'Personen in Protokollen der Administration sehen', 'class' => self::SYSTEM],
    ];

    /**
     * Felder mit Personendaten in Mail-Protokoll, Verlauf der Updates und Änderungen der Einstellungen (#766). Das Recht zeigt
     * diese Felder nur auf Seiten, die die Person ohnehin öffnen darf; allein öffnet es nichts.
     */
    public const LOG_PERSONS = 'logs.read_persons';

    /**
     * Rechte mit zweitem Faktor, die für sich allein nichts öffnen: Sie geben keinen Zugang zur Administration und schützen ein
     * Konto nicht vor der Benutzerverwaltung.
     *
     * @var list<string>
     */
    public const SUPPLEMENTARY = [DeveloperMode::PERMISSION, self::LOG_PERSONS];

    /**
     * Grundrechte der Rollen Benutzer und Organisations-Admin (#110): ohne Zugang zur Administration und ohne
     * zweiten Faktor; «create-organization» seit #148. Alle anderen Rechte öffnen /admin und verlangen den zweiten Faktor.
     *
     * @var list<string>
     */
    public const BASIC = ['propose', 'export', 'personal-display', 'create-organization'];

    public static function isBasic(string $permission): bool
    {
        return in_array($permission, self::BASIC, true);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function exists(string $permission): bool
    {
        return isset(self::ALL[$permission]);
    }

    public static function classOf(string $permission): string
    {
        return self::ALL[$permission]['class'] ?? self::SYSTEM;
    }

    /**
     * Rechte, die den zweiten Faktor verlangen: alles ausser den Grundrechten (BASIC, docs/KONZEPT-BENUTZER.md 5.3).
     * Welche davon die Administration öffnen, sagt {@see self::opensAdministration()}.
     *
     * @return list<string>
     */
    public static function privilegedArea(): array
    {
        return array_values(array_diff(self::keys(), self::BASIC));
    }

    /**
     * Öffnet das Recht die Administration? Alle ausser den Grundrechten, dem Entwicklermodus (#901) und dem Recht auf Personen
     * in Protokollen (#766), siehe {@see self::SUPPLEMENTARY}.
     */
    public static function opensAdministration(string $permission): bool
    {
        return ! self::isBasic($permission) && ! in_array($permission, self::SUPPLEMENTARY, true);
    }

    /** Sieht die angemeldete Person Personen in Protokollen? Ohne das Recht wird nicht am Gate gefragt: Sonst stünde bei jedem Seitenaufruf eine Abweisung im Protokoll (P47 Auflage 251). */
    public static function seesLogPersons(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasPermission(self::LOG_PERSONS) && Gate::allows(self::LOG_PERSONS);
    }
}
