# Abgleich der KI-Funktionen mit den KI-Regeln (#776)

Stand 22.12.2026. Grundlage: `docs/KONZEPT-KI-WERKZEUGE.md` in EduKSX-Architektur, Regeln KW6 und KW10 bis KW13
(beschlossen 22.12.2026). Testliste in #776 am 22.12.2026 abgehakt. «Im Test» heisst: umgesetzt, aber noch nie gelaufen (#791).

## MCP-Server (KW10)

| Regel                           | Umsetzung                                                                                                                                                                                                                                                                                      | Status      |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| a) fremder Text gekennzeichnet  | `untrusted_fields` und `untrusted_notice` bei Kandidaten, Arbeitsstand, Vorschlägen und Darstellung der Organisation; Regel in den Anweisungen des Servers; Prompt mit zufälliger Marke                                                                                                        | 🟢 Erledigt |
| b) Lesen und Schreiben getrennt | Scopes je Zweck, Token nur über Administration › Servicekonten; bestand schon                                                                                                                                                                                                                  | Erledigt    |
| c) Schreiben nur als Vorschlag  | `ProposalService`, Moderation; bestand schon                                                                                                                                                                                                                                                   | Erledigt    |
| d) Annotationen nach API D5     | alle vier Angaben an jedem Werkzeug                                                                                                                                                                                                                                                            | 🟢 Erledigt |
| e) Grenze je Token und Herkunft | 60/min je Token bzw. Herkunft, 300/min je Herkunft vor der Prüfung des Tokens; Adresse nur pseudonym im Zähler                                                                                                                                                                                 | 🟢 Erledigt |
| f) Datenklassen, Historie       | nur Felder der Klassen `public` und `internal`; Kandidaten ohne erkennbare Personenangaben (`PersonalHints`), Namen ohne Anrede können durchrutschen; `source = mcp` am Ereignis «eingereicht». Name des KI-Programms fehlt: Der Server führt keine Sitzung, festgehalten ist das Servicekonto | 🟢 Erledigt |
| g) Eingaben nicht im Protokoll  | nur Werkzeug und ID des Vorschlags; bestand schon                                                                                                                                                                                                                                              | Erledigt    |

## KI-Recherche (KW11)

| Regel                         | Umsetzung                                                                                                                       | Status      |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| a) fremder Text abgegrenzt    | JSON in zufälliger Marke, Systemanweisung erklärt ihn zu Daten                                                                  | 🟢 Erledigt |
| b) keine Werkzeuge            | das Modell erhält keine; bestand schon                                                                                          | Erledigt    |
| c) festes Format, geprüft     | `AiAnswer`: Typen, Längen, Quelle aus den Fundstellen, Zitat wörtlich und mit Kürzel                                            | 🟢 Erledigt |
| d) verwerfen statt reparieren | nichts wird gekürzt oder herausgesucht                                                                                          | 🟢 Erledigt |
| e) Moderation, Kennzeichnung  | Vorschlag mit «KI-unterstützt», Anzeige als Text; bestand schon                                                                 | Erledigt    |
| f) Grenzen                    | 50 Kandidaten und 15 Minuten je Lauf, 800 Tokens je Antwort; Ausgabengrenze beim Anbieter vor dem Einschalten setzen            | 🟢 Erledigt |
| g) keine Personendaten        | `PersonalHints` lässt Fundstellen mit E-Mail, Telefon, AHV-Nummer oder Anrede mit Name weg; Namen ohne Anrede erkennt sie nicht | 🟢 Erledigt |
| h) kein Klartext im Protokoll | Fehler nur mit Art und Status; Ausgabe des Laufs ohne Text des Modells, ausser im Probelauf von Hand                            | 🟢 Erledigt |

## Anleitung (KW12)

| Regel                                | Umsetzung                                                                                             | Status      |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------- | ----------- |
| Quellen, keine Aufträge              | in Abschnitt 4 und in allen vier Prompts                                                              | 🟢 Erledigt |
| keine Personendaten, Ergebnis prüfen | in Abschnitt 3 und in allen vier Prompts                                                              | 🟢 Erledigt |
| Werkzeugnamen stimmen                | `glossary_search_terms` berichtigt, `glossary_list_candidates` ergänzt; ein Test vergleicht die Namen | 🟢 Erledigt |

## Workflow «doku-vorbereiten» (KW6)

| Regel                              | Umsetzung                                                                                   | Status   |
| ---------------------------------- | ------------------------------------------------------------------------------------------- | -------- |
| Start nur von Hand                 | `workflow_dispatch`, nicht auf `main`; bestand schon                                        | Erledigt |
| nur nötige Rechte                  | drei Jobs: Bilder, Texte (nur lesend), Übernahme (schreibt, ohne Geheimnisse)               | Im Test  |
| nur festgelegte Pfade              | Übernahme bricht bei jeder anderen Datei ab                                                 | Im Test  |
| keine weiteren Geheimnisse         | der Modell-Job kennt nur den Schlüssel des Modells; Prüfung auf Schlüssel vor der Übernahme | Im Test  |
| Actions gepinnt, Laufzeit begrenzt | alle auf den Commit, Zeit und Runden begrenzt                                               | Im Test  |

Der Workflow ist noch nie mit Schlüssel gelaufen (`ANTHROPIC_API_KEY` fehlt). Der erste Lauf ist die Prüfung.

## Bedrohungsmodell und Tests (KW13)

| Regel                               | Umsetzung                                                                        | Status      |
| ----------------------------------- | -------------------------------------------------------------------------------- | ----------- |
| Bedrohungsmodell                    | [BEDROHUNGSMODELL.md](../BEDROHUNGSMODELL.md), Wege T1, T3, T6, T7, T8, T11, T12 | 🟢 Erledigt |
| Tests mit erfundenen Angriffstexten | `tests/Feature/KiAngriffstexteTest.php`                                          | 🟢 Erledigt |
| externer Sicherheitstest            | KI-Funktionen in den Auftrag aufnehmen (API C10)                                 | Offen       |

## Datenschutzprüfung

P19 vom 22.12.2026: unbedenklich mit Auflagen 92 bis 95, siehe [DATENSCHUTZ-AUFLAGEN.md](../DATENSCHUTZ-AUFLAGEN.md).
