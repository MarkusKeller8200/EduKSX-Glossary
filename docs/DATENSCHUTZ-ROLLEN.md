# Datenschutz: Rollen, Auftragsbearbeiter, Auslandbekanntgaben und Löschkette (#451)

**Stand 03.12.2026 · Entscheide des Projektverantwortlichen vom 03.12.2026 eingearbeitet · keine Rechtsberatung.** Ergänzt
[DATENSCHUTZ-ENTWURF.md](DATENSCHUTZ-ENTWURF.md) (Abschnitte 1, 7, 8), [DATENSCHUTZ-VERZEICHNIS.md](DATENSCHUTZ-VERZEICHNIS.md)
(Abschnitt 3) und [LOESCHKONZEPT.md](LOESCHKONZEPT.md). Die Entscheide stehen in Abschnitt 5. Grundlage: Security-Review vom 15.11.2026, Abschnitt 4.

## 1. Rollen

| Rolle                                     | Wer                                                                                                 | Verantwortung                                                                                                                                                                                                                  |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Verantwortlicher (Plattformbetreiber)** | Markus Keller (MarKusSXCH, Einzelperson) für glossary.eduksx.ch                                     | Zweck und Mittel der Bearbeitung: öffentliches Glossary, Konten, Moderation, Statistik, Protokolle. Ansprechstelle datenschutz@eduksx.ch.                                                                                      |
| **Organisation (Schule, Gemeinde)**       | Organisationen mit eigener Darstellung im zentralen Glossary                                        | **Entschieden 03.12.2026:** Der Betreiber ist allein verantwortlich. Die Organisation verwaltet ihre Mitglieder, Einladungen und Texte im Rahmen der Nutzungsbedingungen; kein Vertrag je Schule.                              |
| **Selbst gehostete Instanz**              | Schule oder Gemeinde, die das Glossary selbst betreibt                                              | Sie ist allein verantwortlich; der Betreiber des zentralen Glossary bearbeitet keine Daten dieser Instanz. Der Abgleich (#180) überträgt nur veröffentlichte Begriffe vom zentralen Glossary zur Instanz, keine Personendaten. |
| **Auftragsbearbeiter**                    | Abschnitt 2                                                                                         | bearbeiten nur im Auftrag und nach Weisung des Betreibers; Vertrag bzw. Bedingungen der Anbieter.                                                                                                                              |
| **Eigenständig Verantwortliche**          | Microsoft (Anmeldung), Edulog (sobald angeschlossen), GitHub (Issues, die Personen selbst eröffnen) | bearbeiten Daten nach eigenen Bedingungen; das Glossary empfängt nur die für die Anmeldung nötigen Attribute.                                                                                                                  |

## 2. Auftragsbearbeiter und weitere Empfänger

| Anbieter                                  | Zweck                                                                                              | Personendaten                                                                | Ort                               | Grundlage                                                                                                                                                                                            |
| ----------------------------------------- | -------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Infomaniak – Server (prod-01, test-01)    | Betrieb von Anwendung, Datenbank, Protokollen                                                      | alle Daten der Anwendung                                                     | Schweiz                           | Vereinbarung über die Verarbeitung personenbezogener Daten (DPA) als Teil der ANB, auf Markus Keller ausgestellt; Besondere Bedingungen Cloud-Server – Fassungen vom 03.12.2026 auf dem privaten NAS |
| Infomaniak Swiss Backup                   | Sicherungen (Litestream laufend auf test, restic/Backrest), Löschregister                          | alle Daten, verschlüsselt                                                    | Schweiz                           | DPA wie oben, Besondere Bedingungen Swiss Backup (03.12.2026)                                                                                                                                        |
| Infomaniak Mail-Service                   | Bestätigungen, Hinweise, Einladungen                                                               | E-Mail-Adresse, Name, Inhalt der Systemmails                                 | Schweiz                           | DPA wie oben                                                                                                                                                                                         |
| Hostinger (dev, glossary-dev.markussx.ch) | Entwicklungsumgebung                                                                               | keine echten Personendaten (nur Testdaten bzw. anonymisierte Kopien, DB B12) | Rechenzentrum gemäss Vertrag (EU) | keine Bekanntgabe, solange B12 eingehalten ist (siehe Abschnitt 5, Punkt 6)                                                                                                                          |
| Cloudflare                                | nur DNS – geprüft 03.12.2026: `/cdn-cgi/trace` liefert die 404-Seite des Glossary, also kein Proxy | keine                                                                        | –                                 | keine Bekanntgabe; bei späterem Proxy-Betrieb neu beurteilen                                                                                                                                         |
| GitHub (GitHub Pages)                     | öffentliche statische Lesefassung                                                                  | keine (nur veröffentlichte Begriffe); Besuchsprotokolle bei GitHub           | USA                               | keine Bekanntgabe durch das Glossary                                                                                                                                                                 |
| GitHub (Versionsabfrage)                  | Hinweis auf neue Version                                                                           | keine                                                                        | USA                               | entfällt                                                                                                                                                                                             |
| Browser-Stores (Chrome, Edge, Firefox)    | Verteilung der Erweiterung                                                                         | keine durch das Glossary; Installationsdaten bei den Stores                  | USA                               | entfällt                                                                                                                                                                                             |

Die DPA sieht vor: Unterauftragsverarbeiter nur nach Ankündigung mit 30 Tagen Einspruchsfrist (Art. 5), Löschung
der Daten spätestens 30 Tage nach Vertragsende (Art. 7). Die Fassungen liegen nur auf dem privaten NAS (wie im
Betriebs-Repo, Entscheid C3), nicht im öffentlichen Repository.

## 3. Auslandbekanntgaben

| Empfänger            | Wann                                                               | Land                                     | Absicherung (DSG Art. 16/17)                                                                                                                                                                                        |
| -------------------- | ------------------------------------------------------------------ | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Microsoft (Entra ID) | nur, wenn eine Person die Anmeldung mit Microsoft freiwillig wählt | Schweiz/EU, je nach Mandant; USA möglich | **Entschieden 03.12.2026:** freiwillige Wahl der Person; Microsoft ist eigenständig verantwortlich (eigene Datenschutzhinweise, Swiss-U.S. Data Privacy Framework); die Anmeldung mit Passwort bleibt immer möglich |
| GitHub               | nur Issues, die Personen selbst auf GitHub eröffnen                | USA                                      | eigene Verantwortung der Person und von GitHub; das Glossary übermittelt nichts                                                                                                                                     |

Alles Übrige bleibt in der Schweiz. Keine Bekanntgabe an Dritte zu Werbezwecken, kein Verkauf.

## 4. Löschkette: Konto gelöscht

Was geschieht wo, wenn ein Konto gelöscht wird (vorläufig sofort, endgültig nach [30 Tagen] bzw. sofort auf Antrag):

| Ort                                             | Was mit den Daten der Person geschieht                                                        | Frist / Nachweis                                                                                                           |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Konto, Sitzungen, Tokens, Verknüpfungen         | Anmeldung gesperrt, Sitzungen und Tokens beendet; endgültig gelöscht                          | sofort bzw. [30 Tage], `AccountManager::delete`, `glossary:loeschfristen`, Löschregister                                   |
| Meine Darstellung, Mitgliedschaften             | gelöscht                                                                                      | mit dem Konto (`Journal::forget`)                                                                                          |
| Revisionen der Begriffe                         | Bezeichnung → «Gelöschtes Konto», Bezug entfernt; Inhalte bleiben (fachlich, CC BY 4.0)       | mit dem Konto (DEC-020)                                                                                                    |
| Vorschläge, Kandidaten, Bewerbungen             | ohne Personenbezug weitergeführt bzw. gelöscht (Bewerbungen sofort)                           | mit dem Konto                                                                                                              |
| Änderungs- und Audit-Protokoll                  | Bezug und Bezeichnung entfernt (`DataChanges::forget`); Audit-Eintrag zur Löschung nur mit ID | mit dem Konto; Audit [5 Jahre]                                                                                             |
| Mail-Protokoll, fehlgeschlagene Mails           | Adresse nur maskiert; fehlgeschlagene Aufträge enthalten die Mail                             | 90 bzw. 30 Tage                                                                                                            |
| Server-Logs                                     | IP-Adresse und Aufrufe                                                                        | 14 Tage (Docker-Rotation, zentrale Protokolle)                                                                             |
| Sicherung vor Update (`docker/entrypoint.sh`)   | enthält das Konto bis zum Überschreiben                                                       | die letzten 10 Sicherungen                                                                                                 |
| Litestream (laufende Replikation, Swiss Backup) | enthält das Konto in älteren Ständen (nur test-01)                                            | 7 Tage (`retention: 168h` in `stacks/test/glossary/litestream.yml`, MarKusSX-Operation; bestätigt 03.12.2026)              |
| restic/Backrest (ausser Haus, Swiss Backup)     | enthält das Konto in älteren Ständen                                                          | 30 Tage (Plan des Glossary, #207)                                                                                          |
| Vollständige Dumps (Download)                   | ausserhalb des Servers                                                                        | spätestens 30 Tage, Verantwortung der herunterladenden Person (#268)                                                       |
| dev und test                                    | nur Testdaten bzw. anonymisierte Kopien (B12) – keine echten Konten                           | Kopien mit echten Daten (`dump-*.zip`, `dev-app-key`) auf dev, prod-01 und dem Arbeitsplatz löschen (Abschnitt 5, Punkt 6) |
| Wiederherstellung einer Sicherung               | vor dem Start wird das Löschregister angewendet; gelöschte Konten bleiben gelöscht            | `LOESCHKONZEPT.md` «Nach einer Wiederherstellung»                                                                          |

Damit ist ein gelöschtes Konto spätestens nach **[30 Tagen] + 30 Tagen** (endgültige Löschung plus Ablauf der
Sicherungen ausser Haus) aus allen Systemen verschwunden, die der Betreiber kontrolliert – ausgenommen heruntergeladene
Dumps.

## 5. Entscheide und Stand (03.12.2026)

| Nr. | Punkt                   | Entscheid / Stand                                                                                          |
| --- | ----------------------- | ---------------------------------------------------------------------------------------------------------- |
| 1   | AVV mit Infomaniak      | DPA als Teil der ANB vorhanden; ANB, DPA, Cloud-Server und Swiss Backup (Fassungen 03.12.2026) auf dem NAS |
| 2   | Cloudflare              | nur DNS, kein Proxy (geprüft)                                                                              |
| 3   | Microsoft               | freiwillige Wahl, Microsoft eigenständig verantwortlich                                                    |
| 4   | Organisationen          | Betreiber allein verantwortlich                                                                            |
| 5   | Litestream              | 7 Tage (so eingestellt, nur test-01)                                                                       |
| 6   | Kopien mit echten Daten | löscht der Projektverantwortliche (Befehle erhalten) – danach hier vermerken                               |

Danach: Freigabecheck in DATENSCHUTZ-ENTWURF.md §12 und rechtliche Prüfung (#66, #278).
