# Datenschutz: Rollen, Auftragsbearbeiter, Auslandbekanntgaben und Löschkette (#451)

**Entwurf vom 02.12.2026 · zur Durchsicht durch den Projektverantwortlichen · keine Rechtsberatung.** Ergänzt
[DATENSCHUTZ-ENTWURF.md](DATENSCHUTZ-ENTWURF.md) (Abschnitte 1, 7, 8), [DATENSCHUTZ-VERZEICHNIS.md](DATENSCHUTZ-VERZEICHNIS.md)
(Abschnitt 3) und [LOESCHKONZEPT.md](LOESCHKONZEPT.md). Punkte mit **ZU PRÜFEN** sind Annahmen aus Code und Doku, die
gegen Verträge oder den tatsächlichen Betrieb zu bestätigen sind. Grundlage: Security-Review vom 15.11.2026, Abschnitt 4.

## 1. Rollen

| Rolle                                     | Wer                                                                                                 | Verantwortung                                                                                                                                                                                                                                                                                                         |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Verantwortlicher (Plattformbetreiber)** | Markus Keller (MarKusSXCH, Einzelperson) für glossary.eduksx.ch                                     | Zweck und Mittel der Bearbeitung: öffentliches Glossary, Konten, Moderation, Statistik, Protokolle. Ansprechstelle datenschutz@eduksx.ch.                                                                                                                                                                             |
| **Organisation (Schule, Gemeinde)**       | Organisationen mit eigener Darstellung im zentralen Glossary                                        | **ZU PRÜFEN:** Vorschlag – die Organisation ist für die Daten ihrer Mitglieder in ihrer Darstellung (Einladungen, Mitgliedschaften, eigene Texte) gemeinsam mit dem Betreiber verantwortlich; Betreiber stellt nur die Technik. Alternative: Betreiber als Auftragsbearbeiter der Schule (braucht Vertrag je Schule). |
| **Selbst gehostete Instanz**              | Schule oder Gemeinde, die das Glossary selbst betreibt                                              | Sie ist allein verantwortlich; der Betreiber des zentralen Glossary bearbeitet keine Daten dieser Instanz. Der Abgleich (#180) überträgt nur veröffentlichte Begriffe vom zentralen Glossary zur Instanz, keine Personendaten.                                                                                        |
| **Auftragsbearbeiter**                    | Abschnitt 2                                                                                         | bearbeiten nur im Auftrag und nach Weisung des Betreibers; Vertrag bzw. Bedingungen der Anbieter.                                                                                                                                                                                                                     |
| **Eigenständig Verantwortliche**          | Microsoft (Anmeldung), Edulog (sobald angeschlossen), GitHub (Issues, die Personen selbst eröffnen) | bearbeiten Daten nach eigenen Bedingungen; das Glossary empfängt nur die für die Anmeldung nötigen Attribute.                                                                                                                                                                                                         |

## 2. Auftragsbearbeiter und weitere Empfänger

| Anbieter                                  | Zweck                                                                     | Personendaten                                                                    | Ort                               | Grundlage                                                                                           |
| ----------------------------------------- | ------------------------------------------------------------------------- | -------------------------------------------------------------------------------- | --------------------------------- | --------------------------------------------------------------------------------------------------- |
| Infomaniak – Server (prod-01, test-01)    | Betrieb von Anwendung, Datenbank, Protokollen                             | alle Daten der Anwendung                                                         | Schweiz                           | Auftragsbearbeitung nach AGB/AVV von Infomaniak – **ZU PRÜFEN:** AVV abgeschlossen und abgelegt     |
| Infomaniak Swiss Backup                   | Sicherungen (Litestream laufend, restic/Backrest), Löschregister          | alle Daten, verschlüsselt                                                        | Schweiz                           | wie oben                                                                                            |
| Infomaniak Mail-Service                   | Bestätigungen, Hinweise, Einladungen                                      | E-Mail-Adresse, Name, Inhalt der Systemmails                                     | Schweiz                           | wie oben                                                                                            |
| Hostinger (dev, glossary-dev.markussx.ch) | Entwicklungsumgebung                                                      | **keine echten Personendaten** (nur Testdaten bzw. anonymisierte Kopien, DB B12) | **ZU PRÜFEN:** Rechenzentrum (EU) | keine Bekanntgabe, solange B12 eingehalten ist – **offen:** Kopien mit echten Daten auf dev löschen |
| Cloudflare                                | DNS; **ZU PRÜFEN:** Proxy/WAF (KONZEPT-HOSTING) oder nur DNS (Entwurf §7) | bei Proxy: IP-Adresse, aufgerufene Adresse, Kopfzeilen jedes Aufrufs             | weltweit, Sitz USA                | bei Proxy Auftragsbearbeitung (DPA von Cloudflare) und Auslandbekanntgabe (Abschnitt 3)             |
| GitHub (GitHub Pages)                     | öffentliche statische Lesefassung                                         | keine (nur veröffentlichte Begriffe); Besuchsprotokolle bei GitHub               | USA                               | keine Bekanntgabe durch das Glossary                                                                |
| GitHub (Versionsabfrage)                  | Hinweis auf neue Version                                                  | keine                                                                            | USA                               | entfällt                                                                                            |
| Browser-Stores (Chrome, Edge, Firefox)    | Verteilung der Erweiterung                                                | keine durch das Glossary; Installationsdaten bei den Stores                      | USA                               | entfällt                                                                                            |

**So prüfen, ob Cloudflare als Proxy läuft:** `https://glossary.eduksx.ch/cdn-cgi/trace` aufrufen. Antwortet die Seite mit
Zeilen wie `fl=…`, `colo=…`, läuft der Verkehr über Cloudflare (Proxy); dann sind Entwurf §7 und das Verzeichnis
anzupassen.

## 3. Auslandbekanntgaben

| Empfänger            | Wann                                                    | Land                                     | Absicherung (DSG Art. 16/17)                                                                                                                    |
| -------------------- | ------------------------------------------------------- | ---------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------- |
| Microsoft (Entra ID) | nur, wenn eine Person die Anmeldung mit Microsoft nutzt | Schweiz/EU, je nach Mandant; USA möglich | **ZU PRÜFEN:** Zertifizierung von Microsoft unter dem Swiss-U.S. Data Privacy Framework bzw. Standardvertragsklauseln; Anstoss durch die Person |
| Cloudflare           | nur bei Proxy-Betrieb (Abschnitt 2)                     | USA und weltweit                         | **ZU PRÜFEN:** DPF-Zertifizierung bzw. Standardvertragsklauseln im DPA von Cloudflare                                                           |
| GitHub               | nur Issues, die Personen selbst auf GitHub eröffnen     | USA                                      | eigene Verantwortung der Person und von GitHub; das Glossary übermittelt nichts                                                                 |

Alles Übrige bleibt in der Schweiz. Keine Bekanntgabe an Dritte zu Werbezwecken, kein Verkauf.

## 4. Löschkette: Konto gelöscht

Was geschieht wo, wenn ein Konto gelöscht wird (vorläufig sofort, endgültig nach [30 Tagen] bzw. sofort auf Antrag):

| Ort                                             | Was mit den Daten der Person geschieht                                                        | Frist / Nachweis                                                                                            |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Konto, Sitzungen, Tokens, Verknüpfungen         | Anmeldung gesperrt, Sitzungen und Tokens beendet; endgültig gelöscht                          | sofort bzw. [30 Tage], `AccountManager::delete`, `glossary:loeschfristen`, Löschregister                    |
| Meine Darstellung, Mitgliedschaften             | gelöscht                                                                                      | mit dem Konto (`Journal::forget`)                                                                           |
| Revisionen der Begriffe                         | Bezeichnung → «Gelöschtes Konto», Bezug entfernt; Inhalte bleiben (fachlich, CC BY 4.0)       | mit dem Konto (DEC-020)                                                                                     |
| Vorschläge, Kandidaten, Bewerbungen             | ohne Personenbezug weitergeführt bzw. gelöscht (Bewerbungen sofort)                           | mit dem Konto                                                                                               |
| Änderungs- und Audit-Protokoll                  | Bezug und Bezeichnung entfernt (`DataChanges::forget`); Audit-Eintrag zur Löschung nur mit ID | mit dem Konto; Audit [5 Jahre]                                                                              |
| Mail-Protokoll, fehlgeschlagene Mails           | Adresse nur maskiert; fehlgeschlagene Aufträge enthalten die Mail                             | 90 bzw. 30 Tage                                                                                             |
| Server-Logs                                     | IP-Adresse und Aufrufe                                                                        | 14 Tage (Docker-Rotation, zentrale Protokolle)                                                              |
| Sicherung vor Update (`docker/entrypoint.sh`)   | enthält das Konto bis zum Überschreiben                                                       | die letzten 10 Sicherungen                                                                                  |
| Litestream (laufende Replikation, Swiss Backup) | enthält das Konto in älteren Ständen                                                          | **ZU PRÜFEN:** Aufbewahrung der Replik (`retention`) in `litestream.yml` des Stacks (Ops); Vorschlag 7 Tage |
| restic/Backrest (ausser Haus, Swiss Backup)     | enthält das Konto in älteren Ständen                                                          | 30 Tage (Plan des Glossary, #207)                                                                           |
| Vollständige Dumps (Download)                   | ausserhalb des Servers                                                                        | spätestens 30 Tage, Verantwortung der herunterladenden Person (#268)                                        |
| dev und test                                    | nur Testdaten bzw. anonymisierte Kopien (B12) – keine echten Konten                           | **offen:** Kopien mit echten Daten auf dev löschen (Übergabe)                                               |
| Wiederherstellung einer Sicherung               | vor dem Start wird das Löschregister angewendet; gelöschte Konten bleiben gelöscht            | `LOESCHKONZEPT.md` «Nach einer Wiederherstellung»                                                           |

Damit ist ein gelöschtes Konto spätestens nach **[30 Tagen] + 30 Tagen** (endgültige Löschung plus Ablauf der
Sicherungen ausser Haus) aus allen Systemen verschwunden, die der Betreiber kontrolliert – ausgenommen heruntergeladene
Dumps.

## 5. Offene Punkte für den Projektverantwortlichen

1. AVV mit Infomaniak (Server, Swiss Backup, Mail) bestätigen und ablegen.
2. Cloudflare: Proxy oder nur DNS? (Prüfung oben) – danach Entwurf §7 und Verzeichnis anpassen.
3. Microsoft: Grundlage der Auslandbekanntgabe bestätigen (DPF/Standardvertragsklauseln).
4. Organisationen: gemeinsame Verantwortung oder Auftragsbearbeitung (Abschnitt 1).
5. Litestream-Aufbewahrung im Stack festlegen bzw. nachweisen (Ops).
6. dev: Kopien mit echten Daten löschen, dev auf Testdaten zurücksetzen.
7. Danach: Freigabecheck in DATENSCHUTZ-ENTWURF.md §12 und rechtliche Prüfung (#66, #278).
