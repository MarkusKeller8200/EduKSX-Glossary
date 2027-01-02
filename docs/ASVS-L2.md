# Nachweisliste OWASP ASVS Level 2

Stand 01.12.2026 · Grundlage OWASP ASVS 4.0.3, Level 2 · Teil von #351 (#531) · Gesamtübersicht in
[SECURITY-REVIEW.md](SECURITY-REVIEW.md).

Die Liste fasst die Anforderungen pro Abschnitt zusammen. Jeder Abschnitt hat einen Status und einen prüfbaren
Nachweis (Test, Datei oder Konfiguration). Was nicht erfüllt ist, hat ein Issue.

Status: **erfüllt** · **teilweise** (Nachweis vorhanden, Lücke mit Issue) · **offen** · **n. a.** (nicht anwendbar,
mit Grund) · **Betrieb** (liegt beim Server bzw. Proxy, Nachweis im Ops-Repo MarKusSX-Operation oder per ZAP).

Später auf ASVS 5.0 umstellen (neue Nummerierung). Die Abschnitte lassen sich weitgehend übertragen.

## V1 Architektur, Design und Bedrohungsmodell

| Abschnitt                         | Status  | Nachweis                                                                                                                                                                               |
| --------------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1.1 Sicherer Entwicklungsprozess  | erfüllt | Issues mit Testliste, PR mit CI (Tests SQLite und PostgreSQL, Linter, OpenAPI-Prüfung), `docs/GITHUB-ABLAUF.md`; Konzepte vor der Umsetzung (`docs/KONZEPT*.md`, `docs/ENTSCHEIDE.md`) |
| 1.1.2 Bedrohungsmodell            | erfüllt | [BEDROHUNGSMODELL.md](BEDROHUNGSMODELL.md): STRIDE je Funktion mit Massnahme und Nachweis (#351); dazu `docs/SECURITY-AND-PRIVACY-REQUIREMENTS.md` (SEC-01 bis SEC-15)                 |
| 1.2 Authentifizierungsarchitektur | erfüllt | Ein Weg über Laravel-Guard `web`, Servicekonten getrennt (`service.token`), Sync-Endpunkte getrennt von API v1; `docs/KONZEPT-BENUTZER.md`                                             |
| 1.4 Zugriffskontrolle             | erfüllt | Rechte zentral über Gates und Rollen (`AccessTest`), Organisationen über `OrganizationService`                                                                                         |
| 1.5 Eingabe und Ausgabe           | erfüllt | Validierung im Controller, Ausgaben über Positivliste (`PublicBoundaryTest::test_felder_entsprechen_der_positivliste`)                                                                 |
| 1.6 Kryptografie                  | erfüllt | Nur Laravel-Bausteine (AES-256-CBC mit `APP_KEY`, bcrypt), keine eigene Kryptografie                                                                                                   |
| 1.8 Datenschutz                   | erfüllt | Datenklassen und Zwecke (`docs/DATENKLASSEN.md`, `app/Data/Purposes.php`, `DatenklassenTest`), Löschkonzept (`docs/LOESCHKONZEPT.md`)                                                  |
| 1.14 Konfiguration                | erfüllt | Trennung dev/test/prod, Konfigurationsprüfung (`app/Support/ConfigCheck.php`, `ConfigCheckTest`), `docs/UMGEBUNGSVARIABLEN.md`                                                         |

## V2 Authentifizierung

| Abschnitt                             | Status  | Nachweis                                                                                                                                                                                                                                                                            |
| ------------------------------------- | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 2.1 Passwörter                        | erfüllt | Mindestens 15 Zeichen ohne, 12 mit zweitem Faktor, bis 128, keine Zeichenklassen (NIST SP 800-63B-4, #585); Sperrliste und Prüfung gegen bekannte Lecks per Schalter (`eduksx/core` `PasswordRules`, #695); `PasswortRegelTest`, `AuthTest::test_zu_kurzes_passwort_wird_abgelehnt` |
| 2.2 Schutz vor Angriffen              | erfüllt | Begrenzer: Anmeldung 10/min, Code 10/min, Registrierung und Passwort vergessen 5/min (`routes/web.php`); `PentestMatrixTest::test_pt07_…`                                                                                                                                           |
| 2.2.3 Benachrichtigung bei Änderungen | erfüllt | Mail bei Änderung von E-Mail (`EmailAendernTest`), Passwort und zweitem Faktor (`SicherheitshinweisMailTest`, #351), neuen Wiederherstellungscodes und entferntem zweitem Faktor                                                                                                    |
| 2.4 Speicherung von Passwörtern       | erfüllt | bcrypt über Laravel (`hashed`-Cast im Modell `User`)                                                                                                                                                                                                                                |
| 2.5 Wiederherstellung                 | erfüllt | Passwort-Link mit Ablauf (`PasswordLinkTest`), Wiederherstellungscodes nur einmal (`AuthTest::test_wiederherstellungscode_gilt_einmal`), 2FA-Zurücksetzen per signiertem Link (`ZweiterFaktorZuruecksetzenTest`)                                                                    |
| 2.7/2.8 Zweiter Faktor (TOTP)         | erfüllt | Pflicht ab Moderator und für Organisations-Admins (`SecurityTest::test_privilegierte_rechte_nur_mit_zweitem_faktor`), Geheimnis verschlüsselt (`User::casts`)                                                                                                                       |
| 2.10 Servicekonten                    | erfüllt | Token nur als SHA-256-Hash, mit Ablauf, Widerruf und Scopes (`ServiceAccountTest`), kein Browser-Login                                                                                                                                                                              |
| SSO (Microsoft)                       | erfüllt | Keine automatische Verknüpfung über E-Mail, Aussteller und Subject getrennt (`SsoTest`)                                                                                                                                                                                             |

## V3 Sitzungen

| Abschnitt                                 | Status  | Nachweis                                                                                                                                                                                                                                             |
| ----------------------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 3.2 Bindung                               | erfüllt | Neue Sitzungs-ID bei Anmeldung, 2FA und SSO (`LoginController`, `TwoFactorController`, `SsoController`); `PentestMatrixTest::test_pt08_…`                                                                                                            |
| 3.3 Beenden                               | erfüllt | Abmelden macht die Sitzung ungültig (`test_pt08`), andere Sitzungen beenden im Konto (`AccountController`), gesperrte Konten verlieren den Zugang (`SecurityTest`), im Notfall alle Sitzungen (`glossary:sitzungen-beenden`, `SitzungenBeendenTest`) |
| 3.3.2 Ablauf                              | erfüllt | `SESSION_LIFETIME` 120 Minuten ohne Anfrage; `SessionTimeout` aus eduksx/core: Administration 30 Minuten, absolut 12 Stunden, kein «Angemeldet bleiben» (#699)                                                                                       |
| 3.4 Cookies                               | erfüllt | `Secure` (im Betrieb, `__Host-`-Präfix), `HttpOnly`, `SameSite=Lax` (`config/session.php`, `ConfigCheck`)                                                                                                                                            |
| 3.5 Token-basierte Sitzungen              | erfüllt | Servicekonto-Token wie V2.10                                                                                                                                                                                                                         |
| 3.7 Erneute Anmeldung für heikle Aktionen | erfüllt | Kontolöschung und Verknüpfen nur mit Bestätigung (`KontoLoeschenOhnePasswortTest`, `SsoTest::test_verknuepfen_nur_nach_passwortbestaetigung`), neue Wiederherstellungscodes nur mit Code                                                             |

## V4 Zugriffskontrolle

| Abschnitt                | Status  | Nachweis                                                                                                                                                    |
| ------------------------ | ------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 4.1 Allgemein            | erfüllt | Serverseitig über Gates und Middleware `can:` (`routes/web.php`), Verweigerung als Standard                                                                 |
| 4.2 Objektbezogen (IDOR) | erfüllt | `PentestMatrixTest::test_pt01_…`, `OrganizationTest::test_fremde_organisation_nicht_verwaltbar`, `ApiStufe2Test::test_nur_eigene_vorschlaege_zurueckziehen` |
| 4.2.2 CSRF               | erfüllt | `PentestMatrixTest::test_pt06_…`                                                                                                                            |
| 4.3 Administration       | erfüllt | Administration nur mit zweitem Faktor, letzte Verwaltung und letzter Developer geschützt (`AccessTest`)                                                     |

## V5 Validierung, Bereinigung und Kodierung

| Abschnitt                 | Status  | Nachweis                                                                                                                 |
| ------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------ |
| 5.1 Eingabevalidierung    | erfüllt | Laravel-Validierung mit Längen- und Typgrenzen in allen Controllern, Uploads mit `max`                                   |
| 5.2 Bereinigung           | erfüllt | Markdown ohne HTML und ohne unsichere Links (`Str::markdown` mit `html_input: strip`)                                    |
| 5.3 Ausgabekodierung      | erfüllt | React maskiert, Inertia-Daten als JSON; `PentestMatrixTest::test_pt05_…`; CSV-Export schützt Formeln (`ExcelImportTest`) |
| 5.3.4 SQL-Injection       | erfüllt | Eloquent und Query Builder mit Parametern; die `whereRaw`-Stellen enthalten keine Eingaben                               |
| 5.5 Deserialisierung, XML | erfüllt | XLSX ohne Netz (`LIBXML_NONET`), ohne Entitäten (`test_pt10_…`), mit Grenzen (`SpreadsheetLimitsTest`)                   |

## V6 Kryptografie im Ruhezustand

| Abschnitt                   | Status  | Nachweis                                                                                                                                                                   |
| --------------------------- | ------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 6.1 Datenklassen            | erfüllt | `docs/DATENKLASSEN.md`; keine besonders schützenswerten Daten im Glossary                                                                                                  |
| 6.2 Algorithmen             | erfüllt | AES-256-CBC (Laravel), SHA-256 für Token, bcrypt für Passwörter                                                                                                            |
| 6.2.1 Verschlüsselte Felder | erfüllt | 2FA-Geheimnis und Wiederherstellungscodes, Token der Gegenstellen (`SyncPeer`)                                                                                             |
| 6.3 Zufall                  | erfüllt | `random_bytes` bzw. `Str::random` (Laravel)                                                                                                                                |
| 6.4 Schlüsselverwaltung     | Betrieb | `APP_KEY` pro Umgebung, Sicherung des Schlüssels getrennt (`WiederherstellungTest::test_anderer_app_key_nur_mit_schluessel_der_quelle`); Ablage auf dem Server im Ops-Repo |

## V7 Fehler und Protokollierung

| Abschnitt            | Status  | Nachweis                                                                                                                                            |
| -------------------- | ------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| 7.1 Inhalt           | erfüllt | Protokollformat und Maskierung aus `eduksx/core` (`Logging`), keine Passwörter oder Token im Protokoll                                              |
| 7.2 Ereignisse       | erfüllt | Kontoaktionen im Audit (`UserAudit`), Servicekonten (`ServiceAccountAudit`), Datenänderungen (`data_changes`), Mail-Protokoll (`MailProtokollTest`) |
| 7.3 Schutz           | erfüllt | Audit-Einträge und Revisionen unveränderlich (`PentestMatrixTest::test_pt12_…`); Löschung nur über das Löschkonzept                                 |
| 7.4 Fehlerbehandlung | erfüllt | `APP_DEBUG` im Betrieb aus (`ConfigCheck`), eigene Fehlerseiten, API mit Problem Details; CSP-Bericht auf test wieder 204 (#541)                    |

## V8 Datenschutz

| Abschnitt                                       | Status  | Nachweis                                                                                                                                                                                                                                             |
| ----------------------------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 8.1 Allgemein                                   | erfüllt | Öffentliche Ausgaben nur veröffentlichte Daten ohne Personenbezug (`PublicBoundaryTest`), Positivliste der Felder                                                                                                                                    |
| 8.2.1 Kein Zwischenspeichern geschützter Seiten | erfüllt | Angemeldete Seiten `no-store, private` (Middleware `NoStoreWhenAuthenticated`, #537), Verlauf des Browsers verschlüsselt und nach dem Ende der Sitzung mit der nächsten Seite verworfen (#973; offene Tabs: #974), Export `no-store` (`test_pt14_…`) |
| 8.3 Personendaten                               | erfüllt | «Meine Daten» (`MeineDatenTest`), Kontolöschung mit Anonymisierung (`AnonymisierungTest`), Löschfristen (`glossary:loeschfristen`), Statistik ohne Personenbezug (`StatistikTest`)                                                                   |

## V9 Kommunikation

| Abschnitt            | Status  | Nachweis                                                                                                                                                                              |
| -------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 9.1 TLS gegen aussen | erfüllt | TLS über Cloudflare und Caddy; `APP_URL` mit `https://` Pflicht (`ConfigCheck`); HSTS auf allen Antworten über HTTPS (`SecurityHeaders`, Apache im Image für statische Dateien, #542) |
| 9.2 TLS intern       | Betrieb | Datenbank und Dienste im Docker-Netz des Stacks, SSH nur über VPN (Ops-Repo)                                                                                                          |

## V10 Schadcode

| Abschnitt                        | Status  | Nachweis                                                                                                                                       |
| -------------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| 10.3 Integrität der Auslieferung | erfüllt | Image signiert (cosign) mit Herkunftsnachweis (`.github/workflows/image.yml`), Einbindung mit SRI (`EmbedTest::test_entwickler_seite_mit_sri`) |
| 10.3.2 Abhängigkeiten            | erfüllt | Dependabot wöchentlich, Lizenzbericht; CI scheitert bei Lücken ab «hoch» (`composer audit`, `npm audit`, #538)                                 |

## V11 Geschäftslogik

| Abschnitt                  | Status  | Nachweis                                                                                                                                                                                                                                                            |
| -------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 11.1 Ablauf und Begrenzung | erfüllt | Veröffentlichen nur mit Recht, Entwürfe nie öffentlich (PT-13), Begrenzer pro Aktion (`routes/web.php`), Melden mit Limits und Killswitch (`KandidatenTest`), Idempotenz und `If-Match` (`ApiStufe2Test`), optimistisches Sperren (`HistorieSperrenPapierkorbTest`) |

## V12 Dateien und Ressourcen

| Abschnitt                             | Status  | Nachweis                                                                                                                              |
| ------------------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| 12.1 Upload                           | erfüllt | Grösse (5 MB Import, 2 MB Listen), Zeilen (5000), entpackte Grösse und Einträge (`SpreadsheetReader`, `SpreadsheetLimitsTest`)        |
| 12.3–12.5 Ausführung, Pfade, Download | erfüllt | Uploads werden nur gelesen, nie abgelegt oder ausgeführt; Dateinamen werden nicht als Pfad verwendet                                  |
| 12.6 SSRF                             | erfüllt | Ausgehende Anfragen nur an erfasste Gegenstellen (Sync) und feste Dienste (Mail, Microsoft); keine Adresse aus Eingaben von Nutzenden |

## V13 API und Webdienste

| Abschnitt      | Status  | Nachweis                                                                                                                                   |
| -------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| 13.1 Allgemein | erfüllt | API v1 nach Standard (`docs/KONZEPT-API.md`), OpenAPI mit Linter und Prüfung auf brechende Änderungen in der CI                            |
| 13.2 REST      | erfüllt | Methoden passend, Schreiben nur mit Token und Scope, `Content-Type` JSON, Idempotenz (`ApiStufe2Test`), Begrenzer `throttle:api` (120/min) |
| 13.2.6 CORS    | erfüllt | Melden nur aus Erweiterungen und erfassten Webseiten (`AllowCandidateOrigins`, `KandidatenTest`)                                           |
| MCP            | erfüllt | Nur lesend, ohne Anmeldung, 60/min je IP, abschaltbar (`McpServerTest`)                                                                    |

## V14 Konfiguration

| Abschnitt                       | Status    | Nachweis                                                                                                                                                                     |
| ------------------------------- | --------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 14.1 Build und Auslieferung     | erfüllt   | Reproduzierbarer Build über GitHub Actions, Image signiert, Ausrollen über Komodo (test stündlich, prod im Wartungsfenster)                                                  |
| 14.2 Abhängigkeiten             | erfüllt   | Lockfiles, Dependabot; CI mit Lücken-Scan und Gitleaks (`.gitleaks.toml`, #538)                                                                                              |
| 14.3 Keine Hinweise auf Interna | erfüllt   | `APP_DEBUG` aus, Serverversion entfernt (#396)                                                                                                                               |
| 14.4 Sicherheits-Header         | teilweise | `SecurityHeaders` aus `eduksx/core` (X-Frame-Options, Referrer-Policy, Permissions-Policy, nosniff), im Image auch für statische Dateien (#542); CSP noch Report-Only (#397) |
| 14.5 HTTP-Anfragen              | erfüllt   | Nur benötigte Methoden je Route, Host-Prüfung über `APP_URL`/`GLOSSARY_HOST` (`RedirectFormerHostTest`)                                                                      |

## Offene Punkte

| Punkt         | Issue |
| ------------- | ----- |
| CSP erzwingen | #397  |
