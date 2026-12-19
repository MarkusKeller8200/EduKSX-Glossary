# Datenschutzerklärung EduKSX-Glossary

**Version:** 1.1 · **Gültig ab:** 04.12.2026

## 1. Verantwortliche Stelle

Markus Keller (MarKusSXCH, Einzelperson, ohne Handelsregistereintrag), Ohrenberg 13, 8465 Rudolfingen, Schweiz. Datenschutzanliegen: datenschutz@eduksx.ch, allgemeiner Kontakt: info@eduksx.ch. EduKSX-Glossary wird unter der Marke MarKusSXCH angeboten. Der Betreiber ist auch für die Daten von Organisationen (Schulen, Gemeinden) mit eigener Darstellung im zentralen Glossary verantwortlich; die Organisation verwaltet ihre Mitglieder im Rahmen der Nutzungsbedingungen. Auftragsbearbeiter sind vertraglich gebunden (Abschnitt 7). Selbst gehostete Instanzen haben ihre eigenen Betreiber (siehe deren Impressum); mit ihnen tauscht das zentrale Glossary keine Personendaten aus. Massgebend ist das Bundesgesetz über den Datenschutz (DSG); Aussagen zur EU-DSGVO gelten nur, soweit diese im Einzelfall anwendbar ist.

## 2. Zweck und Grundsatz

EduKSX-Glossary ist eine öffentlich lesbare Begriffssammlung für das Umfeld von Volksschulen, Schulgemeinden und Gemeinden. Das Lesen der veröffentlichten Begriffe und die Nutzung der öffentlichen GET-API sind ohne Konto möglich. Beim Abruf fallen technisch dennoch Verbindungsdaten an. Zusätzliche personenbezogene Daten entstehen durch Konten, Vorschläge, Anmeldedienste, Supportkontakte und sicherheitsrelevante Verarbeitung. Wir beschränken die Bearbeitung auf erforderliche Zwecke und schützen interne Daten vor der öffentlichen Veröffentlichung.

## 3. Bearbeitete Personendaten

### a) Website und öffentliche API

Bei Zugriffen können IP-Adresse, Zeitpunkt, angefragte URL, Browser-/Client-Kennung sowie technische Sicherheitsmerkmale verarbeitet werden. Zweck sind Auslieferung, Fehlerdiagnose, Sicherheit und Missbrauchsschutz beziehungsweise Rate-Limiting. **Frist für Serverlogs: 14 Tage**, auch in der zentralen Protokollierung des Betriebs. Es sind keine Werbe- oder Nutzungsanalyse-Tracker vorgesehen. Findet eine Suche keinen Begriff, wird der Suchtext ohne Bezug zu einer Person oder IP-Adresse mit einem Zähler gespeichert, damit die Redaktion fehlende Begriffe ergänzen kann (Löschung 90 Tage nach der letzten gleichen Suche). Für eine **Statistik** zählen wir pro Tag, wie oft Begriffe aufgerufen oder aus der Browser-Erweiterung bzw. einer Einbindung geöffnet werden, wie oft der Index geladen wird und wie oft Schnittstellen genutzt werden – getrennt nach Kanal, bei Einbindungen mit der Domain der einbindenden Webseite. Gespeichert werden nur diese Zähler: keine Cookies, keine IP-Adressen, keine Browser-Kennung und keine Wiedererkennung; Löschung nach 25 Monaten. Über den **MCP-Server** (`/mcp`, für KI-Assistenten) gilt dasselbe wie für die öffentliche API; Texte, die ein Assistent zum Erklären von Abkürzungen schickt, werden nur im Arbeitsspeicher verarbeitet und weder gespeichert noch protokolliert. Meldet jemand aus der Browser-Erweiterung oder einer Einbindung einen fehlenden Begriff, speichern wir nur das Wort, einen freiwilligen Kommentar und die Adresse der Seite ohne Abfrage; die IP-Adresse wird nicht gespeichert (nur gekürzt und verschlüsselt im Zwischenspeicher für die Begrenzung der Anfragen). Die Anwendung läuft auf Servern von Infomaniak in der Schweiz; Cloudflare wird nur für die Namensauflösung (DNS) genutzt, Zugriffe laufen nicht über Cloudflare.

### b) Persönliche Benutzerkonten

- Bei lokaler Anmeldung: Vorname, Nachname, verifizierte E-Mail und Passwort nur als sicherer Hash.
- Hinweis-Mails nach sicherheitsrelevanten Änderungen (Passwort, zweiter Faktor, Wiederherstellungscodes, E-Mail-Adresse) an die Adresse des Kontos.
- Freiwillig: Community-Name, Funktion, Art der Einrichtung (mit Merkmal «Einheitsgemeinde» bei Schulen), Name der Schule, Gemeinde, Organisation oder Behörde.
- Sicherheit und Betrieb: Rollen, Kontostatus, E-Mail-Bestätigung, Datum der letzten Anmeldung, MFA-Status, verschlüsselte TOTP-Geheimnisse und nur gehashte Wiederherstellungscodes.
- Externe Anmeldedienste: Anbieter, Ausstellerkennung und stabile pseudonyme beziehungsweise technische Benutzerkennung; weitere Attribute nur soweit erforderlich.
- Änderung der E-Mail-Adresse: Bestätigungslink an die neue Adresse (60 Minuten), Hinweis an die bisherige Adresse; die neue Adresse steht bis zur Bestätigung nur verschlüsselt im Link und wird nicht gespeichert.
- Zurücksetzen des zweiten Faktors per Link (nur Konten ohne erhöhte Rechte) bzw. durch Administration oder Organisations-Admin; das Konto erhält jeweils eine Mail.
- **Verlauf** von Konto und Organisation: wer wann was geändert hat (auch Änderungen durch Administration und Organisations-Admins). Sichtbar für die Person selbst, für Organisations-Admins (nur Verlauf der Organisation) und die Administration. Personenbezogene Werte erscheinen dort nur als «geändert», Geheimnisse nie. Aufbewahrung wie Rollen- und Sicherheits-Audits.
- Dokumentation der **Kenntnisnahme** dieser Erklärung: Version und Zeitpunkt. Zweckgebundene **Einwilligungen** werden gesondert protokolliert, wenn sie erforderlich sind.

- Persönliche Darstellung von Begriffen («Meine Darstellung», freiwillig, als Mitglied einer Organisation): eigene Abkürzung, Bezeichnung, Beschreibungen und Schreibweisen. Nur für die Person selbst sichtbar, wenn sie angemeldet ist; Organisations-Admins sehen die Werte zur Freigabe. Nie veröffentlicht, nicht über die API oder Exporte weitergegeben, mit dem Konto gelöscht.
- Organisation (freiwillig): Mitgliedschaft, Rolle in der Organisation, Status, Einladungen (E-Mail, eingeladen von, Ablauf nach 14 Tagen). Organisations-Admins sehen Name und E-Mail der Mitglieder ihrer Organisation; die Administration sieht Organisationen mit Mitgliedern, Einladungen und Servicekonten (ohne Token).
- News (freiwillig, keine Werbung): Einwilligung ja/nein mit Zeitpunkt der Antwort; jederzeit unter «Mein Konto» widerrufbar, mit dem Konto gelöscht.
- Änderungen an Begriffen: Zeitpunkt, Art der Änderung, alte und neue Werte, Rolle sowie Community-Name (sonst Name) als Text zum Zeitpunkt der Änderung; nur für Redaktion und Administration. Bei Kontolöschung wird der Name durch «Gelöschtes Konto» ersetzt und der Bezug zum Konto entfernt; die fachliche Änderung bleibt nachvollziehbar.

Der Community-Name kann bei öffentlich zugeschriebenen Beiträgen sichtbar sein. Vorname, Nachname, E-Mail, Funktion und Einrichtung sind nicht Teil öffentlicher API- oder Glossary-Ausgaben. Zugriff auf interne Kontodaten erhalten nur hierfür berechtigte Personen.

### c) Vorschläge und Moderation

Gespeichert werden eingereichter Inhalt, betroffener Begriff, Zeitpunkt, Bearbeitungsstatus, notwendige Kommentare/Prüfvermerke und interne Zuordnung des Kontos. Freigegebene **Fachinhalte** können Teil des öffentlichen Glossary werden und der dafür beschlossenen Datenlizenz CC BY 4.0 unterliegen. Interne Identitätsangaben und Moderationsinformationen werden nicht mit veröffentlicht. Inhalte mit personenbezogenen Informationen werden vor Veröffentlichung geprüft und erforderlichenfalls bereinigt.

### d) Technische Servicekonten

Für automatisierte schreibende Integrationen speichern wir Bezeichnung, Zweck, zuständige Person, zugewiesene Rechte, Token-Hashes, Ablauf- und Widerrufsdaten sowie notwendige Zugriffs- und Sicherheitsprotokolle. Die öffentliche Lese-API erfordert kein Servicekonto.

### e) Melden von Begriffen aus Erweiterung und Einbindung

Wer in der Browsererweiterung «An EduKSX-Glossary senden» wählt oder bei einer Erklärung «Erklärung falsch?» meldet, überträgt das markierte Wort, optional einen Kommentar und die Adresse der Seite, auf der gemeldet wurde. Vor dem Senden erscheint ein Hinweis. Ohne Anmeldung wird keine Person gespeichert; für die Begrenzung der Meldungen wird die IP-Adresse nur gekürzt und gehasht kurzzeitig zwischengespeichert, nie dauerhaft. Angemeldete Meldungen sind dem Konto zugeordnet. Das Wort und ein Zähler bleiben als Kandidat für die Redaktion erhalten.

### f) Statistik ohne Personenbezug

Für die Statistik zählen wir pro Tag, wie oft Begriffe, die Suche, die API, die Browsererweiterung, die Einbindung und der MCP-Server genutzt werden. Gespeichert werden nur Tag, Kanal, Art, Gegenstand (z. B. Begriff, bei der Einbindung die Domain der Website) und Anzahl – keine IP-Adressen, keine Cookies, keine Kennung von Browser oder Person. Eine Wiedererkennung von Besuchenden ist damit nicht möglich. Die Zähler werden nach 25 Monaten gelöscht.

### g) KI-Assistenten (MCP-Server)

Ist der MCP-Server eingeschaltet, können KI-Assistenten unter `/mcp` veröffentlichte Begriffe abfragen. Es gelten die Angaben zu Verbindungsdaten (Abschnitt 3 a); die Eingaben der Assistenten werden nicht gespeichert, gezählt wird nur der Name des Werkzeugs.

## 4. Cookies und lokale Speicherung

Wir verwenden nur technisch notwendige Cookies und speichern vom Besucher selbst gewählte Einstellungen im Browser. Es sind keine Drittanbieter-Cookies zu Werbe- oder Trackingzwecken und keine Nutzungsanalyse vorgesehen. Deshalb zeigt die Website beim ersten Besuch einen Hinweis (keine Einwilligung); kommen später nicht notwendige Cookies dazu, wird daraus eine Einwilligung mit Ablehnen-Möglichkeit.

| Name                             | Art                    | Zweck                                                                                                                                                                                                                                                                                      | Dauer                                                                                              | Anbieter   |
| -------------------------------- | ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- | ---------- |
| `__Host-eduksx-glossary-session` | Cookie, notwendig      | Sitzung (Anmeldung, Formulare); Präfix `__Host-`: nur über HTTPS, nur für diese Adresse                                                                                                                                                                                                    | bis zum Schliessen bzw. 120 Minuten ohne Anfrage (Administration 30 Minuten), höchstens 12 Stunden | Glossary   |
| `XSRF-TOKEN`                     | Cookie, notwendig      | Schutz gegen gefälschte Formulare                                                                                                                                                                                                                                                          | wie die Sitzung                                                                                    | Glossary   |
| `eduksx:farbschema`              | Browser (localStorage) | Einstellung hell/dunkel/System                                                                                                                                                                                                                                                             | bis zum Löschen im Browser                                                                         | Glossary   |
| `eduksx:ansicht`                 | Browser (localStorage) | Ansicht Mobil/Darstellungsoptimiert/Breit/Voll                                                                                                                                                                                                                                             | bis zum Löschen im Browser                                                                         | Glossary   |
| `cookie-notice`                  | Browser (localStorage) | Hinweis zu Cookies gelesen (mit Fassung)                                                                                                                                                                                                                                                   | bis zum Löschen im Browser                                                                         | Glossary   |
| `glossary.ansicht`               | Browser (localStorage) | gewählte Ansicht der Begriffe (Balken, Tabelle, Kacheln)                                                                                                                                                                                                                                   | bis zum Löschen im Browser                                                                         | Glossary   |
| `glossary.details`               | Browser (localStorage) | Schalter «Mehr Details» in der Liste                                                                                                                                                                                                                                                       | bis zum Löschen im Browser                                                                         | Glossary   |
| `glossary.grid.…`                | Browser (localStorage) | Spaltenbreiten und Sortierung von Tabellen                                                                                                                                                                                                                                                 | bis zum Löschen im Browser                                                                         | Glossary   |
| `glossary.app-hinweis`           | Browser (localStorage) | Hinweis «App installieren» geschlossen; der Service Worker speichert keine Inhalte zwischen                                                                                                                                                                                                | bis zum Löschen im Browser                                                                         | Glossary   |
| `glossary.version`               | Browser (localStorage) | zuletzt gesehener Stand der Anwendung für den Hinweis nach einem Update                                                                                                                                                                                                                    | bis zum Löschen im Browser                                                                         | Glossary   |
| Turnstile                        | Cookie/Speicher        | Schutz der Registrierung, nur auf `/registrieren`, **nur falls eingeschaltet** (`EDUKSX_SPAM_PROVIDER=turnstile`, Freigabe je Instanz; derzeit nicht eingesetzt). Vorgabe ist ein Schutz ohne externen Dienst: ein verstecktes Feld und eine Zeitprüfung, ohne Cookie und ohne Speicherung | gemäss Cloudflare                                                                                  | Cloudflare |

Die Lesefassung auf GitHub Pages setzt selbst keine Cookies.

**Browsererweiterung und Einbindung:** Die Browsererweiterung und das Script zur Einbindung laden nur den öffentlichen Index der Begriffe (`/api/v1/index`, höchstens täglich) und suchen im Browser. Inhalte der besuchten Seiten, besuchte Adressen oder Kennungen werden nicht an das Glossary übertragen – ausser beim ausdrücklichen Melden eines Begriffs (Abschnitt 3 e); die Erweiterung speichert ihre Einstellungen und den Index im Browser (`chrome.storage`). Beim Abruf des Index fallen wie bei jedem Zugriff Verbindungsdaten an (Abschnitt 3 a). Werden die Erweiterungen über Stores bezogen, gelten für den Bezug die Hinweise von Google, Microsoft bzw. Mozilla.

## 5. Lizenzen der Inhalte und des Codes

Die veröffentlichten Begriffe stehen unter **CC BY 4.0**: Sie dürfen sie frei nutzen, verändern und weitergeben, auch kommerziell, wenn Sie die Quelle nennen («EduKSX-Glossary (glossary.eduksx.ch), CC BY 4.0»). Persönliche Angaben aus Konten, Vorschlägen oder der Moderation sind nie Teil dieser Daten. Der Programmcode steht unter **AGPL-3.0**: Wer eine geänderte Fassung im Netz anbietet, legt deren Quellcode offen. Für die Datenbearbeitung ändert die Lizenz nichts; Details unter `/legals`.

## 6. Anmeldung über Microsoft

Die Anmeldung mit einem Microsoft-Konto ist freiwillig; die Anmeldung mit E-Mail und Passwort bleibt immer möglich. Wählen Sie Microsoft, verarbeitet Microsoft die für die Anmeldung erforderlichen Informationen als eigenständig Verantwortliche gemäss ihren eigenen Datenschutzhinweisen; dabei kann eine Bearbeitung in den USA stattfinden (Microsoft ist unter dem Swiss-U.S. Data Privacy Framework zertifiziert). Das Glossary übernimmt nur die für den Zugang erforderlichen Identitätsattribute. Die Zuordnung zum Konto stützt sich auf bestätigte technische Kennungen (Mandant und Objekt-ID), nicht allein auf eine E-Mail-Adresse.

## 7. Externe Dienstleister und internationale Bearbeitung

Wir verwenden Dienstleister ausschliesslich für dokumentierte Zwecke. Auftragsbearbeiter sind vertraglich zur Einhaltung des Datenschutzes verpflichtet.

| Anbieter / Dienst                                     | Datenkategorien / Zweck                                                                                                                                                                            | Standort / Prüfung                                                                                                                 |
| ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| Infomaniak (Server)                                   | Hosting von Anwendung, Konten, Datenbank und Betriebsdaten (inkl. Serverlogs)                                                                                                                      | Schweiz; Vereinbarung über die Verarbeitung personenbezogener Daten (DPA) als Teil der ANB                                         |
| Infomaniak Swiss Backup                               | verschlüsselte Sicherungskopien (Schlüssel nur beim Betreiber)                                                                                                                                     | Schweiz; Vereinbarung über die Verarbeitung personenbezogener Daten                                                                |
| Cloudflare                                            | nur Namensauflösung (DNS), kein Proxy; Besucherdaten laufen nicht über Cloudflare                                                                                                                  | keine Bekanntgabe von Personendaten                                                                                                |
| Infomaniak (Mail-Versand)                             | E-Mail-Adresse, Versand- und Nachrichtenmetadaten, technische Konto-Nachrichten                                                                                                                    | Schweiz; Vereinbarung über die Verarbeitung personenbezogener Daten                                                                |
| Microsoft, nur bei freiwilliger Nutzung der Anmeldung | Authentifizierungsdaten und angeforderte Attribute                                                                                                                                                 | eigenständig verantwortlich; Auslandbearbeitung möglich (Swiss-U.S. Data Privacy Framework); Anmeldung mit Passwort bleibt möglich |
| GitHub                                                | öffentliche Lesefassung (GitHub Pages) nur mit veröffentlichten Begriffen; Abfrage der neuesten Version durch den Server ohne Personendaten; Issues nur, wenn Sie selbst eines auf GitHub eröffnen | USA; durch das Glossary keine Bekanntgabe von Personendaten                                                                        |
| jsDelivr / Bunny Fonts                                | keine – Schrift und API-Doku werden selbst ausgeliefert                                                                                                                                            | entfällt                                                                                                                           |

Daten werden weder verkauft noch für fremde Werbung bereitgestellt. Internationale Übermittlungen werden anhand der tatsächlich beteiligten Empfänger und einer im Einzelfall einschlägigen Grundlage abgesichert.

## 8. Aufbewahrung und Löschung

Die Fristen sind in einem internen Löschkonzept je Datenkategorie festgelegt und werden automatisch angewendet:

| Kategorie                                                             | Frist / Auslöser                                                                                                                              |
| --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------- |
| Unbestätigte Registrierung                                            | 7 Tage                                                                                                                                        |
| Inaktives Community-Konto                                             | 24 Monate ohne Anmeldung; Hinweis per Mail 30 Tage vorher                                                                                     |
| Benutzerkonto auf Löschantrag                                         | sofort gesperrt; endgültig gelöscht nach **30 Tagen**, in denen es auf Wunsch wiederhergestellt werden kann; auf ausdrücklichen Antrag sofort |
| Gelöschte Inhalte (Papierkorb)                                        | endgültig nach **30 Tagen**                                                                                                                   |
| Externe Identitätsverknüpfungen, aktive Sitzungen, Token              | bei Löschung bzw. Entkopplung sofort                                                                                                          |
| Persönliche Darstellung von Begriffen                                 | mit dem Konto                                                                                                                                 |
| Änderungsjournal der Begriffe                                         | bleibt; bei Kontolöschung Name durch «Gelöschtes Konto» ersetzt                                                                               |
| Vorschläge und Moderation                                             | 24 Monate nach Abschluss mit Personenbezug, danach ohne                                                                                       |
| Gemeldete Kandidaten                                                  | Kommentar und Zuordnung zum Konto 24 Monate nach dem Entscheid; Wort und Zähler bleiben                                                       |
| Rollen- und Sicherheits-Audits, Verlauf von Konten und Organisationen | **1 Jahr**; Personenbezug bei Kontolöschung entfernt                                                                                          |
| Mail-Protokoll                                                        | 90 Tage, Adresse nur maskiert                                                                                                                 |
| Statistik (Tageszähler)                                               | 25 Monate                                                                                                                                     |
| Suchen ohne Treffer                                                   | 90 Tage nach der letzten gleichen Suche; nur Suchtext und Zähler                                                                              |
| Serverlogs                                                            | 14 Tage, auch in der zentralen Protokollierung                                                                                                |
| Sicherungskopien                                                      | 30 Tage (verschlüsselt, Schweiz)                                                                                                              |

Nach Kontolöschung können fachliche Vorschlagsinhalte nur dann ohne Personenbezug verbleiben, wenn nicht nur die Kontoreferenz, sondern auch identifizierende Freitextinhalte und Verknüpfungsmöglichkeiten angemessen berücksichtigt werden. Sicherheitsprotokolle können bei dokumentiertem Bedarf begrenzt fortbestehen. Bei der Wiederherstellung von Backups werden bereits ausgeführte Löschungen und Sperren erneut angewandt.

## 9. Datenschutz durch Technik

Die Anwendung setzt HTTPS, Passwort-Hashing, verpflichtende Zwei-Faktor-Anmeldung für privilegierte Funktionen, serverseitige Berechtigungsprüfungen, sichere Sitzungen, minimale Servicekonto-Scopes, regelmässige Sicherheitsupdates und geprüfte Backups ein. Öffentliche Ansichten, API, Export, Change-Feed, GitHub Pages, Index, Einbindung und MCP-Server werden ausschliesslich aus ausdrücklich freigegebenen Datenfeldern erzeugt. Kontodaten, unveröffentlichte Vorschläge, interne Moderation und Auditdaten werden nicht veröffentlicht.

## 10. Kenntnisnahme, Einwilligung und Rechte

Bei der Registrierung wird die geltende Datenschutzerklärung angezeigt; Version und Zeitpunkt der Kenntnisnahme werden dokumentiert. Dies ist **keine pauschale Einwilligung** in alle Datenbearbeitungen. Wo eine Einwilligung erforderlich ist, wird sie getrennt, informiert, zweckbezogen und nachweisbar eingeholt; ein Widerruf ist mit Wirkung für die Zukunft möglich, soweit keine andere zulässige Grundlage die Bearbeitung trägt.

Betroffene Personen können je nach anwendbarem Recht Auskunft, Berichtigung und unter den gesetzlichen Voraussetzungen Löschung oder Herausgabe ihrer Personendaten verlangen. Eine Herausgabe umfasst auch die eigene persönliche Darstellung von Begriffen. Weitergehende Rechte, Beschwerdestellen und Rechtsbehelfe bestimmen sich nach der tatsächlich anwendbaren Rechtsordnung. Für Anfragen: datenschutz@eduksx.ch. Zuständige Aufsichtsbehörde: Eidgenössischer Datenschutz- und Öffentlichkeitsbeauftragter (EDÖB), Feldeggweg 1, 3003 Bern, www.edoeb.admin.ch.

## 11. Änderungen

Die aktuelle Fassung steht unter `/datenschutz` mit Versionsnummer und Gültigkeitsdatum. Bei wesentlichen Änderungen werden registrierte Personen angemessen informiert. Eine neue Einwilligung wird nur eingeholt, wo dies für eine bestimmte Bearbeitung erforderlich ist.
