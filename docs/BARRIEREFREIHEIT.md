# Barrierefreiheit – Prüfprotokoll (WCAG 2.1 AA)

Stand 08.11.2026 (#139, Release 0.8.0). Prüfung am Code und mit den automatischen Tests (Kontrast:
`tests/Unit/ContrastTest.php`); eine Prüfung mit Bildschirmleser und Tastatur im Browser steht noch aus und wird
hier nachgetragen.

## Geprüfte Seiten

Startseite, Begriff, Vorschlag einreichen, Meine Vorschläge, Mein Konto, Anmelden/Registrieren, Hilfe;
Administration: Begriffe, Vorschläge, Listen, Benutzer, Servicekonten, Einstellungen.

## Befunde und Behebung

| Kriterium                  | Befund                                                                                         | Behebung                                                                                                                               |
| -------------------------- | ---------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| 2.1.1 Tastatur             | Bestätigungen über `window.confirm` (10 Stellen), Fokus nicht steuerbar                        | Dialog `components/confirm-dialog.tsx` mit `AlertDialog` aus `@eduksx/ui` (Fokus zuerst auf «Abbrechen», Escape, `role="alertdialog"`) |
| 4.1.2 Name, Rolle, Wert    | Umschalter Ansicht/Farbschema nur mit Text bzw. gleichem Symbol                                | Symbol-Knöpfe mit `aria-label`, `aria-pressed`, Tooltip (#142)                                                                         |
| 4.1.3 Statusmeldungen      | Meldungen nach Aktionen auf der Website nicht überall sichtbar                                 | Meldung einheitlich oben mit `role="status"` (Layout Website)                                                                          |
| 1.3.1 Info und Beziehungen | Filter-Labels ohne Zustand für Bildschirmleser                                                 | `aria-pressed` und Gruppenname (#145)                                                                                                  |
| 1.4.10 Reflow              | Vergleichstabellen (Zusammenführen, Vorschlag prüfen) verlieren beim Scrollen die erste Spalte | erste Spalte fixiert                                                                                                                   |
| 1.4.3 Kontrast             | Labels, Status, CI-Farben hell/dunkel                                                          | Test `ContrastTest` (AA), Druckfarben dunkler                                                                                          |
| 2.4.3 Fokusreihenfolge     | Kopfzeile Website/Administration verschieden                                                   | einheitliche Kopfzeile (#146)                                                                                                          |

## Endtest im Browser (#683)

Prüfstufe 2 nach KONZEPT-QUALITAET §4a: Workflow `endtest` (nur von Hand), Skript `scripts/endtest.mjs`. Er läuft
gegen die Testinstanz mit erfundenen Daten und den Testkonten, öffnet die Hauptabläufe aus
`tests/endtest/ablaeufe.json` je Desktop und Mobil und prüft jede Seite mit axe-core (WCAG 2.1 A und AA). Die Abläufe
lesen nur und senden kein Formular ab.

| Ablauf                                   | Rolle          | Status  |
| ---------------------------------------- | -------------- | ------- |
| Begriff suchen und öffnen                | ohne Anmeldung | Im Test |
| Text prüfen                              | ohne Anmeldung | Im Test |
| Versionen, Hilfe, Angaben für Entwickler | ohne Anmeldung | Im Test |
| Anmelden und Registrieren                | ohne Anmeldung | Im Test |
| Konto und Vorschläge                     | Benutzer:in    | Im Test |
| Begriffe und Vorschläge moderieren       | Moderator:in   | Im Test |
| Benutzer und Einstellungen               | Admin          | Im Test |

- **Wann:** nach einer Vorabversion auf test und vor jedem Release. Ein Fehler hält das Release an.
- **Rot bei:** Seite nicht erreichbar oder zur Anmeldung umgeleitet, Fehler im Browser, neuer axe-Fund der Schwere
  «serious» oder «critical», fehlendes Secret `DOKU_LOGIN_TOKEN`.
- **Bekannte Funde:** `tests/endtest/axe-bekannt.json`; neu schreiben mit `node scripts/endtest.mjs --axe-bekannt`.
  Jeder Eintrag dort ist eine offene Aufgabe.
- **Noch nicht enthalten:** Abläufe, die etwas speichern (Vorschlag einreichen, Begriff bearbeiten), und die Prüfung
  mit Bildschirmleser. Status: Offen.

## Offen

- Prüfung mit NVDA/VoiceOver und nur Tastatur im Browser (Ergebnis hier nachtragen).
- Tabellen-Splitter: Bedienung mit Pfeiltasten vorhanden; Ansage der Breite prüfen.
