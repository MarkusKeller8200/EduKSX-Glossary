# Datenschutz – EduKSX-Glossary

Arbeitsgrundlage für den Datenschutz in diesem Projekt (aus der Start-Checkliste des GitHub-Blueprints). Sie hält
fest, was zu klären ist – sie ist **keine Aussage, dass das Projekt datenschutzkonform ist**. Jeder Punkt startet mit
Status **OFFEN** und wird erst nach Klärung durch Projektverantwortliche:r auf **BESCHLOSSEN** gesetzt (mit Datum und
Quelle bzw. Entscheid).

| Grundlage         | Wert                     |
| ----------------- | ------------------------ |
| Daten             | Personendaten            |
| Schutzbedarf      | intern                   |
| Anwendbares Recht | IDG (Kanton Zürich), DSG |

Werte ändern: `[datenschutz]` in `.github/blueprint.toml`.

> **DSFA bzw. Vorabkontrolle:** Die Klärung steht als Vorschlag des Projekts in [Abschnitt 7](#7-dsfa-bzw-vorabkontrolle-630), das Ergebnis im Abschnitt «Entscheide» (#630).

## 1. Datenfluss

**Status: OFFEN**

- Welche Personendaten werden erhoben, von wem, zu welchem Zweck?
- Wo werden sie gespeichert (Server, Region, Anbieter) und wohin fliessen sie (Schnittstellen, Exporte, E-Mail)?
- Skizze oder Tabelle: Quelle → Verarbeitung → Ablage → Empfänger.

## 2. Aufbewahrung und Löschung

**Status: OFFEN**

- Aufbewahrungsfrist je Datenart (gesetzliche Grundlage bzw. Archivpflicht).
- Wer löscht wann und wie (automatisch, von Hand)? Wie werden Löschungen nachgewiesen?
- Umgang mit Daten ausgetretener Personen und mit Testdaten.

## 3. Zugriffskonzept

**Status: OFFEN**

- Rollen und Rechte: wer sieht und ändert welche Daten?
- Anmeldung, Mehrfaktor, Protokollierung der Zugriffe.
- Administratorzugänge und Notfallzugriff.

## 4. Drittanbieter und KI-Dienste

**Status: OFFEN**

- Welche externen Dienste (Hosting, E-Mail, Analyse, Bibliotheken mit Netzwerkzugriff) erhalten Daten?
- KI-Dienste: Werden Personendaten an KI-Dienste übermittelt? Wenn ja, mit welcher Rechtsgrundlage und welchem Vertrag
  (Auftragsbearbeitung, Datenstandort, keine Nutzung zum Training)?
- Verträge und Auftragsbearbeitungen sind festgehalten (Ablageort).

## 5. Backups und Wiederherstellung

**Status: OFFEN**

- Was wird wie oft gesichert, wo liegen die Sicherungen, wie lange werden sie aufbewahrt?
- Sind Sicherungen verschlüsselt? Wann wurde die Wiederherstellung zuletzt getestet?

## 6. Rechte der betroffenen Personen

**Status: OFFEN**

- Auskunft, Berichtigung, Löschung: Ablauf und zuständige Stelle.
- Information der betroffenen Personen (Datenschutzerklärung bzw. Hinweis in der Anwendung).

## 7. DSFA bzw. Vorabkontrolle (#630)

**Status: OFFEN** – Vorschlag des Projekts vom 19.12.2026. Der Entscheid liegt bei Projektverantwortliche:r, die
rechtliche Prüfung durch eine Fachperson steht aus.

Arbeitshilfe, keine Rechtsberatung. Alle Wertungen in diesem Abschnitt sind Vorschläge. Verweise meinen das bisherige
IDG; das totalrevidierte IDG ist noch nicht in Kraft
([EduKSX-Architektur #234](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/234)). Status an jedem
Punkt: Offen · In Arbeit · Im Test · Erledigt 🟢. «Im Test» heisst hier: als Vorschlag zur Prüfung vorgelegt.

### 7.1 Ausgangslage

- Die Vorabkontrolle (§ 10 IDG, § 24 IDV) verpflichtet **öffentliche Organe** des Kantons Zürich. Sie legen ein
  Vorhaben der Datenschutzbeauftragten vor, wenn die Bearbeitung besondere Risiken für die Grundrechte der Betroffenen
  mit sich bringt. Private nennt das Merkblatt «Vorabkontrolle» nicht als Verpflichtete.
- Eine Datenschutz-Folgenabschätzung (DSFA) erstellt das verantwortliche öffentliche Organ nach dem Merkblatt
  «Datenschutz-Folgenabschätzung» vor jeder neuen Bearbeitung von Personendaten und vor jeder wesentlichen Änderung.
  Stellt es dabei besondere Risikofaktoren fest, folgt die Vorabkontrolle. Im Zweifel berät die Datenschutzbeauftragte.
- Das zentrale Glossary betreibt eine Privatperson ([DATENSCHUTZ-ENTWURF.md](DATENSCHUTZ-ENTWURF.md), Abschnitt 1),
  kein öffentliches Organ. Die Annahme «Bearbeitung durch ein öffentliches Organ» im Issue #630 stammt aus der
  Start-Checkliste und trifft nur zu, wenn eine Schule oder Gemeinde das Glossary für ihre Aufgaben einsetzt.
- Für Private gilt das DSG: Eine DSFA ist nötig, wenn die Bearbeitung ein hohes Risiko für die Persönlichkeit oder die
  Grundrechte mit sich bringen kann (Art. 22 DSG); der EDÖB wird nur konsultiert, wenn trotz Massnahmen ein hohes
  Risiko bleibt (Art. 23 DSG).

### 7.2 Beurteilung je Betriebsform

| Nr. | Betriebsform                                                                                                                | Verantwortlich                                                                                                                                                                                                                                                          | DSFA                                                                                                                                                                                                                                                                                                                        | Vorabkontrolle                                                                                                                                                                                                                    | Status  |
| --- | --------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| V1  | Zentrales Glossary des Betreibers (Privatperson)                                                                            | Betreiber, nach DSG                                                                                                                                                                                                                                                     | Gesetzlich nur bei hohem Risiko (Art. 22 DSG). Vorschlag: kein hohes Risiko, weil keine besonders schützenswerten Daten, kein Profiling und keine Überwachung (7.3). Die Kurz-Folgenabschätzung vor dem öffentlichen Betrieb bleibt als Regel des Projekts Pflicht (DB-Standard B10, [Auflage 23](DATENSCHUTZ-AUFLAGEN.md)) | Nicht anwendbar: § 10 IDG richtet sich an öffentliche Organe. Eine Konsultation des EDÖB wäre nur bei hohem Restrisiko nötig; Vorschlag: nein                                                                                     | Im Test |
| V2  | Schule oder Gemeinde im Kanton Zürich nutzt das zentrale Glossary mit eigener Organisation (Mitglieder, eigene Darstellung) | ZU PRÜFEN durch die Fachperson: Nach dem Entwurf der Datenschutzerklärung ist der Betreiber verantwortlich. Setzt die Schule das Glossary für ihre Aufgabe ein, kann sie als öffentliches Organ verantwortlich sein; der Betreiber bearbeitet dann im Auftrag (§ 6 IDG) | Ist die Schule verantwortlich: DSFA der Schule vor dem Einsatz, auf dem Formular der Datenschutzbeauftragten. Das Projekt liefert dafür die Angaben aus 7.3 und dem [Verzeichnis](DATENSCHUTZ-VERZEICHNIS.md)                                                                                                               | Vorschlag: nicht nötig, weil kein besonderer Risikofaktor zutrifft (7.3). Den Entscheid trifft die Schule, im Zweifel mit der Datenschutzbeauftragten                                                                             | Im Test |
| V3  | Schule oder Gemeinde betreibt das Glossary selbst ([SELBST-HOSTEN.md](SELBST-HOSTEN.md))                                    | Schule bzw. Gemeinde, nach IDG                                                                                                                                                                                                                                          | DSFA der Schule wie V2; dazu ihr eigener Betrieb (Hosting, Sicherung, Mailversand)                                                                                                                                                                                                                                          | Vorschlag wie V2: nicht nötig, solange die Schule den Umfang nicht erweitert                                                                                                                                                      | Im Test |
| V4  | Plattformbetrieb mit EduKSX-Ident (sobald angeschlossen)                                                                    | öffentliches Organ, nach IDG                                                                                                                                                                                                                                            | Anmeldung, Konten und Rollen laufen über Ident und das Rollenmodell des Core. Dafür gibt es das Paket [Unterlagen für die Vorabkontrolle](https://github.com/MarkusKeller8200/EduKSX-Core/blob/main/docs/vorabkontrolle/README.md) (Core #244)                                                                              | Für das Paket Ident und Rollenmodell voraussichtlich nötig (dort Frage F1). Das Glossary ist darin ein angeschlossenes Modul und nach diesem Vorschlag kein eigener Gegenstand; seine Kurz-Folgenabschätzung geht als Beilage mit | Im Test |

### 7.3 Besondere Risikofaktoren im Glossary

Die Faktoren folgen dem Formular «Datenschutz-Folgenabschätzung» der Datenschutzbeauftragten, wie es im Core-Paket
aufbereitet ist ([FORMULAR-DSFA.md, Ziffer 3.2](https://github.com/MarkusKeller8200/EduKSX-Core/blob/main/docs/vorabkontrolle/FORMULAR-DSFA.md)).
Das Original lag dort nicht vor; vor einer Verwendung mit dem aktuellen Formular vergleichen. Grundlage der Antworten
sind [DATENSCHUTZ-VERZEICHNIS.md](DATENSCHUTZ-VERZEICHNIS.md) und [DATENKLASSEN.md](DATENKLASSEN.md), Stand ohne Ident.

| Nr. | Risikofaktor                                                     | Vorschlag       | Begründung                                                                                                                                                                                      | Status  |
| --- | ---------------------------------------------------------------- | --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| R1  | Automatisierte Einzelentscheidungen                              | nein            | Über Vorschläge, Rollen und Beitritte entscheiden Personen. Automatisch laufen nur Fristen (zum Beispiel Löschung inaktiver Konten nach Hinweis)                                                | Im Test |
| R2  | Systematische Überwachung                                        | nein            | Protokolle halten Änderungen und sicherheitsrelevante Vorgänge fest, ohne personenbezogene Werte, befristet auf 1 Jahr. Die Nutzungsstatistik zählt nur je Tag, ohne Personenbezug              | Im Test |
| R3  | Besondere Personendaten                                          | nein            | Höchste Datenklasse ist «personenbezogen» (Konten, Organisationen, Vorschläge); keine Spalte ist «besonders schützenswert». Restrisiko Freitext (Kommentare, Vorschläge)                        | Im Test |
| R4  | Personendaten in grossem Umfang                                  | nein            | Konten haben Personen, die mitarbeiten (Redaktion, Moderation, Mitglieder von Organisationen); Lesen und Suchen brauchen kein Konto. ZU PRÜFEN, falls die Zahl der Konten stark wächst          | Im Test |
| R5  | Zusammenführen von Personendaten aus unterschiedlichen Prozessen | nein            | Keine Übernahme von Personendaten aus anderen Systemen; die Anmeldung mit Microsoft liefert nur Kennung und Mandant, nach Verknüpfung durch die Person                                          | Im Test |
| R6  | Neue Technologien oder biometrische Verfahren                    | nein            | Der MCP-Server für KI-Assistenten gibt nur veröffentlichte Begriffe ab; eingesandte Texte werden nicht gespeichert. Keine Personendaten an KI-Dienste, keine Biometrie                          | Im Test |
| R7  | Zusammenarbeit von mindestens drei öffentlichen Organen          | nein, ZU PRÜFEN | Mehrere Schulen können dieselbe Instanz nutzen, jede sieht aber nur ihre eigenen Mitglieder; gemeinsam ist nur das öffentliche Verzeichnis ohne Personendaten                                   | Im Test |
| R8  | Scoring oder Profiling                                           | nein            | Keine Bewertung von Personen                                                                                                                                                                    | Im Test |
| R9  | Online-Zugriffe bzw. Abrufverfahren                              | nein            | Öffentliche API, Exporte und Servicekonten geben Begriffe ab, keine Personendaten; der Abgleich zwischen den eigenen Umgebungen läuft ohne Konten. Mit Ident kommen Abrufe von Rollen dazu (V4) | Im Test |

### 7.4 Wann neu zu beurteilen ist

| Nr. | Auslöser                                                                                                     | Folge                                                                                                                                                        | Status |
| --- | ------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| A1  | Eine Spalte der Klasse «besonders schützenswert» entsteht                                                    | R3 wird «ja»; DSFA nachführen, Vorabkontrolle prüfen. Wächter: Test aus [PLAN-PLATTFORMREGELN-2026-12.md](PLAN-PLATTFORMREGELN-2026-12.md), Abschnitt 3 (D4) | Offen  |
| A2  | Anschluss an EduKSX-Ident                                                                                    | V4 gilt; Abschnitt 7.3 mit dem gebauten Stand nachführen                                                                                                     | Offen  |
| A3  | Personendaten gehen an einen KI-Dienst oder an neue Empfänger, oder eine Schnittstelle gibt Personendaten ab | R6 bzw. R9 neu beurteilen                                                                                                                                    | Offen  |
| A4  | Lernende oder Eltern werden Zielgruppe für Konten                                                            | R4 und die Beurteilung insgesamt neu                                                                                                                         | Offen  |

### 7.5 Offene Schritte

| Nr. | Schritt                                                                                                                                            | Wer                      | Status |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ | ------ |
| S1  | Vorschlag aus 7.2 und 7.3 entscheiden (Abschnitt «Entscheide»)                                                                                     | Projektverantwortliche:r | Offen  |
| S2  | Kurz-Folgenabschätzung des Glossary vor dem öffentlichen Betrieb erstellen (DB-Standard B10, Auflage 23); sie dient auch als Beilage für V2 bis V4 | Projekt                  | Offen  |
| S3  | Verantwortung bei V2 klären (Betreiber oder Schule) und in Datenschutzerklärung und Nutzungsbedingungen festhalten                                 | Fachperson               | Offen  |
| S4  | Hinweis für öffentliche Organe in [SELBST-HOSTEN.md](SELBST-HOSTEN.md): eigene DSFA, Entscheid über die Vorabkontrolle liegt beim Organ            | Projekt                  | Offen  |
| S5  | Begriffe und Paragrafen nach Inkrafttreten des totalrevidierten IDG prüfen (EduKSX-Architektur #234)                                               | Projekt                  | Offen  |

Eine DSFA wurde nicht eingereicht und kein Termin vereinbart: Nach dem Vorschlag ist das für das Glossary allein nicht
nötig.

### 7.6 Quellen

- Gesetz über die Information und den Datenschutz des Kantons Zürich (IDG, LS 170.4), § 6 und § 10; Verordnung (IDV,
  LS 170.41), § 24 (bisheriges Recht)
- Datenschutzbeauftragte des Kantons Zürich:
  [Merkblatt «Vorabkontrolle»](https://docs.datenschutz.ch/u/d/publikationen/formulare-merkblaetter/merkblatt_vorabkontrolle.pdf)
  (V 3.1, Oktober 2025),
  [Merkblatt «Datenschutz-Folgenabschätzung»](https://docs.datenschutz.ch/u/d/publikationen/formulare-merkblaetter/merkblatt_dsfa.pdf)
  (V 2.1, Oktober 2025); gelesen am 19.12.2026 als Zusammenfassung, nicht im Wortlaut
- Bundesgesetz über den Datenschutz (DSG, SR 235.1), Art. 22 und 23
- EduKSX-Core: [Unterlagen für die Vorabkontrolle](https://github.com/MarkusKeller8200/EduKSX-Core/tree/main/docs/vorabkontrolle)
  (Core #244)

## Entscheide

| Datum      | Punkt                           | Entscheid                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Quelle                                                                                                                       | Status  |
| ---------- | ------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ------- |
| 19.12.2026 | DSFA bzw. Vorabkontrolle (#630) | **Vorschlag, Entscheid offen:** Für das Glossary allein ist keine Vorabkontrolle nötig. Das zentrale Glossary betreibt eine Privatperson (DSG, keine gesetzliche DSFA-Pflicht mangels hohem Risiko); setzt eine Schule es ein, trifft nach Vorschlag kein besonderer Risikofaktor zu. Die Kurz-Folgenabschätzung vor dem öffentlichen Betrieb bleibt Pflicht (Regel des Projekts). Im Plattformbetrieb mit Ident läuft die Vorabkontrolle über das Paket Ident und Rollenmodell | Abschnitt 7; Merkblätter der Datenschutzbeauftragten (V 3.1 und V 2.1, Oktober 2025); § 10 IDG, § 24 IDV; Art. 22 und 23 DSG | Im Test |
