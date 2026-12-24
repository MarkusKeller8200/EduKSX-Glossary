# Startseite auf prod: Grösse und Ladezeit (#754)

Stand 24.12.2026. Grundlage: Messung vom 19.12.2026 (#754), Code auf main, Caddyfile von prod und das Basis-Image `php:8.5-apache`.
prod selbst wurde für diesen Bericht nicht abgerufen; die Zahlen unten stammen aus einem Nachbau mit 700 erfundenen Begriffen.

## Antworten

| Nr. | Frage                                             | Antwort                                                                                                                                                                                                 | Status      |
| --- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| 1   | Warum ist die Startseite auf prod 70-mal grösser? | Sie enthält alle veröffentlichten Begriffe mit Beschreibung, damit Suche, Filter und Ansichten ohne Nachladen gehen (`PublicGlossary::list()`). Auf test gibt es nur wenige Begriffe. Kein Fehler       | 🟢 Erledigt |
| 2   | Wird komprimiert ausgeliefert?                    | HTML ja (Apache im Container, Vorgabe des Images). Beim Wechsel auf die Startseite innerhalb der Anwendung kommt JSON, und das ist **nicht** komprimiert. Caddy komprimiert nicht selbst                | 🟢 Erledigt |
| 3   | Zwischenspeicher?                                 | Startseite: nie, richtig so (Sitzung, persönliche Darstellung). Skripte und Stile unter `/build/assets` tragen einen Hash im Namen, haben aber kein `Cache-Control`: Der Browser fragt sie unnötig nach | 🟢 Erledigt |

## Messung im Nachbau

| Fall                                             | Entpackt | Übertragen |
| ------------------------------------------------ | -------- | ---------- |
| Erster Aufruf (HTML), heute                      | 673 kB   | 161 kB     |
| Wechsel in der Anwendung (JSON), heute           | 673 kB   | 673 kB     |
| Wechsel in der Anwendung (JSON), mit Massnahme 1 | 673 kB   | 161 kB     |
| Zusätzlich ohne das doppelte Suchfeld            | 564 kB   | 137 kB     |
| Zusätzlich ohne Beschreibungen                   | 369 kB   | 64 kB      |

## Massnahmen

| Nr. | Massnahme                                                | Empfehlung                                                                              | Status                        |
| --- | -------------------------------------------------------- | --------------------------------------------------------------------------------------- | ----------------------------- |
| 1   | JSON in Apache komprimieren                              | umsetzen, eine Zeile im `Dockerfile`, wirkt bei jedem Wechsel in der Anwendung          | Im Test                       |
| 2   | `/build/assets` ein Jahr zwischenspeichern (`immutable`) | umsetzen, neue Versionen haben neue Namen                                               | Im Test                       |
| 3   | Suchfeld im Browser bilden statt mitsenden               | nicht jetzt, spart nur rund 15 Prozent                                                  | 🟢 Erledigt (nicht umgesetzt) |
| 4   | Beschreibungen erst beim Öffnen laden                    | nicht jetzt: Kacheln und Tabelle brauchen sie, jedes Öffnen wartete dann auf den Server | 🟢 Erledigt (nicht umgesetzt) |

Entschieden am 24.12.2026: 1 und 2 umsetzen. Apache hängt beim Komprimieren sonst «-gzip» an den ETag, daran scheiterten
`If-Match` und `If-None-Match` der API; darum gilt `DeflateAlterETag NoChange`. Im Basis-Image nachgeprüft: JSON komprimiert mit
unverändertem ETag, 304 geht weiter, fehlende Dateien unter `/build/assets` werden nicht zwischengespeichert.

Nach dem Ausrollen auf prod sind Grösse und Zeit dort neu zu messen (Testliste #754).
