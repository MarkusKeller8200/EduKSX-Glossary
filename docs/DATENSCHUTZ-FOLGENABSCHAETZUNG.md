# Kurz-Folgenabschätzung – Modul `glossary`

Stand: 24.12.2026 · Modulversion: 0.24.0 (Beta) · Erstellt von: Claude (Entwurf, #751) · Geprüft durch Fachperson: **Offen** ·
Freigabe durch den Betreiber: **Offen**

Nach der Vorlage aus EduKSX-Architektur und DB-Standard B10. Arbeitshilfe, keine Rechtsberatung; alle Bewertungen sind Vorschläge des
Projekts. Schulen und Gemeinden können dieses Dokument ihrer eigenen Folgenabschätzung beilegen, es ersetzt sie nicht. Status an jedem
Punkt: Offen, In Arbeit, Im Test, 🟢 Erledigt. «Im Test» heisst hier: als Vorschlag zur Prüfung vorgelegt.

Diese Fassung hat zwei Teile: Abschnitte 1 bis 5 gelten für das zentrale Glossary **ohne** EduKSX-Ident. Abschnitt 6 nennt, was mit der
Anmeldung über EduKSX-Ident dazukommt. Die Anbindung ist ab Werk aus und bleibt auf prod aus, bis die Punkte dort erledigt sind.

## 1. Vorhaben

- EduKSX-Glossary ist ein öffentliches Verzeichnis von Begriffen und Abkürzungen für Schulen und Gemeinden. Lesen und Suchen gehen ohne
  Konto. Ein Konto braucht, wer mitarbeitet: Begriffe vorschlagen, moderieren, verwalten oder die Darstellung der eigenen Schule pflegen.
- Zwecke, Daten, Empfänger und Fristen stehen im [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md), die Betriebsformen V1 bis V5
  in [DATENSCHUTZ.md](DATENSCHUTZ.md), Abschnitt 7.2.
- Betroffen sind registrierte Personen (vor allem Lehrpersonen, Schulverwaltung, Gemeinden und Fachpersonen), eingeladene und anfragende
  Personen einer Organisation sowie Besuchende mit ihren Verbindungsdaten.
- Neu gegenüber der letzten Fassung: erste Fassung.

## 2. Notwendigkeit und Verhältnismässigkeit

| Frage                                                 | Antwort                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Status  |
| ----------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| Ist jede Datenkategorie nötig? Was wurde weggelassen? | Für ein Konto braucht es Name, E-Mail-Adresse und Anmeldedaten. Funktion und Einrichtung sind freiwillig. Weggelassen sind Geburtsdatum, Adresse, Telefon und AHV-Nummer. Die Statistik zählt nur je Tag, ohne IP-Adresse und ohne Wiedererkennung                                                                                                                                                                                                                                                                                                                                                                            | Im Test |
| Gibt es eine mildere Lösung?                          | Lesen, Suchen, die öffentliche API und das Melden fehlender Begriffe gehen ohne Konto. Öffentlich erscheint höchstens der selbst gewählte Community-Name. Protokolle speichern bei personenbezogenen Feldern nur «geändert», nicht den Wert                                                                                                                                                                                                                                                                                                                                                                                   | Im Test |
| Wie lange werden die Daten aufbewahrt, und warum?     | Konten bis zur Löschung, unbestätigte 7 Tage, inaktive ohne besondere Rolle 24 Monate mit Hinweis 30 Tage vorher. Vorschläge 24 Monate nach Abschluss, dann ohne Personenbezug. Konten mit besonderer Rolle (Moderation, Verwaltung) löscht keine Frist, nur die Verwaltung. Sitzungen, auch ohne Anmeldung, enden nach 120 Minuten ohne Anfrage, spätestens nach 12 Stunden. IP-Adresse und Browser-Kennung speichern sie nicht, weil keine Funktion sie braucht (Entscheid zu #876). Protokolle 1 Jahr, Mail-Protokoll 90 Tage, Sicherungen 30 Tage, Serverlogs 14 Tage. Alle Fristen: [LOESCHKONZEPT.md](LOESCHKONZEPT.md) | Im Test |
| Werden Daten Minderjähriger bearbeitet?               | Nicht vorgesehen: Lernende und Eltern sind keine Zielgruppe für Konten. Ausgeschlossen ist es bei der Selbstregistrierung technisch nicht, weil das Glossary kein Alter erhebt. Vor einer Freischaltung für Lernende wird gesondert beurteilt ([DATENSCHUTZ.md](DATENSCHUTZ.md) 7.4, A4)                                                                                                                                                                                                                                                                                                                                      | Im Test |

## 3. Risiken für die Betroffenen

Eintrittswahrscheinlichkeit und Schwere: tief, mittel oder hoch. Das Restrisiko berücksichtigt die Massnahmen.

| Nr. | Risiko                                                                      | Betroffene                       | Wahrscheinlichkeit | Schwere | Massnahmen                                                                                                                                                                                                                                                                                                                                              | Restrisiko | Status  |
| --- | --------------------------------------------------------------------------- | -------------------------------- | ------------------ | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------- | ------- |
| K1  | Eine andere Organisation sieht Mitglieder oder Einladungen                  | Mitglieder, eingeladene Personen | tief               | mittel  | Trennung nach Organisation (DB B1), Rechte serverseitig geprüft, Tests mit zwei Organisationen                                                                                                                                                                                                                                                          | tief       | Im Test |
| K2  | Zugriff mit einem gestohlenen Konto                                         | alle mit Konto                   | mittel             | mittel  | Zweiter Faktor für Moderation, Verwaltung und Organisations-Admins, Drosselung der Anmeldung, Hinweis-Mails bei Änderungen, kurze Sitzungen in der Administration. Für Konten mit Grundrechten ist der zweite Faktor freiwillig. Restrisiko: «Mein Konto» zeigt die eigenen Rollen und Rechte (#892); wer ein Konto übernimmt, sieht damit, was es darf | tief       | Im Test |
| K3  | Personendaten gelangen über Protokolle, Exporte oder die API nach aussen    | alle mit Konto                   | tief               | mittel  | Positivliste der öffentlichen Felder mit Test, Protokolle ohne personenbezogene Werte, Export der eigenen Daten nur durch die Person selbst. Der vollständige Export der Datenbank enthält alle Personendaten: nur mit dem Recht «System», protokolliert, höchstens 30 Tage aufbewahren                                                                 | tief       | Im Test |
| K4  | Personendaten im Freitext (Vorschlag, Kommentar, Meldung) werden öffentlich | Dritte, die jemand nennt         | mittel             | mittel  | Veröffentlicht wird erst nach der Moderation; Hinweis beim Melden, was übertragen wird; Hinweis «keine Angaben zu Personen» am Freitext in Vorschlag und Meldung (#875); Filter für erkennbare Angaben vor KI-Funktionen. Namen ohne Anrede erkennt der Filter nicht                                                                                    | mittel     | Im Test |
| K5  | Verlust oder Verfälschung von Konten und Beiträgen                          | alle mit Konto                   | tief               | tief    | Tägliche Sicherung, Wiederherstellung mit erneutem Anwenden der Löschungen, Änderungsprotokoll. Offen: Wiederherstellung je Instanz einmal üben (#741)                                                                                                                                                                                                  | tief       | Im Test |
| K6  | Ein Konto wird zu früh oder gar nicht gelöscht                              | alle mit Konto                   | tief               | mittel  | Feste Fristen mit täglichem Lauf und Hinweis vor der Löschung, Löschregister. Offen: regelmässige Überprüfung der Konten mit besonderer Rolle, die nie automatisch gelöscht werden. Nach einer eingeschränkten Bearbeitung 30 Tage Nachfrist, Überprüfung mit Datum (#872)                                                                              | tief       | Im Test |
| K7  | Bekanntgabe an Dritte ohne Grundlage                                        | alle mit Konto                   | tief               | mittel  | Keine Weitergabe ausser an Hosting und Mailversand im Auftrag. Microsoft erfährt nur etwas, wenn die Person ihr Konto selbst verknüpft. Keine Drittanbieter-Cookies                                                                                                                                                                                     | tief       | Im Test |
| K8  | Die Verwaltung wertet das Verhalten von Mitarbeitenden aus                  | Moderation, Verwaltung           | tief               | mittel  | Protokolle zweckgebunden und befristet, Einsicht nur mit Recht, keine Auswertung je Person, letzte Anmeldung nur als Datum                                                                                                                                                                                                                              | tief       | Im Test |

Diese Tabelle nennt keine Einzelheiten zu Sicherheitsbefunden, weil das Repository öffentlich ist.

## 4. Risikofaktoren und Nachweise

### 4.1 Vergleich mit den Vorgaben der Datenschutzbeauftragten

Verglichen am 24.12.2026 mit den Merkblättern «Datenschutz-Folgenabschätzung» (V 2.1) und «Vorabkontrolle» (V 3.1), beide Oktober 2025,
gelesen als Zusammenfassung und nicht im Wortlaut. Das Formular selbst lag nicht vor.

| Punkt                                                      | Ergebnis                                                                                                                                                                        | Status  |
| ---------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| Faktoren R1 bis R9 in [DATENSCHUTZ.md](DATENSCHUTZ.md) 7.3 | Alle neun kommen im Merkblatt «Datenschutz-Folgenabschätzung» vor, weitere nennt es nicht                                                                                       | Im Test |
| Zusammenarbeit mehrerer Organe (R7)                        | Die Merkblätter weichen ab: «mehr als drei Amtsstellen» gegen «mindestens drei öffentliche Organe» (§ 24 IDV). Das Projekt rechnet mit der strengeren Schwelle, mindestens drei | Im Test |
| Antworten zu R1 bis R9                                     | Ohne EduKSX-Ident trifft nach Vorschlag keiner zu; R7 und R9 bleiben ZU PRÜFEN                                                                                                  | Im Test |
| Vergleich mit dem Formular selbst                          | Vor einer Einreichung nötig                                                                                                                                                     | Offen   |

### 4.2 Nachweise

| Nachweis                                                                                                       | Fundstelle                                                                                                                                                                              | Status    |
| -------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------- |
| Anforderungen nach OWASP ASVS Level 2                                                                          | [ASVS-L2.md](ASVS-L2.md), Stand 01.12.2026                                                                                                                                              | Im Test   |
| Sicherheitsnachweis: automatische Prüfungen und Prüfung von Hand auf dev; weitere Prüfungen vor 1.0 stehen aus | [SECURITY-REVIEW.md](SECURITY-REVIEW.md), Stand 02.12.2026                                                                                                                              | In Arbeit |
| Bedrohungsmodell                                                                                               | [BEDROHUNGSMODELL.md](BEDROHUNGSMODELL.md)                                                                                                                                              | Im Test   |
| Auflagen aus den Datenschutzprüfungen                                                                          | [DATENSCHUTZ-AUFLAGEN.md](DATENSCHUTZ-AUFLAGEN.md)                                                                                                                                      | Im Test   |
| Protokoll der Lesezugriffe auf besonders schützenswerte Daten                                                  | entfällt, es gibt keine solchen Daten                                                                                                                                                   | Im Test   |
| Anleitung für Organisations-Admins                                                                             | Hilfe unter «Anleitung»; Schulung vereinbart jede Schule selbst                                                                                                                         | Offen     |
| Ablauf bei einer Datenschutzverletzung                                                                         | für das zentrale Glossary im Betrieb geregelt, Sofortmassnahmen in [DEPLOY.md](../DEPLOY.md) (Sitzungen beenden, Zugangsdaten ersetzen); Meldung an die Schulen bei V2 noch festzulegen | Offen     |

## 5. Ergebnis (Vorschlag)

| Punkt                                  | Vorschlag                                                                                                                                                                                                   | Status |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| Restrisiko ohne EduKSX-Ident           | tief, bei Freitexten (K4) mittel, und tragbar: keine besonders schützenswerten Daten, kein Profiling, keine Überwachung, Lesen ohne Konto                                                                   | Offen  |
| Vorabkontrolle, zentrales Glossary     | nach Vorschlag nicht anwendbar, weil eine Privatperson betreibt ([DATENSCHUTZ.md](DATENSCHUTZ.md) 7.2, V1); ZU PRÜFEN durch die Fachperson                                                                  | Offen  |
| Vorabkontrolle bei Schulen (V2 bis V5) | entscheidet die Schule, im Zweifel mit der Datenschutzbeauftragten                                                                                                                                          | Offen  |
| Verantwortung bei V2                   | Heute nennt die Datenschutzerklärung den Betreiber. Setzt eine Schule das Glossary für ihre Aufgabe ein, kann sie verantwortlich sein und der Betreiber im Auftrag bearbeiten. Frage an die Fachperson (S3) | Offen  |
| Freigabe                               | Betreiber, nach der Prüfung durch die Fachperson                                                                                                                                                            | Offen  |

## 6. Mit EduKSX-Ident

Vor dem Einschalten auf prod nachzuführen und erneut zu beurteilen (Auslöser A2, Auflagen 107, 108, 137, 150 und 155).

| Nr. | Was dazukommt                                                                                                                    | Folge für die Beurteilung                                                                            | Status |
| --- | -------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------ |
| I1  | Ein Konto entsteht bei der ersten Anmeldung, wenn die Schule eine Rolle zugewiesen hat; Name und Adresse kommen nach Bestätigung | R5 (Zusammenführen) neu beurteilen; Datenschutzerklärung um Quelle, Felder und Dauer ergänzen        | Offen  |
| I2  | Rollen kommen mit jeder Anmeldung, dazu ein täglicher Abgleich verknüpfter Konten                                                | R9 (Abrufverfahren) neu beurteilen                                                                   | Offen  |
| I3  | Schulen sind als öffentliche Organe beteiligt                                                                                    | R7 prüfen, sobald drei Organe dieselbe Instanz nutzen; Vertrag und Verantwortung für Ident klären    | Offen  |
| I4  | Endet die Zuweisung bei der Schule, ruht das Konto und wird nach 30 Tagen gelöscht                                               | K6 neu beurteilen                                                                                    | Offen  |
| I5  | Vorabkontrolle                                                                                                                   | läuft über das Paket Ident und Rollenmodell (EduKSX-Core #244), dieses Dokument geht als Beilage mit | Offen  |

## 7. Verlauf

- 24.12.2026: erste Fassung (Entwurf, #751).
