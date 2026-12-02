# Bedrohungsmodell EduKSX-Glossary (#351, ASVS 1.1.2)

Stand 02.12.2026. Je Funktion die wichtigsten Bedrohungen nach STRIDE (**S**poofing – Identität vortäuschen,
**T**ampering – manipulieren, **R**epudiation – abstreiten, **I**nformation Disclosure – Daten abfliessen lassen,
**D**enial of Service – lahmlegen, **E**levation of Privilege – Rechte erschleichen), die Massnahme und wo sie belegt ist.
Ergänzt [SECURITY-AND-PRIVACY-REQUIREMENTS.md](SECURITY-AND-PRIVACY-REQUIREMENTS.md) (SEC-01 bis SEC-15),
[SECURITY-REVIEW.md](SECURITY-REVIEW.md) (Pentest-Matrix PT-01 bis PT-14) und [ASVS-L2.md](ASVS-L2.md).

Bei neuen Funktionen: Zeile ergänzen, bevor der Pull Request gemergt wird.

## Vertrauensgrenzen

```
Browser / Erweiterung / Einbindung / KI-Assistent (MCP) / Integrationen (Token)
        │  Internet (TLS, Caddy, ggf. Cloudflare)
        ▼
Glossary-Container (Laravel) ── Datenbank (SQLite mit Litestream bzw. PostgreSQL)
        │                    ── Mail (Infomaniak), Sicherungen (Swiss Backup), Löschregister
        ▼
Gegenstellen des Entwicklungs-Syncs (dev ↔ test ↔ prod, Token mit Sync-Scopes)
```

## Funktionen

| Funktion                                           | Bedrohung (STRIDE)                                                                | Massnahme                                                                                                                    | Nachweis                                          |
| -------------------------------------------------- | --------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------- |
| Öffentliche Website, Suche, API v1, Exporte, Index | I: Entwürfe oder interne Felder werden öffentlich                                 | öffentliche Ausgaben nur aus dem veröffentlichten Abbild und freigegebenen Feldern                                           | PT-13, `PublicBoundaryTest`, `PublicExportTest`   |
|                                                    | D: Abruf in Massen                                                                | Rate-Limits je IP, Caches, ETag                                                                                              | `PublicCacheTest`, `ApiTest`                      |
|                                                    | T: gespeichertes XSS über Inhalte                                                 | Ausgabe maskiert, CSP mit Nonce und Trusted Types (Report-Only bis #397)                                                     | PT-05, `CspTest`                                  |
| Anmeldung, Konten, zweiter Faktor                  | S: Passwort erraten, Sitzung übernehmen                                           | Ratenbegrenzung, Passwortregeln, 2FA Pflicht ab Moderation, neue Sitzung nach Anmeldung, Sitzungen enden bei Passwortwechsel | PT-07, PT-08, `AuthTest`                          |
|                                                    | S: unbemerkte Übernahme des Kontos                                                | Mail bei Änderung von E-Mail, Passwort, zweitem Faktor und Wiederherstellungscodes                                           | `SicherheitshinweisMailTest`, `EmailAendernTest`  |
|                                                    | E: Rolle selbst vergeben                                                          | Rollen nur durch berechtigte Konten, Prüfung serverseitig, Audit                                                             | PT-03, `AccessTest`                               |
|                                                    | R: Änderungen an Rechten abstreiten                                               | Audit-Protokoll unveränderlich                                                                                               | PT-12                                             |
| Anmeldung mit Microsoft                            | S: fremdes Konto über gleiche E-Mail verknüpfen                                   | Zuordnung über Tenant und Objekt-ID, nicht nur E-Mail                                                                        | `SsoTest`                                         |
| Redaktion, Moderation, Veröffentlichung            | E: ohne Recht veröffentlichen; T: Inhalte unbemerkt ändern                        | Rechte je Aktion, Vier-Augen-Regel einstellbar, Revisionen unveränderlich mit Autor und Weg                                  | `AccessTest`, PT-12, `RevisionenVergleichenTest`  |
| Vorschläge, Melden aus Erweiterung und Einbindung  | D/T: Spam, anonyme Massenmeldungen                                                | nur Kandidaten (keine Inhalte), Limits je IP-Bereich und gesamt, Sperrliste, Killswitch                                      | `KandidatenTest`                                  |
|                                                    | I: IP-Adressen der Meldenden                                                      | IP nur gekürzt und gehasht im Zwischenspeicher                                                                               | `KandidatenTest`                                  |
| Organisationen, Darstellungen                      | I/E: Zugriff auf fremde Organisation                                              | Mandantentrennung in allen Abfragen                                                                                          | PT-02, `OrganizationTest`                         |
| Servicekonten und Tokens (Integrationen)           | S: gestohlenes oder abgelaufenes Token                                            | Tokens gehasht, befristet, widerrufbar, Scopes nur im Rahmen der Rechte                                                      | PT-03, PT-04, `ServiceAccountTest`                |
| Excel-Import                                       | D: XLSX-Bombe; T: XXE, Formeln                                                    | Grössen- und Zellenlimits, keine externen Entitäten, Formeln entschärft, Vorschau ohne Speichern                             | PT-10, `SpreadsheetLimitsTest`, `ExcelImportTest` |
| Einsammeln (Text, Datei)                           | D: grosse Dateien; I: Inhalte werden gespeichert                                  | Grenze 5 MB, Text gekürzt, Datei nur gelesen, nur Kandidatenwort gespeichert                                                 | `EinsammelnTest`                                  |
| Entwicklungs-Sync (dev ↔ test ↔ prod)              | E: Ziel überschreiben ohne Recht; I: Personendaten wandern                        | eigene Sync-Scopes (read, write, publish), Sync-Rolle je Umgebung, nur Inhalte, Konten bleiben; «Holen» anonymisiert         | `EntwicklungsSyncTest`                            |
| MCP-Server                                         | D: Missbrauch durch Agenten                                                       | nur lesend, nur veröffentlichte Inhalte, 60/min je IP, abschaltbar                                                           | `McpServerTest`                                   |
| Browsererweiterung                                 | I: Inhalte besuchter Seiten verlassen den Browser                                 | Abgleich lokal mit dem Index; nur auf Klick («An EduKSX-Glossary senden») wird das markierte Wort gesendet, mit Hinweis      | `extension/test`, Store-Angaben                   |
| Statistik                                          | I: Nachverfolgung von Personen                                                    | nur Tageszähler, keine IP, keine Cookies                                                                                     | `StatistikTest`                                   |
| Betrieb: Sicherungen, Dumps, Wiederherstellung     | I: Dumps mit Personendaten; T: gelöschte Konten kommen mit einer Sicherung zurück | Dump nur mit Recht `system` und Protokoll, Passwort-Verschlüsselung; Löschregister wird vor dem Start angewendet             | `DumpTest`, PT-11, `WiederherstellungTest`        |
| Betrieb: Abhängigkeiten, Geheimnisse               | T: verwundbare Pakete; I: eingecheckte Schlüssel                                  | Dependabot, `composer audit`/`npm audit` ab «hoch», Gitleaks in der CI                                                       | CI (#538)                                         |
| Betrieb: Kopfzeilen, Caches                        | I: Seiten im Browser-Cache geteilter Geräte                                       | `no-store` für angemeldete Seiten, HSTS, Permissions-Policy auch für statische Dateien                                       | PT-14, `SicherheitskopfzeilenTest`                |

## Offene Risiken

| Risiko                                    | Bewertung | Behandlung                                                                    |
| ----------------------------------------- | --------- | ----------------------------------------------------------------------------- |
| CSP nur Report-Only                       | mittel    | erzwingen nach Auswertung der Berichte (#397)                                 |
| Manueller Pentest noch nicht durchgeführt | mittel    | [PENTEST-SELBST.md](PENTEST-SELBST.md), Ergebnis in SECURITY-REVIEW §4 (#351) |
