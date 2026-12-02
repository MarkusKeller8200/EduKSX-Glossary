# Sicherheitsnachweis EduKSX-Glossary

Stand 02.12.2026 · Teil von #351 (Sicherheitsnachweis vor 1.0) · Pentest-Matrix aus dem Security-Review vom
15.11.2026, Abschnitt 5 (#450).

Der Nachweis besteht aus vier Teilen:

| Teil                                                    | Wo                                                     | Issue |
| ------------------------------------------------------- | ------------------------------------------------------ | ----- |
| Pentest-Matrix PT-01 bis PT-14 als automatisierte Tests | dieses Dokument, `tests/Feature/Pentest/`              | #530  |
| Nachweisliste OWASP ASVS Level 2                        | [ASVS-L2.md](ASVS-L2.md)                               | #531  |
| Automatischer Scan (DAST) mit OWASP ZAP gegen test      | Workflow `zap`, `.zap/regeln.tsv`                      | #532  |
| Pentest selbst durchführen                              | [PENTEST-SELBST.md](PENTEST-SELBST.md), Ergebnis unten | #533  |
| Bedrohungsmodell je Funktion                            | [BEDROHUNGSMODELL.md](BEDROHUNGSMODELL.md)             | #351  |

Ein externer Pentest durch eine Firma ist nicht vorgesehen. Den manuellen Teil führt der Projektverantwortliche mit
kostenlosen Werkzeugen selbst durch (Entscheid im Chat 01.12.2026).

## 1. Pentest-Matrix PT-01 bis PT-14

Jeder Punkt ist durch automatisierte Tests belegt. Sie laufen bei jedem Pull Request in der CI (SQLite und
PostgreSQL). `PentestMatrixTest` = `tests/Feature/Pentest/PentestMatrixTest.php` (neu für diesen Nachweis).

| Nr.   | Thema                                             | Tests                                                                                                                                                                                                                                                                                                                                                                |
| ----- | ------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PT-01 | IDOR – fremde Objekte über ID                     | `PentestMatrixTest::test_pt01_fremde_vorschlaege_nicht_erreichbar`; `ApiStufe2Test::test_nur_eigene_vorschlaege_zurueckziehen`; `MeineDatenTest::test_export_enthaelt_alles_und_nichts_von_anderen`; `SsoTest::test_identitaet_eines_anderen_kontos_wird_abgewiesen`; `ServiceAccountTest::test_scope_nur_im_rahmen_der_eigenen_rechte_und_fremde_konten_geschuetzt` |
| PT-02 | Mandantentrennung (Organisationen, Darstellungen) | `OrganizationTest::test_fremde_organisation_nicht_verwaltbar`, `test_api_mit_token_der_organisation`, `test_microsoft_tenant_als_mandant`, `test_bestehendes_mitglied_wird_nicht_automatisch_umgehaengt`                                                                                                                                                             |
| PT-03 | Scopes von Servicekonten und Rechte               | `ServiceAccountTest::test_scope_nur_im_rahmen_der_eigenen_rechte_und_fremde_konten_geschuetzt`, `test_kein_browser_login`; `AccessTest::test_keine_eigenen_rechte_erhoehen`, `test_admin_kann_niemandem_developer_geben`, `test_moderator_darf_bearbeiten_aber_nicht_veroeffentlichen`; `EntwicklungsSyncTest` (Scopes `glossary:sync.*`)                            |
| PT-04 | abgelaufene und widerrufene Token                 | `ServiceAccountTest::test_abgelaufenes_widerrufenes_oder_gesperrtes_token_abgewiesen`; `OrganizationTest::test_anderer_organisations_admin_widerruft_token`; `AuthTest::test_wiederherstellungscode_gilt_einmal`; signierte Links: `RegistrationTest`, `EmailAendernTest`                                                                                            |
| PT-05 | XSS (gespeichert, reflektiert)                    | `PentestMatrixTest::test_pt05_html_in_eingaben_wird_maskiert`; `CspTest::test_report_only_mit_nonce_und_trusted_types`; CSV-Formeln: `ExcelImportTest::test_csv_export_schuetzt_formeln`                                                                                                                                                                             |
| PT-06 | CSRF                                              | `PentestMatrixTest::test_pt06_ohne_csrf_token_abgewiesen` (Middleware wie im Betrieb aktiv); bewusste Ausnahme `CspTest::test_bericht_ohne_abfrage_und_ohne_csrf`                                                                                                                                                                                                    |
| PT-07 | Brute Force                                       | `PentestMatrixTest::test_pt07_anmeldung_und_code_gebremst`; `AuthTest::test_falsches_passwort`, `test_code_abfrage_nur_nach_passwort`                                                                                                                                                                                                                                |
| PT-08 | Sitzungsübernahme                                 | `PentestMatrixTest::test_pt08_sitzung_wird_erneuert_und_beendet`; `SecurityTest::test_gesperrtes_konto_verliert_den_zugang`, `test_rollenaenderung_wirkt_sofort`; `SsoTest::test_verknuepfen_nur_nach_passwortbestaetigung`; `KontoLoeschenOhnePasswortTest`                                                                                                         |
| PT-09 | parallele Idempotenz                              | `ApiStufe2Test::test_idempotenz_bei_post`, `test_idempotenz_reserviert_vor_der_aktion`, `test_zurueckziehen_verlangt_if_match`; `HistorieSperrenPapierkorbTest::test_optimistisches_sperren`, `test_formular_mit_veraltetem_stand_wird_abgewiesen`                                                                                                                   |
| PT-10 | XLSX-Bombe, manipulierte Importdateien            | `Unit\SpreadsheetLimitsTest`; `PentestMatrixTest::test_pt10_xlsx_mit_externer_entitaet` (XXE); `ExcelImportTest::test_vorschau_speichert_nichts`, `test_nur_mit_anmeldung`                                                                                                                                                                                           |
| PT-11 | Wiederherstellung nach Löschung                   | `RestoreTest`; `WiederherstellungTest`; `HistorieSperrenPapierkorbTest::test_papierkorb_listen_wiederherstellen_und_frist`; `AnonymisierungTest`                                                                                                                                                                                                                     |
| PT-12 | Audit-Manipulation                                | `PentestMatrixTest::test_pt12_protokolle_unveraenderlich`; `HistorieSperrenPapierkorbTest::test_historie_mit_akteur_und_ohne_personenwerte`; `SecurityTest::test_mfa_reset_wird_protokolliert`                                                                                                                                                                       |
| PT-13 | Veröffentlichung von Entwürfen                    | `PublicBoundaryTest` (beide Tests); `PublicGlossaryTest::test_entwurf_hat_keine_detailseite`, `test_zurueckgezogen_ist_nicht_mehr_oeffentlich`; `McpServerTest::test_suchen_nur_veroeffentlichte_und_mit_filter`; `PublicExportTest::test_benutzer_exportiert_nur_veroeffentlichte_daten`                                                                            |
| PT-14 | Export und Caches                                 | `PentestMatrixTest::test_pt14_keine_angemeldeten_inhalte_in_gemeinsamen_caches`; `PublicCacheTest::test_weniger_abfragen_und_sofort_aktuell`; `PublicExportTest`; `ExportPagesTest`                                                                                                                                                                                  |

## 2. Befunde

| Nr.  | Schwere | Befund                                                                                                                                                                     | Stand         |
| ---- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------- |
| B-01 | niedrig | Angemeldete Seiten senden `Cache-Control: no-cache, private` statt `no-store` (ASVS 8.2.1). Kein gemeinsamer Cache betroffen, aber der Browser darf sie zwischenspeichern. | behoben, #537 |
| B-02 | niedrig | Kein Abhängigkeiten- und Secret-Scan in der CI (`composer audit`, `npm audit`, Gitleaks). Dependabot ist aktiv.                                                            | behoben, #538 |
| B-03 | Hinweis | Die CSP läuft noch im Report-Only-Modus (`GLOSSARY_CSP_ENFORCE`).                                                                                                          | bekannt, #397 |
| B-04 | niedrig | Statische Dateien (`/build/assets`) ohne `Strict-Transport-Security` und `Permissions-Policy`; die HTML-Seiten haben beide (erster ZAP-Scan).                              | behoben, #542 |
| B-05 | mittel  | `POST /csp-bericht` antwortet auf test mit 500, wenn ein Browser einen echten Bericht schickt; lokal 204 (erster ZAP-Scan). CSP-Verstösse gehen verloren.                  | behoben, #541 |

Bei der automatisierten Prüfung fanden sich keine Lücken in den Punkten PT-01 bis PT-14.

## 3. Automatischer Scan (ZAP)

Workflow `zap` (Actions › zap › Run workflow): Baseline (passiv) wöchentlich und von Hand, Full Scan (aktiv) nur von
Hand. Bericht als Artefakt. Ausnahmen mit Begründung in `.zap/regeln.tsv`.

| Datum      | Art                                                          | Ergebnis                                                                                                                                                                                                                                                  |
| ---------- | ------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 01.12.2026 | Baseline gegen test, ohne Cloudflare-Ausnahme (103 Adressen) | 0 hoch; mittel: CSP (10055, bis #397 begründet ausgenommen), CORS `*` auf der öffentlichen API-Doku (10098, gewollt); niedrig: B-04, B-05, `XSRF-TOKEN` ohne HttpOnly (gewollt, das Frontend liest es), «private IP» in gebündeltem Fremdcode (Fehlalarm) |

## 4. Pentest selbst durchgeführt

Ablauf in [PENTEST-SELBST.md](PENTEST-SELBST.md). Ergebnis hier eintragen:

| Datum | Werkzeug | Punkt | Ergebnis | Befund / Issue |
| ----- | -------- | ----- | -------- | -------------- |
|       |          |       |          |                |

## 5. Freigabe

Vor 1.0: Matrix grün, ASVS-Liste ohne offene Punkte der Schwere hoch, ZAP-Baseline ohne hohe Befunde, Pentest selbst
durchgeführt und eingetragen. Freigabe durch den Projektverantwortlichen mit Datum in #351.
