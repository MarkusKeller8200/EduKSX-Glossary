# Plan: Glossary an EduKSX-Ident anbinden (#185, #186, #188, #202, #342)

**Stand:** 22.12.2026. Grundlage sind im Architektur-Repository
[KONZEPT-ANMELDUNG](https://github.com/MarkusKeller8200/EduKSX-Architektur/blob/main/docs/KONZEPT-ANMELDUNG.md) §2 und §4
(AN2, AN4, AN6), KONZEPT-PLATTFORM S1, S2 und S4, KONZEPT-ROLLEN (R18, R38) und im Core
[PLAN-OIDC-CLIENT-2026-12](https://github.com/MarkusKeller8200/EduKSX-Core/blob/main/docs/PLAN-OIDC-CLIENT-2026-12.md).
Der Plan ändert keine beschlossene Regel. Wo ein Issue älter ist als das Konzept, gilt das Konzept (Abschnitt 4).

**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

## 1. Was heute besteht

| Baustein                                                                      | Wo                  | Nutzbar                                                                                                                       |
| ----------------------------------------------------------------------------- | ------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Anmeldung über OIDC mit PKCE, Prüfung des ID-Tokens, Verknüpfung mit Passwort | Core 0.10.0         | ja                                                                                                                            |
| Abmelden beim Anbieter (RP-initiated)                                         | Core 0.10.0         | ja                                                                                                                            |
| Sperre und Löschung aus Ident (`AccountLifecycle`)                            | Core 0.10.0         | ja                                                                                                                            |
| Moduswechsel `local`, `mixed`, `federated` mit Probeanmeldung                 | Core 0.10.0         | erst mit zwei Notfallkonten (Core #352, offen)                                                                                |
| Zweiter Faktor von Ident über `amr`                                           | Core 0.11.0         | noch nicht veröffentlicht                                                                                                     |
| Rollen aus dem Token (`IdentClaims`, `ResolveIdentClaims`)                    | Core 0.10.0, 0.11.0 | nur mit eingeschaltetem Rollenmodell (#682) und Zuweisungen in Ident #36                                                      |
| Profilangaben (E-Mail, Name) beim Anlegen eines Kontos                        | Core 0.11.0-beta.2  | erst mit eingeschaltetem Rollenmodell (#682) und Zuweisungen in Ident                                                         |
| Annahme von Logout-Tokens (Back-Channel-Logout)                               | Core 0.11.0-beta.2  | ja                                                                                                                            |
| Prüfung von Zugriffstoken für Dienste (Client Credentials)                    | Core 0.11.0-beta.2  | noch nicht: Ident stellt Art und Rechte erst mit Ident #132 aus, und die Organisationen sind noch nicht zugeordnet (Etappe 2) |

## 2. Etappen

| Nr. | Inhalt                                                                                                            | Issue      | Voraussetzung                                      | Status  |
| --- | ----------------------------------------------------------------------------------------------------------------- | ---------- | -------------------------------------------------- | ------- |
| 1   | Anmelden, Verknüpfen, Lösen und Abmelden über Ident für bestehende Konten; Schalter, Systemseite, Sperre/Löschung | #185, #202 | Core 0.10.0                                        | Im Test |
| 2   | Neue Konten, Rollen und Organisation aus dem Token, zweiter Faktor von Ident                                      | #185, #186 | Core 0.11.0, C1, Rollenmodell eingeschaltet (#682) | Offen   |
| 3   | Back-Channel-Logout                                                                                               | #342       | C2, Etappe 1                                       | Im Test |
| 4   | Zugriffstoken von Ident für die API, zusätzlich zu den Servicekonten                                              | #188       | Etappe 2 (Organisationen zuordnen), Ident #132     | Offen   |
| 5   | Lokale Anmeldung für normale Konten sperren (`federated`, `mixed`)                                                | #202       | Core #352 (Notfallkonten), Probeanmeldung auf test | Offen   |

Einzelheiten zu Etappe 2: [PLAN-185-ETAPPE-2-2026-12.md](PLAN-185-ETAPPE-2-2026-12.md) (freigegeben).

## 3. Etappe 1 im Einzelnen

| Nr. | Punkt              | Umsetzung                                                                                                                                                                                                                                                                            | Status  |
| --- | ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------- |
| I1  | Schalter           | Ein, sobald `EDUKSX_IDENT_ISSUER` und `EDUKSX_IDENT_CLIENT_ID` gesetzt sind; Geheimnis in `EDUKSX_FEDERATION_IDENT_SECRET`. Sonst keine Route, kein Knopf, keine Verbindung nach aussen                                                                                              | Im Test |
| I2  | Anbieterart        | `generic` mit `ident_provider` = `ident`: kein Refresh-Token, keine Claims im Cache. Die Art `ident` folgt mit Etappe 2, weil erst dann Rollen gelesen werden. Erprobbar auch mit Keycloak                                                                                           | Im Test |
| I3  | Daten vom Anbieter | Scope nur `openid`. Gespeichert werden in `identity_links` Aussteller, Subjekt, Konto-ID und Zeitpunkt der Verknüpfung; keine E-Mail-Adresse, kein Name, kein Token, kein Zeitpunkt der letzten Anmeldung                                                                            | Im Test |
| I4  | Verknüpfen         | Nur mit bisherigem Passwort, bei privilegierten Rechten zusätzlich mit dem zweiten Faktor (AN6). Eine gleiche E-Mail-Adresse verknüpft nie. Von der Anmeldeseite und aus «Mein Konto»                                                                                                | Im Test |
| I5  | Neue Konten        | Keine. Wer noch kein Konto hat, sieht nach der Anmeldung bei Ident die Bestätigungsseite und legt kein Konto an                                                                                                                                                                      | Im Test |
| I6  | Zweiter Faktor     | Der eigene Faktor des Glossary gilt weiter: Ist er eingerichtet, folgt nach Ident die Code-Abfrage. `second_factor` bleibt aus                                                                                                                                                       | Im Test |
| I7  | Lösen              | In «Mein Konto» mit Passwort; nur mit eigenem Passwort (letzte Anmeldemethode bleibt)                                                                                                                                                                                                | Im Test |
| I8  | Abmelden           | Sitzung im Glossary endet zuerst, danach Weiterleitung zum Abmelden bei Ident (AN6). Wer lokal angemeldet ist, wird nicht zu Ident geleitet                                                                                                                                          | Im Test |
| I9  | Ident nicht da     | Laufende Sitzungen bleiben, weil das Glossary Ident nur beim An- und Abmelden aufruft. Neue Anmeldungen führen auf die Anmeldeseite mit Hinweis auf den Weg mit E-Mail und Passwort                                                                                                  | Im Test |
| I10 | Sperre, Löschung   | `ident.user.disabled` und `ident.user.deleted` über `AccountLifecycle` statt der eigenen Zuordnung in `user_identities`. Schützt eine Regel das letzte Verwaltungskonto, antwortet das Glossary mit 500: Ident wiederholt und meldet es dem Betrieb, statt dass es still unterbleibt | Im Test |
| I11 | Zugehörigkeit      | `ident.membership.removed` und `ident.organization.deleted` sind nicht abonniert, solange das Glossary die Organisationen selbst führt (Etappe 2)                                                                                                                                    | Im Test |
| I12 | Kontolöschung      | Jeder Weg der Kontolöschung entfernt die Verknüpfung; das Löschregister findet Konten nach einer Wiederherstellung auch über das Subjekt                                                                                                                                             | Im Test |
| I13 | Systemseite        | Zeigt je Anbindung (Anmeldung, Ereignisse) «eingeschaltet», «aus» oder was fehlt, ohne Werte von Geheimnissen                                                                                                                                                                        | Im Test |
| I14 | Protokoll          | Ereignisse des Core mit fester Feldliste (`login.succeeded`, `login.failed`, `identity.linked`, `identity.unlinked`, `identity.link_refused`, `logout.succeeded`, `logout.by_provider`, `logout.rejected`), 1 Jahr                                                                   | Im Test |

Aus der Datenschutzprüfung des Plans (P20, [Register](../DATENSCHUTZ-AUFLAGEN.md)) kamen dazu:

| Nr. | Punkt                       | Umsetzung                                                                                                                                                                                                                                                                                                                                                            | Status  |
| --- | --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| I15 | Verknüpfen aus «Mein Konto» | Gilt nur für das angemeldete Konto, 10 Minuten und einmal. Eine angemeldete Sitzung wechselt nie das Konto                                                                                                                                                                                                                                                           | Im Test |
| I16 | Schutzregeln                | Eine Sperre aus Ident gilt auch bei eingeschränkter Bearbeitung. Das letzte Konto der Verwaltung bleibt; zurückgehaltene Meldungen stehen im Protokoll und als Fehler auf der Systemseite                                                                                                                                                                            | Im Test |
| I17 | Anbindung ausgeschaltet     | Solange Verknüpfungen bestehen, weist das Glossary Sperren und Löschungen mit 500 ab, statt sie ohne Wirkung anzunehmen                                                                                                                                                                                                                                              | Im Test |
| I18 | Wiederherstellung           | Geschützte Konten bleiben und werden zur Prüfung genannt; seit der Sicherung gelöste Verknüpfungen werden wieder entfernt                                                                                                                                                                                                                                            | Im Test |
| I19 | Zweiter Faktor im Protokoll | Core schreibt `login.succeeded` nach der Antwort von Ident. Den Abschluss mit dem eigenen Code zeigt `login.second_factor` (`ok`; `failed` nur bei «Abbrechen»)                                                                                                                                                                                                      | Im Test |
| I20 | Server-Log                  | Der Webserver protokolliert die Rückkehr vom Anmeldedienst ohne Abfrage (Code der Anmeldung)                                                                                                                                                                                                                                                                         | Im Test |
| I21 | Geteiltes Gerät             | Verknüpft wird nur nach einer neuen Anmeldung bei Ident, in «Mein Konto» und auf der Anmeldeseite. Wer dort zum ersten Mal verknüpft, meldet sich bei Ident einmal zusätzlich an                                                                                                                                                                                     | Im Test |
| I22 | Abmelden bei Ident (#342)   | Ident meldet das Abmelden an `/anmelden/extern/ident/abmeldung`; die Sitzung im Glossary endet mit der nächsten Anfrage, auch wenn sie noch auf den eigenen Code wartet. Anmeldungen nur mit Passwort bleiben. Nach dem Verknüpfen in «Mein Konto» gilt die Sitzung als Sitzung mit Ident: Abmelden führt auch dorthin. Ein mit der Anbindung, ohne eigenen Schalter | Im Test |

## 4. Abweichungen der Issues vom Konzept

| Issue | Im Issue                                              | Gilt nach Konzept                                                                                                                                                 | Status |
| ----- | ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| #202  | `GLOSSARY_ANMELDUNG=lokal, oidc, beides` als Schalter | Mit Ident-Zugang gilt «beides». «Nur Ident» schaltet eine Admin im Glossary um, erst nach einer Probeanmeldung (§2); eine Umgebungsvariable umginge diesen Schutz | Offen  |
| #185  | Neues Konto als «Benutzer»                            | Ohne Zuweisung in Ident entsteht kein Datensatz (§4); neue Konten darum mit Etappe 2                                                                              | Offen  |
| #185  | Verknüpfung über `sub` und verifizierte E-Mail        | Schlüssel ist Aussteller und Subjekt; eine E-Mail-Adresse verknüpft nie (§4)                                                                                      | Offen  |

## 5. Was im Core fehlt

| Nr. | Baustein                                                                                          | Für                   | Issue                                                                   | Status  |
| --- | ------------------------------------------------------------------------------------------------- | --------------------- | ----------------------------------------------------------------------- | ------- |
| C1  | `AccountResolver::provision()` erhält die freigegebenen Profilangaben und die Zuweisung           | Etappe 2              | [Core #414](https://github.com/MarkusKeller8200/EduKSX-Core/issues/414) | Im Test |
| C2  | Endpunkt für Logout-Tokens (Signatur, `iss`, `aud`, `events`, `sid`/`sub`) und Ende der Sitzungen | Etappe 3              | [Core #415](https://github.com/MarkusKeller8200/EduKSX-Core/issues/415) | Im Test |
| C3  | Prüfung von Zugriffstoken aus Client Credentials (JWKS, `aud`, Scopes) neben den Servicekonten    | Etappe 4              | [Core #417](https://github.com/MarkusKeller8200/EduKSX-Core/issues/417) | Im Test |
| C4  | Neue Anmeldung bei Ident vor dem Verknüpfen aus «Mein Konto» (`prompt=login`)                     | Etappe 1, Auflage 113 | [Core #419](https://github.com/MarkusKeller8200/EduKSX-Core/issues/419) | Im Test |

## 6. Vor dem Einschalten

| Umgebung | Punkt                                                                                                                                                                                                                                                                    | Status |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| test     | Anwendung «Glossary» in Zitadel anlegen, Rücksprung `/anmelden/extern/ident/rueck`, nach dem Abmelden die Adresse der Instanz ohne Schrägstrich am Ende; für das Abmelden bei Ident `/anmelden/extern/ident/abmeldung` (Back-Channel); Ident als Absender der Ereignisse | Offen  |
| test     | Anmelden, Verknüpfen, Abmelden, Ausfall von Ident und Sperre durchspielen                                                                                                                                                                                                | Offen  |
| prod     | Zitadel und Brücke auf prod (MarKusSX-Operation #226); Datenschutzerklärung ergänzt und freigegeben                                                                                                                                                                      | Offen  |
| test     | `prompt=login` bei Zitadel: neue Anmeldung verlangt und `auth_time` geliefert, sonst scheitert das Verknüpfen (Auflage 126)                                                                                                                                              | Offen  |
| test     | Zitadel meldet das Abmelden nur, wenn das Glossary in dieser Sitzung benutzt wurde (Auflage 126)                                                                                                                                                                         | Offen  |

## 7. Erprobung auf test: zweiter Faktor und Refresh-Token (Core #402, #405)

Entscheid 22.12.2026: Schalter nur für test. `EDUKSX_IDENT_ERPROBUNG=true` wirkt nur mit dem Anmeldedienst von test
(`EDUKSX_IDENT_ISSUER=https://login-test.eduksx.ch`) und `GLOSSARY_SYNC_ROLE=test`; sonst bleibt die Anbindung sparsam wie
in Etappe 1, und die Systemseite meldet den Schalter als Fehler. Rollen aus dem Token wertet das Glossary auch in der
Erprobung nicht aus. Der eigene zweite Faktor bleibt verlangt; eine Bestätigung bei Ident ersetzt ihn nie.

Vorbereitung:

- In Zitadel erhält die Anwendung «Glossary» zusätzlich die Berechtigung für Refresh-Tokens, mit kurzer Lebensdauer.
- Nur erfundene Personen, mit einem Konto **ohne** eigenen zweiten Faktor im Glossary. Mit eigenem Faktor schliesst der Core
  die Anmeldung erst nach der Code-Abfrage ab und behält kein Token von Ident.
- Konto zuerst mit Ident verknüpfen, abmelden und neu anmelden: Beim ersten Verknüpfen behält der Core keine Angaben.

| Nr. | Schritt                                                                                     | Erwartet                                                             | Prüft           | Status      |
| --- | ------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- | --------------- | ----------- |
| E1  | Mit Ident und zweitem Faktor anmelden, «Mein Konto» öffnen                                  | «Zweiter Faktor von EduKSX-Ident: belegt»                            | Core #402       | 🟢 Erledigt |
| E2  | Mit Ident nur mit Passwort anmelden                                                         | «nicht belegt»                                                       | Core #402       | 🟢 Erledigt |
| E3  | «Bei EduKSX-Ident bestätigen», mit zweitem Faktor                                           | Meldung «bestätigt» mit Uhrzeit                                      | Core #402       | 🟢 Erledigt |
| E4  | «Bei EduKSX-Ident bestätigen», nur mit Passwort                                             | Hinweis, dass die Bestätigung nicht geklappt hat; die Sitzung bleibt | Core #402, #405 | 🟢 Erledigt |
| E5  | Nach E4 in Zitadel die Ereignisse der Person ansehen                                        | Das neue Refresh-Token ist widerrufen, das frühere nicht             | Core #405       | 🟢 Erledigt |
| E6  | Abmelden, danach die Ereignisse in Zitadel ansehen                                          | Auch das frühere Refresh-Token ist widerrufen                        | Core #405       | 🟢 Erledigt |
| E7  | Alle Testpersonen abmelden, Schalter entfernen, in Zitadel übrige Refresh-Tokens widerrufen | Systemseite ohne Eintrag «Erprobung»                                 | –               | 🟢 Erledigt |

Ergebnis vom 23.12.2026 (Glossary 0.24.0-beta.2 mit Core 0.11.0-beta.1, Zitadel 4.22.1), gelesen aus den Ereignissen beider Seiten:

- E1 bis E6 bestanden, der zweite Faktor war ein Passkey. Passwort mit Code aus einer Authenticator-App ist **nicht** geprüft (Offen).
- Nach einer gelungenen Bestätigung widerruft der Core das frühere Refresh-Token und behält das neue.
- E7: Schalter auf test entfernt, das übrige Refresh-Token ist abgelaufen.
- Befunde: Passwortfelder nannten nicht, welches Passwort gemeint ist (#807, 🟢 Erledigt). Ein Konto liess sich mit zwei
  Personen aus Ident verknüpfen (EduKSX-Core #453, übernommen mit
  0.11.0-beta.5, Im Test). Vor dem Verknüpfen ist das Ident-Konto nicht sichtbar (#808,
  wartet auf EduKSX-Core #455, Offen). Beim Abmelden verlangt Ident noch einen Klick (EduKSX-Core #456, übernommen mit
  0.11.0-beta.5, Im Test; wirkt nur mit der Anbieterart `ident`).

Nachprüfung vom 23.12.2026 (Glossary 0.24.0-beta.3 mit Core 0.11.0-beta.5): Abmelden nach 38 Sekunden und nach 14 Minuten ohne
Auswahlseite, Ident meldet die Abmeldung an das Glossary, kein Token in den Logs (🟢 Erledigt). Der Schalter ist wieder entfernt.

Vor der regulären Art `ident` (Etappe 2, #186): Endet eine Sitzung durch die Verwaltung, einen Passwortwechsel oder den
Notfall-Befehl, bleibt das Refresh-Token bei Ident bis zum Ablauf gültig (P23, Auflage 121).
