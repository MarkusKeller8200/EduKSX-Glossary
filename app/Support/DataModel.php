<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datenmodell für die Seite «Für Entwickler» (#170): Tabellen, Spalten, Schlüssel und Verweise aus der Datenbank
 * gelesen, als ER-Diagramm (Mermaid) und als SQL-Script (nur Struktur, keine Daten). Je Stand der Migrationen
 * zwischengespeichert.
 */
final class DataModel
{
    /** Tabellen des Frameworks (Warteschlange, Sitzungen, Zwischenspeicher) – im Diagramm ausgeblendet. */
    public const FRAMEWORK = [
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions',
    ];

    /** Kurzbeschreibung je Tabelle. */
    public const DESCRIPTIONS = [
        'terms' => 'Begriff (Arbeitsstand); öffentlich ist nur die veröffentlichte Revision',
        'term_revisions' => 'Unveränderliche Revisionen mit Abbild und Änderungsjournal',
        'term_aliases' => 'Offizielle und alternative Schreibweisen, Suchbegriffe',
        'term_links' => 'Weitere Links eines Begriffs mit Titel und Reihenfolge (Hauptlink in terms.url); Teil der Revision',
        'term_categories' => 'Zuordnung Begriff ↔ Kategorie',
        'term_sources' => 'Zuordnung Begriff ↔ Herkunft mit Prüfdatum und Beleg',
        'term_user_overrides' => 'Meine Darstellung je Konto, mit Freigabe für die Organisation',
        'term_publication_events' => 'Veröffentlichen, Zurückziehen, Zusammenführen (Change-Feed)',
        'publication_releases' => 'Datenstände mit Nummer und Prüfsumme',
        'term_translations' => 'Übersetzungen eines Begriffs (fr, it, en); Teil der Revision',
        'search_misses' => 'Suchen ohne Treffer: Suchtext und Zähler, ohne Personenbezug (90 Tage)',
        'term_relations' => 'Beziehungen zwischen Begriffen (Nachfolger, siehe auch, Ober-/Unterbegriff); Teil der Revision',
        'category_translations' => 'Übersetzungen einer Kategorie',
        'source_translations' => 'Übersetzungen einer Herkunft',
        'categories' => 'Liste Kategorien',
        'sources' => 'Liste Herkunft',
        'duplicate_decisions' => 'Als mehrdeutig belassene Doppelte',
        'import_batches' => 'Protokoll der Excel-Importe',
        'proposals' => 'Vorschläge (neu, Korrektur) mit Status',
        'proposal_events' => 'Verlauf eines Vorschlags',
        'users' => 'Persönliche Konten',
        'user_identities' => 'Anmeldedienste (Microsoft)',
        'identity_links' => 'Verknüpfungen mit EduKSX-Ident (Core): Aussteller, Kennung, Konto, Zeitpunkt',
        'identity_link_blocks' => 'Verknüpfungen mit EduKSX-Ident, die eine Freigabe oder Klärung brauchen (Core): Konto, Aussteller, Zeitpunkte',
        'identity_link_block_identities' => 'Gelöste Verknüpfungen (Core): Prüfwert der Kennung, damit bis zur Freigabe kein neues Konto entsteht, höchstens 12 Monate',
        'identity_link_requests' => 'Anfragen an die Benutzerverwaltung nach dem Lösen (Core): Prüfwerte von Kennung und Code, höchstens 7 Tage',
        'account_factor_resets' => 'Zurücksetzen eines zweiten Faktors (Core): beteiligte Konten, Zeitpunkte, Prüfwerte von Link und Code; erledigte 30 Tage',
        'federation_logout_marks' => 'Abmeldungen, die EduKSX-Ident gemeldet hat (Core): Prüfwert und Zeitpunkt, höchstens 24 Stunden',
        'ident_reconciliation_marks' => 'Abgleich mit EduKSX-Ident (Core): Konten, die dort fehlen, bis zur Klärung gesperrt',
        'ident_reconciliation_runs' => 'Abgleich mit EduKSX-Ident (Core): Läufe mit Zahlen, ohne Personenbezug, 1 Jahr',
        'ident_reconciliation_settings' => 'Abgleich mit EduKSX-Ident (Core): Schwellen und offener Lauf nach dem Zurückspielen',
        'auth_mode_changes' => 'Wechsel des Anmeldemodus (Core), ohne Personenbezug',
        'user_audit' => 'Protokoll zu Konten, Rollen und Organisationen (bis 2026, nur noch lesen)',
        'security_events' => 'Sicherheitsprotokoll (Core), unveränderlich verkettet',
        'security_holds' => 'Halt auf Einträge des Sicherheitsprotokolls',
        'security_hold_entries' => 'Einträge unter einem Halt',
        'security_hold_requests' => 'Anträge zum Halt (zweite Person)',
        'security_closed_organizations' => 'Protokoll gelöschter Organisationen: Weisung und Abschluss, ohne Konten',
        'command_requests' => 'Offene Anträge für heikle Befehle auf dem Server (höchstens 7 Tage)',
        'security_target_ends' => 'Ende eines Ziels für die Frist des Protokolls',
        'roles' => 'Rollen',
        'access_states' => 'Rollenmodell aus Core: Sicherheitsversion je Organisation',
        'access_state_entries' => 'Rollenmodell aus Core: Sperren und Entzüge (nur Kennungen)',
        'access_rest_register' => 'Rollenmodell aus Core: Stand des Ruheregisters (ohne Konten)',
        'access_ident_transitions' => 'Rollenmodell aus Core: Organisationen im Übergang zu EduKSX-Ident',
        'access_assignments' => 'Rollenmodell aus Core: Zuweisungen in einer Organisation',
        'access_mappings' => 'Rollenmodell aus Core: Versionen der Zuordnung je Organisation',
        'access_manifest_releases' => 'Rollenmodell aus Core: freigegebener Stand der Rechte je Organisation',
        'access_custom_roles' => 'Rollenmodell aus Core: eigene Rollen einer Organisation',
        'access_platform_assignments' => 'Rollenmodell aus Core: Plattformrollen (befristet)',
        'access_role_proposals' => 'Rollenmodell aus Core: Vorschläge aus der Übernahme der bisherigen Rollen',
        'access_emergency_grants' => 'Rollenmodell aus Core: Notfallzugriffe des Plattformbetriebs',
        'access_platform_audit_requests' => 'Rollenmodell aus Core: Auskunft aus dem Protokoll zu zweit (höchstens 24 Stunden)',
        'access_closed_audit_requests' => 'Rollenmodell aus Core: Auskunft aus dem Protokoll einer gelöschten Organisation zu zweit (höchstens 24 Stunden)',
        'access_platform_cutover_marks' => 'Rollenmodell aus Core: Vermerke vor dem Wechsel zu EduKSX-Ident (höchstens 7 Tage)',
        'role_permissions' => 'Rechte je Rolle',
        'user_roles' => 'Rollen je Konto',
        'service_accounts' => 'Servicekonten (auch einer Organisation)',
        'service_account_tokens' => 'Token (nur Hash)',
        'service_account_audit' => 'Protokoll der Servicekonten',
        'service_account_audit_holds' => 'Einträge im Protokoll der Servicekonten unter einem Halt',
        'settings' => 'Allgemeine Einstellungen',
        'organizations' => 'Organisationen',
        'organization_members' => 'Mitgliedschaften (eine je Konto)',
        'organization_invitations' => 'Einladungen (14 Tage)',
        'organization_join_requests' => 'Beitrittsanfragen nach dem Vorschlag über die Domain (14 Tage)',
        'term_organization_overrides' => 'Darstellung der Organisation je Begriff',
    ];

    /**
     * @return list<array{name: string, beschreibung: string|null, framework: bool, spalten: list<array{name: string, typ: string, pflicht: bool, vorgabe: string|null, schluessel: string|null, verweis: string|null}>}>
     */
    public function tables(): array
    {
        /** @var list<array{name: string, beschreibung: string|null, framework: bool, spalten: list<array{name: string, typ: string, pflicht: bool, vorgabe: string|null, schluessel: string|null, verweis: string|null}>}> */
        return Cache::remember($this->key('tables'), 3600, function (): array {
            $tables = [];
            foreach (Schema::getTables() as $info) {
                $table = (string) $info['name'];
                if (str_starts_with($table, 'sqlite_')) {
                    continue;
                }
                $primary = [];
                $unique = [];
                foreach (Schema::getIndexes($table) as $index) {
                    $columns = array_map('strval', (array) $index['columns']);
                    if ($index['primary']) {
                        $primary = $columns;
                    } elseif ($index['unique'] && count($columns) === 1) {
                        $unique[] = $columns[0];
                    }
                }
                $references = [];
                foreach (Schema::getForeignKeys($table) as $fk) {
                    foreach (array_map('strval', (array) $fk['columns']) as $i => $column) {
                        $references[$column] = $fk['foreign_table'].'.'.((array) $fk['foreign_columns'])[$i];
                    }
                }
                $columns = [];
                foreach (Schema::getColumns($table) as $column) {
                    $name = (string) $column['name'];
                    $columns[] = [
                        'name' => $name,
                        'typ' => (string) $column['type'],
                        'pflicht' => ! $column['nullable'],
                        'vorgabe' => $column['default'] === null ? null : (string) $column['default'],
                        'schluessel' => in_array($name, $primary, true) ? 'PK' : (isset($references[$name]) ? 'FK' : (in_array($name, $unique, true) ? 'UK' : null)),
                        'verweis' => $references[$name] ?? null,
                    ];
                }
                $tables[] = [
                    'name' => $table,
                    'beschreibung' => self::DESCRIPTIONS[$table] ?? null,
                    'framework' => in_array($table, self::FRAMEWORK, true),
                    'spalten' => $columns,
                ];
            }
            usort($tables, fn (array $a, array $b): int => [$a['framework'], $a['name']] <=> [$b['framework'], $b['name']]);

            return $tables;
        });
    }

    /** ER-Diagramm (Mermaid erDiagram) der Tabellen des Glossary, ohne Framework-Tabellen. */
    public function mermaid(): string
    {
        $lines = ['erDiagram'];
        $tables = array_filter($this->tables(), fn (array $t): bool => ! $t['framework']);
        foreach ($tables as $table) {
            $lines[] = '    '.$table['name'].' {';
            foreach ($table['spalten'] as $column) {
                $type = preg_replace('/[^A-Za-z0-9_]/', '_', $column['typ']) ?: 'text';
                $lines[] = '        '.$type.' '.$column['name'].($column['schluessel'] !== null ? ' '.$column['schluessel'] : '');
            }
            $lines[] = '    }';
        }
        foreach ($tables as $table) {
            foreach ($table['spalten'] as $column) {
                if ($column['verweis'] === null) {
                    continue;
                }
                $target = explode('.', $column['verweis'])[0];
                $lines[] = '    '.$target.' ||--o{ '.$table['name'].' : "'.$column['name'].'"';
            }
        }

        return implode("\n", $lines)."\n";
    }

    /** SQL-Script der Struktur (SQLite), ohne Daten. */
    public function sql(): string
    {
        $out = ['-- EduKSX-Glossary – Datenmodell (nur Struktur, keine Daten), '.now()->toDateString(), '-- Datenbank: '.DB::connection()->getDriverName(), ''];
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return implode("\n", [...$out, '-- Script nur für SQLite verfügbar.', '']);
        }
        $rows = DB::select("select type, name, sql from sqlite_master where sql is not null and name not like 'sqlite_%' order by case type when 'table' then 0 else 1 end, name");
        foreach ($rows as $row) {
            $out[] = trim((string) $row->sql).';';
            $out[] = '';
        }

        return implode("\n", $out);
    }

    private function key(string $name): string
    {
        return 'datamodel.'.$name.'.'.(int) DB::table('migrations')->max('id');
    }
}
