# Verzeichnis der Bearbeitungen – Modul `glossary`

Erzeugt aus `app/Data/Purposes.php` und `app/Data/DataClasses.php` mit `php artisan glossary:verzeichnis` – nicht
von Hand ändern. Vorlage: EduKSX-Architektur `docs/vorlagen/DATENSCHUTZ-VERZEICHNIS.md`. Grundlage: DB-Standard
B7–B9, API-Standard C9. Arbeitshilfe, keine Rechtsberatung; rechtliche Prüfung durch eine Fachperson offen (#278, #66).
Fristen festgelegt am 03.12.2026 (#576).

## 1. Angaben zum Modul

| Feld | Inhalt |
| --- | --- |
| Modul (Schlüssel, Marketingname) | `glossary`, EduKSX-Glossary |
| Betriebsart | zentral; selbst gehostet möglich (docs/SELBST-HOSTEN.md) |
| Verantwortliche (Datenherrschaft) | Betreiber des Glossary; bei Organisationen die Schule bzw. Gemeinde für ihre Darstellung |
| Anwendbares Recht | IDG ZH / DSG / DSGVO (strengstes gilt, DB B7) |
| Höchste Datenklasse | personenbezogen (Konten); keine besonders schützenswerten Daten |
| Folgenabschätzung nötig? | Kurz-Folgenabschätzung vor dem öffentlichen Betrieb (DB B10, #278) |
| Datenort | Hosting, Sicherungen und Protokolle in der Schweiz (docs/KONZEPT-HOSTING.md) |

## 2. Bearbeitungen

| Zweck | Rechtsgrundlage / Auftrag | Geltungsbereich | Betroffene | Datenkategorien (höchste Klasse je Tabelle) | Tabellen | Operationen (`operationId`) | Empfänger | Löschfrist |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Öffentliches Begriffsverzeichnis: Begriffe erfassen, prüfen, veröffentlichen, suchen und an Abnehmer abgeben | Auftrag des Betreibers (Verzeichnis für Schulen und Gemeinden); veröffentlichte Daten unter CC BY 4.0 | global | keine (Fachdaten); im Journal Redaktion als Bezeichnung | intern (13); personenbezogen (2) | `terms`, `term_aliases`, `term_categories`, `term_sources`, `term_translations`, `term_relations`, `term_links`, `categories`, `category_translations`, `sources`, `source_translations`, `term_revisions`, `term_publication_events`, `publication_releases`, `duplicate_decisions` | `getStatus`, `listTerms`, `getTerm`, `getIndex`, `listCategories`, `listSources`, `getLatestRelease`, `listChanges`, `exportTerms` | öffentlich (Website, API, Change-Feed, Exporte, GitHub Pages, MCP-Server für KI-Assistenten) | dauerhaft; Begriffe werden zurückgezogen statt gelöscht; Personenbezug im Journal bei Kontolöschung entfernt |
| Konten, Anmeldung und Rechte (Redaktion, Moderation, Verwaltung, Community) | Nutzungsbedingungen bei der Registrierung; Anmeldung mit Microsoft oder EduKSX-Ident nur nach Verknüpfung durch die Person; mit `GLOSSARY_IDENT_ROLLEN` entsteht bei der ersten Anmeldung über EduKSX-Ident ein Konto, wenn die Schule dort eine Rolle zugewiesen hat | Plattform/intern | registrierte Personen (Lehrpersonen, Schulverwaltung, Gemeinden, Fachpersonen) | geheim (1); personenbezogen (8); intern (6) | `users`, `user_identities`, `identity_links`, `identity_link_blocks`, `identity_link_block_identities`, `identity_link_requests`, `auth_mode_changes`, `federation_logout_marks`, `ident_reconciliation_marks`, `ident_reconciliation_runs`, `ident_reconciliation_settings`, `roles`, `user_roles`, `role_permissions`, `role_requests` | – | Verwaltung des Glossary; Mail-Versand (Bestätigung, Hinweise) | unbestätigt 7 Tage; inaktiv ohne Rolle 24 Monate, aus EduKSX-Ident 12 Monate (Hinweis 30 Tage vorher); aus EduKSX-Ident 30 Tage nach dem Ende bei der Schule; auf Wunsch endgültig nach 30 Tagen; Bewerbungen 24 Monate nach dem Entscheid; Verknüpfung mit EduKSX-Ident bis zum Lösen oder zur Kontolöschung; Sperre einer neuen Verknüpfung bis zu deren Abschluss, zur Klärung oder zur Kontolöschung, Prüfwert der gelösten Identität höchstens 12 Monate (ZU PRÜFEN), Anfragen dazu höchstens 7 Tage; von Ident gemeldete Abmeldungen 24 Stunden; Vermerke aus dem Abgleich mit Ident bis zur Aufhebung oder Kontolöschung, Läufe ohne Personenbezug 1 Jahr |
| Nachvollziehbarkeit und Informationssicherheit: Änderungen, Rechte, Anmeldedienste, An- und Abmeldung mit EduKSX-Ident, Servicekonten, Zugriffe von Servicekonten und Diensten; keine Verhaltenskontrolle | Pflicht zur Informationssicherheit und Nachvollziehbarkeit von Änderungen | Plattform/intern | Personen, die etwas ändern oder deren Konto geändert wird; verantwortliche Person eines Servicekontos (indirekt) | personenbezogen (6); intern (2) | `user_audit`, `service_account_audit`, `data_changes`, `security_events`, `security_holds`, `security_hold_entries`, `security_hold_requests`, `security_target_ends` | – | Developer und Verwaltung des Glossary; Organisations-Admins für die eigene Organisation; verantwortliche Person für ihr Servicekonto (nur Servicekonten und Dienste) | 1 Jahr nach Eintrag; personenbezogene Werte nie gespeichert (nur «geändert»); Bezug bei Kontolöschung entfernt. Sicherheitsprotokoll des Core: unveränderlich verkettet; Kennungen, feste Werte, Begründung ohne Personendaten; nach Kontolöschung Pseudonym bis Fristablauf; Halt bei Vorfall oder Gesuch |
| Rechte nach dem Rollenmodell aus eduksx/core: Zuweisungen in der Organisation, Plattformrollen, Vorschläge aus der Übernahme der bisherigen Rollen, Sperrstand | Pflicht zur Informationssicherheit (Rechte nur nach Bedarf, befristet, nachvollziehbar); nur bei eingeschaltetem Schalter GLOSSARY_ACCESS_CORE beschrieben | Plattform/intern; Organisation | Personen mit Rechten in der Redaktion, Verwaltung oder einer Organisation sowie die Personen, die vergeben oder bestätigen | intern (3); personenbezogen (9) | `access_states`, `access_state_entries`, `access_assignments`, `access_mappings`, `access_manifest_releases`, `access_custom_roles`, `access_platform_assignments`, `access_role_proposals`, `access_emergency_grants`, `access_platform_audit_requests`, `access_rest_register`, `access_ident_transitions` | – | Plattformbetrieb; Benutzerverwaltung; Organisations-Admins für die eigene Organisation; Mail ohne Namen an den Plattformbetrieb (Funktionsadresse und Konten mit Betriebsrolle) beim Umschalten und beim Rückweg | Zuweisungen und Plattformrollen 5 Jahre nach Ende; offene Vorschläge verfallen nach 30 Tagen, entschiedene nach 1 Jahr gelöscht; Auskunft zu zweit höchstens 24 Stunden; Notfallzugriffe 5 Jahre nach Ende; beim Löschen eines Kontos sofort entfernt |
| Organisationen (Schulen, Gemeinden): Mitglieder, Einladungen, Darstellung der Organisation | Nutzungsbedingungen; Organisation durch eine berechtigte Person angelegt | Organisation | Mitglieder, eingeladene und anfragende Personen einer Organisation | intern (4); personenbezogen (1) | `organizations`, `organization_members`, `organization_invitations`, `organization_join_requests`, `term_organization_overrides` | `listOrganizationTerms`, `getOrganizationTerm` | Mitglieder der Organisation; Servicekonten und Dienste mit Token von EduKSX-Ident für die Organisation (Scope glossary:terms.read) | Einladungen bis Ablauf; Beitrittsanfragen 14 Tage bzw. bis zum Entscheid; Organisation im Papierkorb 30 Tage, dann endgültig |
| Persönliche Darstellung von Begriffen («Meine Darstellung») | Nutzungsbedingungen; freiwillige Angaben der Person | Persönlich | die Person selbst | personenbezogen (1) | `term_user_overrides` | – | nur die Person; nach Freigabe ihre Organisation | mit dem Konto |
| Vorschläge für neue Begriffe und Korrekturen, Moderation | Nutzungsbedingungen; Mitwirkung am Verzeichnis | Organisation bzw. Persönlich | Personen und Servicekonten, die Vorschläge einreichen; Moderation | personenbezogen (2) | `proposals`, `proposal_events` | `createProposal`, `getProposal`, `withdrawProposal` | Moderation; Organisations-Admins für Vorschläge ihrer Mitglieder | 24 Monate nach Abschluss mit Personenbezug, dann ohne; bei Kontolöschung sofort ohne |
| Schnittstellen für Integrationen (Servicekonten und Tokens), Ereignisse der Plattform | Nutzungsbedingungen; Servicekonto durch eine berechtigte Person angelegt | Organisation bzw. Plattform/intern | verantwortliche Person des Servicekontos | intern (3); geheim (1) | `service_accounts`, `service_account_tokens`, `received_events`, `api_idempotency_keys` | `getServiceWhoami` | Integrationen mit gültigem Token (z. B. Intranet); EduKSX-Ident (Ereignisse) | Tokens bis Ablauf bzw. Widerruf; Ereignis-IDs 30 Tage; Idempotency-Keys 24 Stunden |
| Betrieb und Verbesserung: Einstellungen, Importe aus dem Intranet, Suchen ohne Treffer | Betrieb des Verzeichnisses | Plattform/intern | Person, die importiert (als Bezeichnung); sonst keine | intern (2); personenbezogen (1); geheim (1) | `settings`, `import_batches`, `search_misses`, `sync_peers` | `getSyncState`, `readSyncItems`, `getSyncDump`, `uploadSyncItems` | Redaktion und Verwaltung des Glossary; eigene Umgebungen dev, test und prod (Entwicklungs-Sync, ohne Konten) | Import-Protokoll 12 Monate; Suchen ohne Treffer 90 Tage nach dem letzten Auftreten; Einstellungen und Gegenstellen des Entwicklungs-Syncs dauerhaft |
| Fehlende Begriffe und falsche Erklärungen melden (Erweiterung, Einbindung), Sichtung durch die Redaktion | Auftrag des Betreibers (Verzeichnis pflegen); Meldung freiwillig, auch ohne Konto | global | meldende Person nur, wenn angemeldet (Verknüpfung mit dem Konto); Kommentare können Angaben enthalten | personenbezogen (1) | `term_candidates` | – | Redaktion (Recht «edit-terms») | Kommentare und Verknüpfung mit dem Konto 24 Monate nach dem Entscheid; das Wort selbst dauerhaft (damit Verworfenes nicht wiederkommt) |
| Nutzung des Verzeichnisses verstehen (welche Begriffe gebraucht werden, über welchen Kanal), ohne Personenbezug | Auftrag des Betreibers; nur Tageszähler, keine Cookies, keine IP-Adressen, keine Wiedererkennung | Plattform/intern | keine (nur Zähler je Tag, Kanal und Begriff) | intern (1) | `usage_counts` | – | Redaktion (Recht «edit-terms») | 25 Monate |
| Nachweis und Fehlersuche beim Mailversand | Betrieb des Verzeichnisses | Plattform/intern | Empfängerinnen und Empfänger (Adresse gekürzt, z. B. m***@schule.ch); kein Inhalt | personenbezogen (1) | `mail_log` | – | Systemverwaltung (Recht «system»); Mailserver des Betreibers | 90 Tage |
| Mailversand über eine eingerichtete Verbindung (Absender, Zugangsdaten) | Betrieb des Verzeichnisses | Plattform/intern | Betreiber (Absender- und Antwortadresse, Benutzername); Zugangsdaten verschlüsselt | geheim (1) | `mail_connections` | – | Systemverwaltung (Recht «system»); Mailserver bzw. Mail-Dienst der Verbindung | bis die Verbindung entfernt wird |

## 3. Bekanntgaben und Unterauftragnehmer

| Empfänger | Zweck | Daten | Ort | Grundlage / Vertrag |
| --- | --- | --- | --- | --- |
| Hosting (Infomaniak bzw. eigener Server) | Betrieb | alle | Schweiz | Auftragsbearbeitung |
| Mail-Versand | Bestätigung, Hinweise | E-Mail-Adresse, Name | Schweiz (Infomaniak); nur wenn als Verbindung eingerichtet: Microsoft 365 bzw. Google Workspace gemäss Vertrag des Betreibers | Auftragsbearbeitung |
| Microsoft Entra ID | Anmeldung (nur nach Verknüpfung) | Kennung, Mandant | gemäss Vertrag der Schule | Einwilligung bei der Verknüpfung |
| EduKSX-Ident (sobald angeschlossen) | Anmeldung, Ereignisse, täglicher Abgleich verknüpfter Konten | Kennung; mit `GLOSSARY_IDENT_ROLLEN` zusätzlich Rollen sowie Vorname, Name und E-Mail-Adresse zum Anlegen des Kontos und zur Kontrolle vor dem Verknüpfen | Schweiz | Plattform S1, S4 |

## 4. Technische und organisatorische Massnahmen

- Geltungsbereiche getrennt (DB B1), Datenklassen je Spalte (DB B2, docs/DATENKLASSEN.md), Löschregister (DB B3)
- Zweiter Faktor für privilegierte Rechte; Servicekonten mit Scopes und befristeten Tokens
- Historie ohne personenbezogene Werte (DB A7); Sicherheitsprotokoll 1 Jahr
- Sicherung vor jedem Update und ausser Haus (docs/LOESCHKONZEPT.md); Kopien für dev und test nur anonymisiert (DB B12)

## 5. Rechte der Betroffenen

| Recht | Umsetzung im Glossary |
| --- | --- |
| Auskunft, Datenherausgabe | «Mein Konto» → «Meine Daten» (JSON) und Export in der Verwaltung (DB B8) |
| Berichtigung | «Mein Konto»; Verwaltung |
| Löschung | «Mein Konto» → Konto löschen; `ident.user.deleted` (S4); Löschkonzept |
| Einschränkung | `users.is_processing_restricted` (DB B13) |
