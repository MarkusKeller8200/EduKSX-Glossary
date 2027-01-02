<?php

namespace App\Data;

use EduKSX\Core\Data\DataClass;

/**
 * Zweck je Tabelle (DB-Standard B9, API-Standard C9, #314): Zweck, Rechtsgrundlage bzw. Auftrag, Geltungsbereich (B1),
 * Betroffene, Empfänger und Löschfrist. Jede Tabelle (ohne Framework-Tabellen) gehört zu genau einem Zweck; ein Test
 * prüft das gegen die Datenbank. Daraus entsteht das Verzeichnis der Bearbeitungen docs/DATENSCHUTZ-VERZEICHNIS.md
 * (php artisan glossary:verzeichnis). Fristen wie im Löschkonzept (docs/LOESCHKONZEPT.md). Arbeitshilfe, keine
 * Rechtsberatung – rechtliche Prüfung mit #278 und #66.
 */
final class Purposes
{
    /**
     * @var array<string, array{
     *     purpose: string, basis: string, scope: string, subjects: string, recipients: string, retention: string,
     *     tables: list<string>, operations: list<string>
     * }>
     */
    public const MAP = [
        'directory' => [
            'purpose' => 'Öffentliches Begriffsverzeichnis: Begriffe erfassen, prüfen, veröffentlichen, suchen und an Abnehmer abgeben',
            'basis' => 'Auftrag des Betreibers (Verzeichnis für Schulen und Gemeinden); veröffentlichte Daten unter CC BY 4.0',
            'scope' => 'global',
            'subjects' => 'keine (Fachdaten); im Journal Redaktion als Bezeichnung',
            'recipients' => 'öffentlich (Website, API, Change-Feed, Exporte, GitHub Pages, MCP-Server für KI-Assistenten)',
            'retention' => 'dauerhaft; Begriffe werden zurückgezogen statt gelöscht; Personenbezug im Journal bei Kontolöschung entfernt',
            'tables' => [
                'terms', 'term_aliases', 'term_categories', 'term_sources', 'term_translations', 'term_relations', 'term_links',
                'categories', 'category_translations', 'sources', 'source_translations', 'term_revisions',
                'term_publication_events', 'publication_releases', 'duplicate_decisions',
            ],
            'operations' => [
                'getStatus', 'listTerms', 'getTerm', 'getIndex', 'listCategories', 'listSources', 'getLatestRelease',
                'listChanges', 'exportTerms',
            ],
        ],
        'accounts' => [
            'purpose' => 'Konten, Anmeldung und Rechte (Redaktion, Moderation, Verwaltung, Community); zwei Notfallkonten ohne Person für den Ausfall von EduKSX-Ident',
            'basis' => 'Nutzungsbedingungen bei der Registrierung; Anmeldung mit Microsoft oder EduKSX-Ident nur nach Verknüpfung durch die Person; mit `GLOSSARY_IDENT_ROLLEN` entsteht bei der ersten Anmeldung über EduKSX-Ident ein Konto, wenn die Schule dort eine Rolle zugewiesen hat',
            'scope' => 'Plattform/intern',
            'subjects' => 'registrierte Personen (Lehrpersonen, Schulverwaltung, Gemeinden, Fachpersonen)',
            'recipients' => 'Verwaltung des Glossary; Mail-Versand (Bestätigung, Hinweise); zwei Funktionsadressen des Betriebs (nur Ereignisse der Notfallkonten, #893); eine Funktionsadresse für jedes Zurücksetzen eines zweiten Faktors (#894)',
            'retention' => 'Notfallkonten bis zum Entfernen auf dem Server; unbestätigt 7 Tage; inaktiv ohne Rolle 24 Monate, aus EduKSX-Ident 12 Monate (Hinweis 30 Tage vorher); aus EduKSX-Ident 30 Tage nach dem Ende bei der Schule; auf Wunsch endgültig nach 30 Tagen; Bewerbungen 24 Monate nach dem Entscheid; Verknüpfung mit EduKSX-Ident bis zum Lösen oder zur Kontolöschung; Sperre einer neuen Verknüpfung bis zu deren Abschluss, zur Klärung oder zur Kontolöschung, Prüfwert der gelösten Identität höchstens 12 Monate (ZU PRÜFEN), Anfragen dazu höchstens 7 Tage; Zurücksetzen des zweiten Faktors 30 Tage nach dem Abschluss, der letzte Vorgang bis zum neuen Faktor; Grund einer Sperre bis zum Entsperren; von Ident gemeldete Abmeldungen 24 Stunden; Vermerke aus dem Abgleich mit Ident bis zur Aufhebung oder Kontolöschung, Läufe ohne Personenbezug 1 Jahr',
            'tables' => ['users', 'user_identities', 'identity_links', 'identity_link_blocks', 'identity_link_block_identities', 'identity_link_requests', 'account_factor_resets', 'auth_mode_changes', 'federation_logout_marks', 'ident_reconciliation_marks', 'ident_reconciliation_runs', 'ident_reconciliation_settings', 'roles', 'user_roles', 'role_permissions', 'role_requests'],
            'operations' => [],
        ],
        'security_log' => [
            'purpose' => 'Nachvollziehbarkeit und Informationssicherheit: Änderungen, Rechte, Anmeldedienste, An- und Abmeldung mit EduKSX-Ident, Servicekonten, Zugriffe von Servicekonten und Diensten; keine Verhaltenskontrolle',
            'basis' => 'Pflicht zur Informationssicherheit und Nachvollziehbarkeit von Änderungen',
            'scope' => 'Plattform/intern',
            'subjects' => 'Personen, die etwas ändern oder deren Konto geändert wird; verantwortliche, vorgeschlagene und bisherige Person eines Servicekontos (indirekt)',
            'recipients' => 'Developer und Verwaltung des Glossary; Organisations-Admins für die eigene Organisation; verantwortliche Person für ihr Servicekonto (nur Servicekonten und Dienste)',
            'retention' => '1 Jahr nach Eintrag; personenbezogene Werte nie gespeichert (nur «geändert»); Bezug bei Kontolöschung entfernt. Sicherheitsprotokoll des Core: unveränderlich verkettet; Kennungen, feste Werte, Begründung ohne Personendaten; nach Kontolöschung Pseudonym bis Fristablauf; Halt bei Vorfall oder Gesuch. Offener Antrag für einen heiklen Befehl auf dem Server (Konto und Kürzel der ausführenden Person) höchstens 7 Tage',
            'tables' => ['user_audit', 'service_account_audit', 'data_changes', 'security_events', 'security_holds', 'security_hold_entries', 'security_hold_requests', 'security_target_ends',
                'security_closed_organizations', 'service_account_audit_holds', 'command_requests'],
            'operations' => [],
        ],
        'rights' => [
            'purpose' => 'Rechte nach dem Rollenmodell aus eduksx/core: Zuweisungen in der Organisation, Plattformrollen, Vorschläge aus der Übernahme der bisherigen Rollen, Sperrstand',
            'basis' => 'Pflicht zur Informationssicherheit (Rechte nur nach Bedarf, befristet, nachvollziehbar); nur bei eingeschaltetem Schalter GLOSSARY_ACCESS_CORE beschrieben',
            'scope' => 'Plattform/intern; Organisation',
            'subjects' => 'Personen mit Rechten in der Redaktion, Verwaltung oder einer Organisation sowie die Personen, die vergeben oder bestätigen',
            'recipients' => 'Plattformbetrieb; Benutzerverwaltung; Organisations-Admins für die eigene Organisation; Mail ohne Namen an den Plattformbetrieb (Funktionsadresse und Konten mit Betriebsrolle) beim Umschalten und beim Rückweg',
            'retention' => 'Zuweisungen und Plattformrollen 5 Jahre nach Ende; offene Vorschläge verfallen nach 30 Tagen, entschiedene nach 1 Jahr gelöscht; Auskunft zu zweit höchstens 24 Stunden; Vermerke vor dem Wechsel zu EduKSX-Ident höchstens 7 Tage; Notfallzugriffe 5 Jahre nach Ende; beim Löschen eines Kontos sofort entfernt',
            'tables' => [
                'access_states', 'access_state_entries', 'access_assignments', 'access_mappings', 'access_manifest_releases',
                'access_custom_roles', 'access_platform_assignments', 'access_role_proposals', 'access_emergency_grants',
                'access_platform_audit_requests', 'access_closed_audit_requests', 'access_platform_cutover_marks', 'access_rest_register', 'access_ident_transitions',
            ],
            'operations' => [],
        ],
        'organizations' => [
            'purpose' => 'Organisationen (Schulen, Gemeinden): Mitglieder, Einladungen, Darstellung der Organisation',
            'basis' => 'Nutzungsbedingungen; Organisation durch eine berechtigte Person angelegt',
            'scope' => 'Organisation',
            'subjects' => 'Mitglieder, eingeladene und anfragende Personen einer Organisation',
            'recipients' => 'Mitglieder der Organisation; Servicekonten und Dienste mit Token von EduKSX-Ident für die Organisation (Scope glossary:terms.read)',
            'retention' => 'Einladungen bis Ablauf; Beitrittsanfragen 14 Tage bzw. bis zum Entscheid; Organisation im Papierkorb 30 Tage, dann endgültig',
            'tables' => ['organizations', 'organization_members', 'organization_invitations', 'organization_join_requests', 'term_organization_overrides'],
            'operations' => ['listOrganizationTerms', 'getOrganizationTerm'],
        ],
        'personal_display' => [
            'purpose' => 'Persönliche Darstellung von Begriffen («Meine Darstellung»)',
            'basis' => 'Nutzungsbedingungen; freiwillige Angaben der Person',
            'scope' => 'Persönlich',
            'subjects' => 'die Person selbst',
            'recipients' => 'nur die Person; nach Freigabe ihre Organisation',
            'retention' => 'mit dem Konto',
            'tables' => ['term_user_overrides'],
            'operations' => [],
        ],
        'proposals' => [
            'purpose' => 'Vorschläge für neue Begriffe und Korrekturen, Moderation',
            'basis' => 'Nutzungsbedingungen; Mitwirkung am Verzeichnis',
            'scope' => 'Organisation bzw. Persönlich',
            'subjects' => 'Personen und Servicekonten, die Vorschläge einreichen; Moderation',
            'recipients' => 'Moderation; Organisations-Admins für Vorschläge ihrer Mitglieder',
            'retention' => '24 Monate nach Abschluss mit Personenbezug, dann ohne; bei Kontolöschung sofort ohne',
            'tables' => ['proposals', 'proposal_events'],
            'operations' => ['createProposal', 'getProposal', 'withdrawProposal'],
        ],
        'integrations' => [
            'purpose' => 'Schnittstellen für Integrationen (Servicekonten und Tokens), Ereignisse der Plattform',
            'basis' => 'Nutzungsbedingungen; Servicekonto durch eine berechtigte Person angelegt',
            'scope' => 'Organisation bzw. Plattform/intern',
            'subjects' => 'verantwortliche und als neue vorgeschlagene Person des Servicekontos',
            'recipients' => 'Integrationen mit gültigem Token (z. B. Intranet); EduKSX-Ident (Ereignisse)',
            'retention' => 'Tokens bis Ablauf bzw. Widerruf; Vorschlag für eine neue verantwortliche Person gilt 14 Tage; Ereignis-IDs 30 Tage; Idempotency-Keys 24 Stunden',
            'tables' => ['service_accounts', 'service_account_tokens', 'received_events', 'api_idempotency_keys'],
            'operations' => ['getServiceWhoami'],
        ],
        'operations' => [
            'purpose' => 'Betrieb und Verbesserung: Einstellungen, Importe aus dem Intranet, Suchen ohne Treffer',
            'basis' => 'Betrieb des Verzeichnisses',
            'scope' => 'Plattform/intern',
            'subjects' => 'Person, die importiert (als Bezeichnung); sonst keine',
            'recipients' => 'Redaktion und Verwaltung des Glossary; eigene Umgebungen dev, test und prod (Entwicklungs-Sync, ohne Konten)',
            'retention' => 'Import-Protokoll 12 Monate; Suchen ohne Treffer 90 Tage nach dem letzten Auftreten; Einstellungen und Gegenstellen des Entwicklungs-Syncs dauerhaft',
            'tables' => ['settings', 'import_batches', 'search_misses', 'sync_peers'],
            // interne Endpunkte des Entwicklungs-Syncs (#703, x-eduksx-internal)
            'operations' => ['getSyncState', 'readSyncItems', 'getSyncDump', 'uploadSyncItems'],
        ],
        // Kandidaten aus Erweiterung und Einbindung (#480, DEC-042)
        'candidates' => [
            'purpose' => 'Fehlende Begriffe und falsche Erklärungen melden (Erweiterung, Einbindung), Sichtung durch die Redaktion',
            'basis' => 'Auftrag des Betreibers (Verzeichnis pflegen); Meldung freiwillig, auch ohne Konto',
            'scope' => 'global',
            'subjects' => 'meldende Person nur, wenn angemeldet (Verknüpfung mit dem Konto); Kommentare können Angaben enthalten',
            'recipients' => 'Redaktion (Recht «edit-terms»)',
            'retention' => 'Kommentare und Verknüpfung mit dem Konto 24 Monate nach dem Entscheid; das Wort selbst dauerhaft (damit Verworfenes nicht wiederkommt)',
            'tables' => ['term_candidates'],
            'operations' => [],
        ],
        // Statistik ohne Cookies (#495)
        'statistics' => [
            'purpose' => 'Nutzung des Verzeichnisses verstehen (welche Begriffe gebraucht werden, über welchen Kanal), ohne Personenbezug',
            'basis' => 'Auftrag des Betreibers; nur Tageszähler, keine Cookies, keine IP-Adressen, keine Wiedererkennung',
            'scope' => 'Plattform/intern',
            'subjects' => 'keine (nur Zähler je Tag, Kanal und Begriff)',
            'recipients' => 'Redaktion (Recht «edit-terms»)',
            'retention' => '25 Monate',
            'tables' => ['usage_counts'],
            'operations' => [],
        ],
        // Mail-Protokoll (#463)
        'mail_log' => [
            'purpose' => 'Nachweis und Fehlersuche beim Mailversand',
            'basis' => 'Betrieb des Verzeichnisses',
            'scope' => 'Plattform/intern',
            'subjects' => 'Empfängerinnen und Empfänger (Adresse gekürzt, z. B. m***@schule.ch); kein Inhalt',
            'recipients' => 'Systemverwaltung (Recht «system»); Mailserver des Betreibers',
            'retention' => '90 Tage',
            'tables' => ['mail_log'],
            'operations' => [],
        ],
        // Mail-Verbindungen aus eduksx/core (#657)
        'mail_connections' => [
            'purpose' => 'Mailversand über eine eingerichtete Verbindung (Absender, Zugangsdaten)',
            'basis' => 'Betrieb des Verzeichnisses',
            'scope' => 'Plattform/intern',
            'subjects' => 'Betreiber (Absender- und Antwortadresse, Benutzername); Zugangsdaten verschlüsselt',
            'recipients' => 'Systemverwaltung (Recht «system»); Mailserver bzw. Mail-Dienst der Verbindung',
            'retention' => 'bis die Verbindung entfernt wird',
            'tables' => ['mail_connections'],
            'operations' => [],
        ],
    ];

    /** Zweck einer Tabelle; null, wenn keiner festgelegt ist. */
    public static function of(string $table): ?string
    {
        foreach (self::MAP as $key => $purpose) {
            if (in_array($table, $purpose['tables'], true)) {
                return $key;
            }
        }

        return null;
    }

    /** Höchste Datenklasse der Spalten einer Tabelle (aus DataClasses). */
    public static function highestClass(string $table): DataClass
    {
        $order = [DataClass::Public, DataClass::Internal, DataClass::Personal, DataClass::Sensitive, DataClass::Secret];
        $max = 0;
        foreach (DataClasses::MAP[$table] ?? [] as $class) {
            $max = max($max, (int) array_search($class, $order, true));
        }

        return $order[$max];
    }
}
