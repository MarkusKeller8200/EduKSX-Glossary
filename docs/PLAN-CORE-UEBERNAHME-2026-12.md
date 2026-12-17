# Plan: eigene Kopien durch Core ersetzen (#681)

**Stand:** 17.12.2026. Liste der Bausteine, die das Glossary selbst enthält und die es in `eduksx/core` gibt, mit
Unterschieden, Risiko und Reihenfolge. Noch nichts umgestellt. Alle Folge-Issues stehen auf `triage`.

**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

## 1. Ausgangslage

| Punkt                | Befund                                                                                                                                                                                                                                              | Status      |
| -------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| Eingebundene Version | `eduksx/core` `^0.8.0`, gesperrt auf 0.8.0                                                                                                                                                                                                          | 🟢 Erledigt |
| Schon aus Core       | `StrictSchema`, `OptimisticLocking`, `Problem`, `ETag`, `CursorPagination`, `RequestId`, Logformat, `Manifest`, `/health`, Sicherheitskopfzeilen, Rate-Limit, `MailConnections`, `PlatformEventReceived`, `Spec\Schemas`, `Settings`, Testbausteine | 🟢 Erledigt |
| Voraussetzung        | Stufen (`@api`, `@experimental`, `@internal`), `/metrics` und Schlüsselwechsel der Servicekonten kommen erst mit dem nächsten Core-Release nach 0.8.0                                                                                               | Offen       |

## 2. Bausteine

Stufe = Kennzeichnung in Core nach 0.8.0. Risiko: tief, mittel, hoch.

| Nr. | Baustein                       | Im Glossary                                                            | In Core (Stufe)                                                                                                | Wesentlicher Unterschied                                                                                           | Risiko          | Issue | Status |
| --- | ------------------------------ | ---------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | --------------- | ----- | ------ |
| 1   | TOTP                           | `app/Support/Totp.php`                                                 | `Auth\Totp` (`@api`)                                                                                           | Code gleich, nur Vorgabe des Ausstellernamens                                                                      | tief            | #692  | Offen  |
| 2   | Wiederherstellungscodes        | `app/Glossary/TwoFactor.php`                                           | `Auth\RecoveryCodes` (`@api`)                                                                                  | Format und Hash gleich; Ablauf bleibt im Glossary                                                                  | tief            | #692  | Offen  |
| 3   | Logformat                      | `app/Logging/ModuleProcessor.php`                                      | `Logging\UseEduksxFormat` (`@api`)                                                                             | Format kommt schon aus Core; eigener Zusatz vermutlich überflüssig                                                 | tief            | #693  | Offen  |
| 4   | Einstellungen                  | `app/Support/Settings.php` (Wrapper)                                   | `Settings\Settings` (`@api`)                                                                                   | Grossteils umgestellt (#523); mögliche doppelte Protokollierung, Tabelle leicht anders                             | tief            | #693  | Offen  |
| 5   | Mail-Protokoll, Testmail       | `app/Support/MailLog.php`, `app/Mail/TestMail.php`                     | `Mail\MailLog`, `Mail\TestMail` (`@experimental`)                                                              | Tabelle gleich; Baustein in Core hier abgeschaltet; Testmail im Glossary über Warteschlange                        | tief bis mittel | #694  | Offen  |
| 6   | Passwortregeln                 | `app/Access/PasswordPolicy.php`                                        | `Auth\PasswordRules` (`@api`)                                                                                  | Core mit Sperrliste; Schalter der externen Prüfung als Einstellung; `weakNotice()` nur im Glossary                 | tief bis mittel | #695  | Offen  |
| 7   | Datenklassen, Änderungsverlauf | `app/Data/DataClass*.php`, `DataChanges.php`, `RecordsDataChanges.php` | `Data\*` (`@api`)                                                                                              | Tabelle gleich; Glossary mit festen Modellen und Quellen; Rahmenliste und Zwecke fehlen in Core (EduKSX-Core #187) | mittel          | #696  | Offen  |
| 8   | Servicekonten                  | `app/Access/Service/*`, drei Tabellen                                  | `Service\ServiceAccounts` (`@experimental`)                                                                    | Präfix der Tokens, Fremdschlüssel, Zusatzspalten; alte Tokens müssen weiter gelten                                 | mittel          | #697  | Offen  |
| 9   | Metriken                       | `app/Metrics/*`, Route `/metrics`                                      | `Platform\Metrics` (`@experimental`)                                                                           | Namen der Messwerte, Token, Gruppen; Route darf nicht doppelt entstehen                                            | mittel          | #698  | Offen  |
| 10  | Anmeldung: Drosselung, Sitzung | `LoginController`, `RequireTwoFactor`                                  | `Auth\LoginThrottle`, `Auth\LocalLogin`, `Http\Middleware\SessionTimeout` (`@api`), `StepUp` (`@experimental`) | Core etwas strenger; Masken und Konten bleiben im Modul                                                            | hoch            | #699  | Offen  |
| 11  | Sicherheitsprotokoll           | `app/Access/Audit.php`, Tabelle `user_audit`, rund 66 Aufrufstellen    | `Security\SecurityLog` (`@api`)                                                                                | Anderer Aufbau, Anzeige nur im Glossary; braucht zuerst EduKSX-Core #188                                           | hoch            | #700  | Offen  |
| 12  | Rechte und Rollen              | `app/Access/Permission.php`, `RoleManager.php`                         | `Access\Abilities`, `AbilityMatrix` (`@experimental`)                                                          | Glossary mit Rollen in der Datenbank, Core in der Konfiguration                                                    | hoch            | #682  | Offen  |

## 3. Nicht ersetzen

| Punkt                                                       | Grund                                                                                                                | Status      |
| ----------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- | ----------- |
| `Anonymizer`, `PersonalData`                                | anderer Zweck als `Data\Masking` in Core (Abzüge und Auskunft statt Logtexte)                                        | 🟢 Erledigt |
| `RoleRequests`, Tabelle `role_requests`                     | gleicher Tabellenname wie in Core, anderer Aufbau und Zweck. Die Core-Migration dazu im Glossary nie veröffentlichen | 🟢 Erledigt |
| Organisation, `Idempotency`, `History`, `Trashable`, Export | keine Entsprechung in Core                                                                                           | 🟢 Erledigt |

## 4. Reihenfolge

Nach Risiko, Anmeldung zuletzt. Je Schritt: Tests vorher, Umstellung, Tests nachher, eigener PR; bei Anmeldung, Rechten,
Protokollen und Servicekonten prüft der `privacy-reviewer`.

| Schritt | Inhalt                                 | Voraussetzung                                                                                                                                                | Status |
| ------- | -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| 1       | #692 TOTP und Wiederherstellungscodes  | –                                                                                                                                                            | Offen  |
| 2       | #693 Logformat und Einstellungen       | –                                                                                                                                                            | Offen  |
| 3       | #694 Mail-Protokoll und Testmail       | –                                                                                                                                                            | Offen  |
| 4       | #695 Passwortregeln                    | Entscheid zum Schalter der externen Prüfung                                                                                                                  | Offen  |
| 5       | #696 Datenklassen und Änderungsverlauf | EduKSX-Core #187                                                                                                                                             | Offen  |
| 6       | #697 Servicekonten                     | nächstes Core-Release                                                                                                                                        | Offen  |
| 7       | #698 Metriken                          | nächstes Core-Release, Anzeigen im Betrieb                                                                                                                   | Offen  |
| 8       | #699 Anmeldung                         | Schritte 1 bis 7                                                                                                                                             | Offen  |
| 9       | #700 Sicherheitsprotokoll, #682 Rechte | EduKSX-Core #188; für #682 die Etappen 2a bis 2c (EduKSX-Core #148, #156, #157), Zuordnung in [PLAN-RECHTE-MATRIX-2026-12.md](PLAN-RECHTE-MATRIX-2026-12.md) | Offen  |
