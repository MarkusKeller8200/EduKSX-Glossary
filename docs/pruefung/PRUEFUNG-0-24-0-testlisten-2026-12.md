# Testlisten und offene Punkte zur fertigen 0.24.0

**Abschluss 25.12.2026 (Entscheid Projektverantwortliche:r, Status: 🟢 Erledigt):** Alle Issues im Beta-Test sind abgehakt, geschlossen und dem Meilenstein 0.24.0
zugeordnet. #772, #688 und #731 sind nach 0.25.0 verschoben. Punkte ohne Beleg (unten «Offen» oder «Im Test») sammelt #882 (`triage`, 0.25.0): Offen.

Stand der Tabellen: 24.12.2026, Grundlage 0.24.0-beta.13. «Belegt auf test» heisst: auf test beobachtet (Plan #185 Etappe 2, Abschnitt 14, und Übergabe).
«Belegt durch Tests» heisst: nur automatisch geprüft, mit nachgebautem EduKSX-Ident. «Erledigt» heisst: im Issue
abgehakt, Entscheid vom 24.12.2026 (Kachel).

## Testlisten

| Issue | Punkt                                                                           | Beleg                                                                | Status      |
| ----- | ------------------------------------------------------------------------------- | -------------------------------------------------------------------- | ----------- |
| #826  | Gewöhnliche Anmeldung fordert nur `openid` an                                   | auf test und `IdentRollenTest`                                       | 🟢 Erledigt |
| #826  | Zuerst die Hinweisseite, danach die zweite Anfrage                              | auf test und `IdentNeuesKontoTest`                                   | 🟢 Erledigt |
| #826  | Dieselbe Person und Schule, höchstens 10 Minuten                                | durch Tests                                                          | 🟢 Erledigt |
| #826  | Token der zweiten Anfrage wird nicht aufbewahrt                                 | durch Tests                                                          | 🟢 Erledigt |
| #826  | Abbrechen oder Fristablauf: kein Konto (zwei Punkte)                            | durch Tests                                                          | 🟢 Erledigt |
| #826  | Ohne bestätigte Adresse kein Konto, klare Meldung                               | durch Tests                                                          | 🟢 Erledigt |
| #826  | Übernommene Angaben und Weg zur Berichtigung                                    | durch Tests                                                          | 🟢 Erledigt |
| #682  | Jede Rolle hat dieselben Rechte wie vorher                                      | `RechteUmschaltenTest`                                               | 🟢 Erledigt |
| #761  | Berichte verbrauchen das Limit der Anmeldung nicht; Fehlversuche weiter bremsen | `DrosselungTest`                                                     | 🟢 Erledigt |
| #761  | Seitenaufruf erzeugt nicht mehr mehrere Trusted-Types-Berichte                  | fehlt, im Protokoll von test nachsehen                               | Offen       |
| #810  | Ohne Änderung in MarKusSX-Operation; Personendaten geprüft; Test vorhanden      | Auflagen 115 bis 118, `LogFormatTest` (vier Punkte)                  | 🟢 Erledigt |
| #810  | Planer startet und führt die Aufgaben aus                                       | auf test, Läufe vom 23.12.2026 ohne Fehler                           | 🟢 Erledigt |
| #810  | Meldung eines geplanten Befehls steht im Protokoll (zwei Punkte)                | fehlt, auf test fiel noch keine solche Meldung an                    | Offen       |
| #834  | Vor der Freigabe kein neues Konto, danach verknüpfen wie bisher                 | durch Tests; Versuch auf test zusammen mit EduKSX-Core #455 und #497 | Offen       |
| #837  | Texte in «Mein Konto» ohne eigenes Passwort                                     | Ablauf durch Tests; Ansehen auf test fehlt                           | Offen       |
| #837  | Passwort setzen, danach erscheint «Lösen»                                       | durch Tests; auf test nicht möglich, weil dort der Mailversand fehlt | Offen       |
| #838  | Wirksame Rolle in Kopfzeile, «Mein Konto» und Benutzerliste                     | Kopfzeile und «Mein Konto» durch Tests; Ansehen auf test fehlt       | Offen       |
| #860  | Eingeschränktes Konto bleibt nach Ablauf der Frist                              | durch Tests; das zweite Akzeptanzkriterium ändert sich mit #872      | Offen       |
| #864  | Paket lokal in Docker testen (fünf Schritte)                                    | nur am eigenen PC prüfbar                                            | Offen       |

## Löschfristen bei eingeschränkter Bearbeitung (#872)

Vergleich von main mit DB-Standard B13 EB6 a bis g (EduKSX-Architektur #417, entschieden am 24.12.2026).

| Regel | Heute auf main                                                                             | Vorschlag           | Status      |
| ----- | ------------------------------------------------------------------------------------------ | ------------------- | ----------- |
| a     | Die Frist vorgemerkter Konten läuft weiter; ruhende Konten aus Ident erhalten 30 neue Tage | Abgleich in 0.25.0  | Offen       |
| b     | Vorgemerkte, ruhende und inaktive Konten werden während der Einschränkung nicht gelöscht   | vorhanden           | 🟢 Erledigt |
| b     | Unterscheidung nach Geschäftsnummer fehlt; einschränken kann nur der Serverbefehl          | 0.25.0              | Offen       |
| c     | Nach dem Aufheben löscht der nächste Lauf, falls die Frist abgelaufen ist                  | Nachfrist in 0.25.0 | Offen       |
| d, e  | Datum der Überprüfung, Vorlage, Meldung und zweite Person fehlen                           | 0.25.0 mit dem Core | Offen       |
| f     | Kein Ablauf für das Löschgesuch während der Einschränkung                                  | 0.25.0              | Offen       |
| g     | Datum für bestehende Einschränkungen fehlt                                                 | 0.25.0 mit dem Core | Offen       |

Entscheid vom 24.12.2026 (Kachel): #872 kommt ganz in 0.25.0. Bis dahin löscht der nächste Lauf ein vorgemerktes oder inaktives Konto,
dessen Frist abgelaufen ist, sobald die Einschränkung endet. Soll ein vorgemerktes Konto bleiben, zuerst mit `glossary:konto-loeschen`
wiederherstellen, dann die Einschränkung aufheben.

## Übrige Issues im Meilenstein 0.24.0

Entscheid vom 24.12.2026 (Kachel): Keines wird nach 0.25.0 verschoben, die fertige 0.24.0 wartet darauf. Fünf davon sind seither gebaut (0.24.0-beta.14); #772 und #688 warten auf andere.

| Issue | Was es braucht                                                                                                                  | Status  |
| ----- | ------------------------------------------------------------------------------------------------------------------------------- | ------- |
| #763  | Auf main (PR 874); Grenzwerte und Rückmeldung auf test ansehen, dann abhaken                                                    | Im Test |
| #754  | Auf main (PR 878); nach dem Ausrollen auf prod neu messen                                                                       | Im Test |
| #751  | Entwurf auf main; Hinweis und Wert `oeffentliches_organ` erledigt, die Frage zur Verantwortung (S3) beantwortet eine Fachperson | Im Test |
| #758  | Auf main (PR 874); belegt erst der nächste Lauf von «doku-vorbereiten»                                                          | Im Test |
| #797  | Auf main (PR 877); der Stand vom 24.12.2026 kam auf dev von selbst an                                                           | Im Test |
| #772  | Baustein aus dem Core (EduKSX-Core #396, dort für 0.13.0 geplant) oder eigene Umsetzung                                         | Offen   |
| #688  | ein gemeinsames Basis-Image; danach Umstellung bis prod                                                                         | Offen   |
| #731  | Geprüft am 24.12.2026: alle Lizenzen unverändert, Liste nachgeführt; danach abhaken und schliessen                              | Im Test |

Vor der fertigen 0.24.0 braucht es ausserdem die fertige EduKSX-Core 0.12.0: main nutzt heute 0.12.0-beta.12.
