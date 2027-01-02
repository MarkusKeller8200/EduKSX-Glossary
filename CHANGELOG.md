# Changelog – EduKSX-Glossary

Format angelehnt an [Keep a Changelog](https://keepachangelog.com/de/), Versionen nach
[Semantic Versioning](https://semver.org/lang/de/) (MAJOR.MINOR.PATCH). Neue Einträge kommen laufend unter
**Unveröffentlicht**; `python3 .github/blueprint/release.py set X.Y.Z --commit` macht daraus eine Version.

## [Unveröffentlicht]

### Geändert

- **Umstieg auf EduKSX-Core 0.21.0 (#961):** «Meine Daten» enthält neu alle Angaben zum Konto, auch Anmeldedienste, Passkeys und die Einträge im
  Sicherheitsprotokoll. Nach 10 falschen Passwörtern in 15 Minuten ist die Anmeldung mit Passwort für dieses Konto 15 Minuten gesperrt. Bei besonders
  geschützten Konten fragt die Seite «Benutzer» vor dem Entsperren, dem Passwort-Link und dem Zurücksetzen, wie die Anfrage geprüft wurde; den
  persönlichen Code erhält die zweite Person. Maskierte Empfänger im Mail-Protokoll haben ein eigenes Recht. Die Regeln des Browsers gegen fremde Skripte
  kommen aus dem Core (`EDUKSX_CONTENT_POLICY`, `EDUKSX_TRUSTED_TYPES`) und lassen sich erzwingen; eigene Meldungen an den Server entfallen. Heikle Befehle auf dem
  Server verlangen ein Kürzel und oft eine zweite Person. **Zehn Migrationen.** Vor dem Ausrollen: `DEPLOY.md` «Umstieg auf EduKSX-Core 0.21.0».

### Behoben

- **Sicherheit:** PHP-Pakete mit gemeldeten Lücken aktualisiert.
- **Fehlerprotokoll (#961):** Scheitert eine Mail, steht der Text des Fehlers nicht mehr im Protokoll, denn er kann eine E-Mail-Adresse enthalten. Ausser auf dem
  eigenen Rechner schreiben alle Protokollkanäle im maskierten Format.

## [0.25.0] – 2026-12-28

### Neu

- **Glossary mit UI 0.17.0 (#938):** Aktive Filter einzeln entfernen, leere Suchen zurücksetzen und die Einteilung im A–Z-Index per Tastatur bedienen. Die Administration zeigt Kennzahlen und verwendet das gemeinsame Exportmenü.
- **Benutzerverwaltung nach den Regeln von EduKSX-Core (#894):** Die Seite «Benutzer» bleibt. Sperren verlangt neu einen Grund aus einer festen
  Liste, und Sperren, Entsperren und Zurücksetzen des zweiten Faktors die Bestätigung mit dem eigenen zweiten Faktor. Nach dem
  Zurücksetzen richtet die Person den neuen Faktor über einen Link per E-Mail ein, mit Passwort oder persönlich übergebenem Code; vorher
  öffnet keine Anmeldung das Konto. Bei erhöhten Rechten oder einer Verknüpfung mit EduKSX-Ident bestätigt eine zweite Person. Jedes
  Zurücksetzen geht an eine Funktionsadresse (`EDUKSX_ACCOUNT_CONTACT`); ohne sie oder ohne Mailversand bleibt der Serverbefehl.
  **Zwei Migrationen.** Mit Rollen aus EduKSX-Ident ist dort zuerst das neue Manifest zu genehmigen.
- **Notfallkonten, erster Teil (#893):** Zwei Konten ohne Person lassen sich auf dem Server anlegen, zurücksetzen, sperren und entfernen
  (`eduksx:notfallkonto`). Anmeldung, falscher Code und jede Änderung gehen an zwei Funktionsadressen (`EDUKSX_EMERGENCY_CONTACTS`);
  die Systemseite zeigt den Stand. Rechte erhalten sie erst mit dem Umschalten des Anmeldemodus. **Migration.** Ablauf in `DEPLOY.md`.
- **Eigene Rollen und Rechte sehen (#892):** «Mein Konto» zeigt neu, welche Rollen gelten, woher sie kommen, bis wann sie gelten und was sie
  erlauben, dazu die Rechte, die jedes Konto hat. Nur die Person selbst sieht diese Übersicht.
- **Löschfristen bei eingeschränkter Bearbeitung (#872):** Eine Einschränkung braucht eine Geschäftsnummer und ein Datum der Überprüfung,
  höchstens ein Jahr voraus. Löschfristen laufen weiter, die Löschung wartet; ist die Frist am Ende abgelaufen, gelten einmalig 30 Tage
  Nachfrist mit einer E-Mail an die Person. Fällige Überprüfungen stehen unter «System» und «Benutzer». Verlängern, Aufheben und
  Löschen auf Gesuch über `glossary:einschraenken`, immer mit der handelnden Person (`--durch`, docs/LOESCHKONZEPT.md). **Migration:** Bestehende Einschränkungen erhalten eine
  Überprüfung in 90 Tagen.
- **Nachfolge regeln (#821):** Hat eine Organisation keinen wirksamen Organisations-Admin mehr, ernennt die Verwaltung der Plattform
  ein Mitglied, nie sich selbst. Die Person erhält eine E-Mail. Für ein Servicekonto lässt sich eine neue verantwortliche Person vorschlagen;
  sie nimmt innert 14 Tagen selbst an, danach sind alle bisherigen Token widerrufen. Nur wer das Servicekonto übernehmen darf, erhält
  eine E-Mail; ob es zu einer Adresse ein Konto gibt, zeigt das Glossary nicht. Servicekonten einer Organisation bleiben bei
  deren Organisations-Admins; sie gelten auch neben EduKSX-Ident nicht mehr fälschlich als Person ohne Zugang.
- **Personen in Protokollen nur mit eigenem Recht (#766):** Empfänger im Mail-Protokoll und die Person bei Updates und Änderungen
  der Einstellungen zeigt die Administration nur noch mit dem Recht «Personen in Protokollen der Administration sehen», sonst
  steht «ausgeblendet». Developer sehen sie wie bisher. Im Rollenmodell aus EduKSX-Core braucht es dafür die neue Rolle
  «Personen in Protokollen», auch für den Betrieb. Mit Rollen aus EduKSX-Ident ist dort zuerst das neue Manifest zu genehmigen.
- **Zugriffe von Diensten und Servicekonten einsehen (#852):** Eine Seite unter «Servicekonten» zeigt, welche Dienste mit
  EduKSX-Ident wann auf welche Organisation zugegriffen haben und was abgewiesen wurde. Organisations-Admins sehen nur ihre
  eigene Organisation. Eigene Servicekonten halten neu jeden Zugriff auf Vorschläge und auf Begriffe einer Organisation
  einzeln fest; ihre Seite trennt Zugriffe und Änderungen. Bei der Darstellung der Organisation steht der Hinweis, keine Namen
  von Personen einzutragen. **Zwei Migrationen** (je ein Index).
- **Dienste mit Token von EduKSX-Ident (#188):** Ein Dienst, dem EduKSX-Ident den Scope `glossary:terms.read` für eine Organisation gibt, liest
  deren Darstellung unter `/api/v1/org/terms`, zusätzlich zu den Servicekonten. Es gilt nur für Organisationen, die EduKSX-Ident zugeordnet
  sind. Eine Sperre dort wirkt sofort, und jeder Zugriff steht im Protokoll. Vorschläge und Entwicklungs-Sync bleiben den Servicekonten
  vorbehalten. Ab Werk aus; Einrichtung in `docs/UMGEBUNGSVARIABLEN.md`.
- **Zugang nach dem Lösen über die Benutzerverwaltung (#836):** Wer sein bisheriges Konto nach dem Lösen nicht selbst bestätigen kann, fordert
  bei der Anmeldung mit EduKSX-Ident einen Code an. Damit bestätigt eine zweite Person der Benutzerverwaltung das Konto oder erlaubt ein
  neues; das bisherige wird dann gesperrt und gelöscht. War die falsche Person verknüpft, geben zwei Personen das richtige
  Konto frei; sie und die Person selbst sind dafür über EduKSX-Ident für dieselbe Organisation angemeldet, und das Konto ist dort Mitglied. Ist ein
  Konto mit Microsoft verknüpft, bestätigt es nur die Person selbst. Die Betroffenen erhalten eine E-Mail.
- **Entwicklermodus (#884, #901):** Developer sehen auf dev, test und lokal in Docker, welche gemeinsamen Bausteine eine Seite nutzt:
  im Menü der Administration und auf dem Handy «UI-Bausteine» wählen oder in der Suche (`Ctrl+K`) «UI-Bausteine anzeigen oder
  ausblenden». Eigene Bausteine des Glossary sind gestrichelt. Dafür gibt es das neue Recht «Entwicklermodus»; auf prod ist er
  immer aus. Im Rollenmodell aus EduKSX-Core gibt ihn die eigene Rolle «Entwicklung» frei, die sonst nichts darf; auch der
  Betrieb braucht dafür diese Rolle. Mit Rollen aus EduKSX-Ident ist dort zuerst das neue Manifest zu genehmigen.
- **Gerätevorschau (#922):** Developer sehen auf dev, test und lokal neben «EduKSX-Glossary» einen Umschalter für Desktop, Handy und
  Tablet. Er zeigt die aktuelle Seite in Gerätegrösse, hoch oder quer. Die Ansicht «Mobil» entfällt dafür bei allen; wer sie
  gewählt hatte, sieht «Darstellungsoptimiert».
- **Modul-Icon in der gewählten Fassung (#919, #942):** Das Icon oben links folgt der Wahl im Fenster «Erscheinungsbild»: Wie Stil,
  Klar, Campus 2D, Bühne oder Clay. Die Stile Bühne und Clay haben eigene Symbole. Grundlage ist `@eduksx/ui` 0.18.0.
- **Leere Tabellen (#942):** Findet ein Filter bei Benutzern, Begriffen oder in der Import-Vorschau nichts, setzt ein Knopf Suche und
  Filter zurück.
- **Tabellen Begriffe, Startseite und Import-Vorschau aus `@eduksx/ui` (#866):** Bei den Begriffen lassen sich Spalten ein- und
  ausblenden, Gruppen zuklappen und Begriffe auch in Balken und Kacheln auswählen. Auf dem Handy erscheinen Karten statt einer breiten Tabelle,
  auch beim Prüfen eines Imports; dort gibt es neu eine Suche und Filter. Gemerkte Spaltenbreiten dieser drei Tabellen sind einmalig neu zu wählen.
- **Erscheinungsbild wählen (#915, #942):** Das neue Symbol mit der Palette in der Kopfzeile und im Menü auf dem Handy öffnet ein Fenster
  für Stil (Klassisch, Campus, Bühne, Clay), Farbe, Informationsdichte, Animationen und Transparenz; auch die Suche findet es.
  Vorgabe bleibt Klassisch. Die Wahl gilt nur im eigenen Browser.
- **Lokal in Docker ist eine eigene Umgebung (#884):** `docker-lokal.bat` und `docker/lokal.sh` starten mit `APP_ENV=local`.
  An dev, test und prod ändert sich nichts.
- **Einheitlicher Einstieg für lokales Docker (#920):** `docker/lokal.sh --nur-bauen` baut nur das Image, der laufende Container
  bleibt. Die letzte Zeile nennt neu Adresse und Commit, damit ein Werkzeug neue Stände von selbst starten kann.
- **Ankündigung oben auf jeder Seite (#907):** Unter «Einstellungen» lässt sich ein Banner einschalten, zum Beispiel vor einer
  geplanten Wartung. Text, Beginn und Ende sind frei wählbar, nach dem Ende verschwindet er von selbst. Ab Werk ist er aus.
- **Ko-fi in der Fusszeile (#767):** Ein einfacher Link führt zur Seite zum Unterstützen und öffnet einen neuen Tab. Die Adresse steht unter
  «Einstellungen»; leer blendet den Link aus. Von ko-fi.com wird nichts geladen, solange niemand klickt.
- **Hinweis «keine Angaben zu Personen» (#875):** Er steht neu beim Freitext im Vorschlag und im Fenster «Melden», auch auf Websites
  mit der Einbindung (Version 1.2.1). In der Browser-Erweiterung erscheint er mit ihrer nächsten Version.

### Geändert

- **Zweiter Faktor nach «Passwort vergessen» (#944):** Wer das Passwort über den Link per E-Mail geändert hat, kann den zweiten Faktor erst
  7 Tage später selbst entfernen; auch Organisations-Admins setzen ihn in dieser Zeit nicht zurück. Sonst genügte allein der Zugriff auf
  das Postfach. Früher hilft die Administration.
- **Überfällige Überprüfung per E-Mail (#944):** Ist die Überprüfung einer eingeschränkten Bearbeitung seit 30 Tagen überfällig, erhält die
  Funktionsadresse (`EDUKSX_ACCOUNT_CONTACT`) eine E-Mail, nur mit Geschäftsnummer und Datum.
- **Protokoll der Updates ohne E-Mail-Adresse (#944):** Es speichert nur noch die Konto-ID und behält Einträge ein Jahr. Adressen aus
  früheren Versionen entfernt der tägliche Lauf.
- **Zweiten Faktor zurücksetzen löst die Verknüpfung mit EduKSX-Ident (#828):** Beides geschieht in einem Schritt oder gar nicht. Wer
  zurücksetzt, bestätigt mit dem eigenen Code und gibt die neue Verknüpfung nicht selbst frei. Die Person erhält eine E-Mail. Der
  Serverbefehl `glossary:admin --reset-2fa` verlangt bei verknüpften Konten `--durch` (ein aktives Konto mit dem Recht «Benutzer und Rollen
  verwalten», es wird benachrichtigt) und `--auftrag`. Auch ohne Verknüpfung erhält die Person neu immer eine E-Mail. Organisations-Admins
  setzen bei verknüpften Konten nicht mehr zurück.
- **Aufgaben der Organisations-Admins als Recht (#765):** Sie hängen neu am Recht `organizations.manage`. Niemand gewinnt oder
  verliert dadurch Rechte.
- **Weniger Einträge im Sicherheitsprotokoll (#804):** Ob eine Seite ein Feld oder einen Knopf zeigt, steht nicht mehr im
  Protokoll; die Aktion selbst schon.
- **Seite bei Wartung (#908):** Ist das Glossary in Wartung, erscheint dieselbe Seite «Im Moment nicht erreichbar» wie beim
  Proxy, mit hellem und dunklem Aussehen und kurzem englischem Text. Sie lädt jede Minute von selbst neu.
- **EduKSX-Core 0.13.0 (#891):** Gilt das Konto bei EduKSX-Ident hier nicht, bietet die Anmeldeseite «Mit einem anderen Konto anmelden»
  an. Die Benutzerverwaltung vergibt die Moderation neu selbst unter «Rechte», ohne zweite Person; der Plattformbetrieb erhält eine
  Mail und sichtet. Sie sieht zudem, ob sie über den Code einer Person entscheiden darf. Wer einen Abgleich mit EduKSX-Ident bestätigt
  hat, entscheidet und gibt auch nach dem Zurückspielen einer Sicherung nicht selbst frei. Schalter in der Umgebung verstehen `off` und `no` als aus.
- **Abmelden an gemeinsam genutzten Geräten (#895):** Hat die Abmeldung bei EduKSX-Ident nicht geklappt, verlangt die nächste Anmeldung dort eine
  neue Eingabe, auch wenn sich dazwischen
  jemand im Glossary mit Passwort an- und abgemeldet hat.
- **Aussehen nach EduKSX-UI 0.15.0 (#884):** Knöpfe und Auswahl sind hell im CI-Orange, dünne Markierungen bleiben dunkler. Die Fusszeile ist
  neu dieselbe wie in allen EduKSX-Modulen: Signatur rechts, Linktexte ohne Trennung, «Mit KI recherchieren» heisst dort
  «KI-Hinweise», Links nach aussen öffnen einen neuen Tab.
- **Hinweise, Labels und Karten aus `@eduksx/ui` (#866):** Hinweise haben jetzt ein Symbol und eine Farbe nach ihrer Art
  (Hinweis blau, Warnung orange, Fehler rot), und Bildschirmleser nennen die Art zuerst. Neue Token und
  Wiederherstellungscodes erscheinen als Warnung, weil sie nur einmal zu sehen sind. Das Label «gesperrt» ist hellrot statt
  kräftig rot, und die Karten der Administration sind etwas kompakter und haben echte Überschriften.
- **Formularfelder, Tooltip und Sitemap aus `@eduksx/ui` (#866):** Eingabefelder, Auswahlfelder und Kontrollkästchen sehen
  aus wie in den anderen EduKSX-Anwendungen. Die Sitemap hat eine Suche, einen Filter «Nur ohne Menüpunkt» und Sprungmarken
  zu den Abschnitten. Die Hinweise zu Symbol-Knöpfen sind dunkel statt orange und schliessen mit Escape.
- **Kopfzeile aus `@eduksx/ui` (#866):** Die Kopfzeile ist dieselbe wie in den anderen EduKSX-Anwendungen und etwas niedriger.
  Sie bleibt wie bisher beim Scrollen stehen. Das Menü auf dem Handy öffnet sich im gemeinsamen Seitenpanel.
- **Tabellen «Benutzer» und «Organisationen» aus `@eduksx/ui` (#866):** Auf dem Handy erscheint jede Zeile als Karte, die Filter
  liegen hinter «Anzeige». Am PC stehen Suche und Filter in einer Zeile, neu mit Filter je Spalte und Auswahl der Spalten.
  Die Sortierung und die Breiten der bisherigen Tabelle sind einmalig neu zu wählen.
- **Weitere Tabellen und Menüs aus `@eduksx/ui` (#866):** «Vorschläge», «Prüfung», «Servicekonten», «Zugriffe von Diensten» und
  «Listen» haben neu Suche, Filter je Spalte und Auswahl der Spalten, auf dem Handy Karten. Export-Menü, Ansichtswahl auf der
  Startseite, Ansichtsmenü der Begriffe und die Auswahl im PDF-Dialog sehen aus wie in den anderen Modulen. Breiten und
  Sortierung dieser Tabellen sind einmalig neu zu wählen.
- **Sitzungen ohne IP-Adresse und Browser-Kennung (#876):** Das Glossary speichert zu einer Sitzung nur noch, was es für die
  Anmeldung braucht.
- **Klarere Meldung bei mehreren Schulen (#819):** Klappt die Anmeldung mit EduKSX-Ident nicht, nennt die Meldung auch den Fall, dass dort
  noch keine Schule gewählt ist, und den Weg mit E-Mail und Passwort.

### Behoben

- **Sicherheitsupdate `nesbot/carbon` 3.17.0:** Schliesst zwei am 26.12.2026 gemeldete Lücken der Bibliothek.
- **Theme auch im hellen Modus (#940):** Knöpfe, Auswahl und Hinweise erscheinen neu auch im hellen Modus in der Farbe des
  gewählten Themes. Bisher blieben sie dort orange.
- **Labels mit Erklärung auf gleicher Höhe (#866):** Ein Label, das beim Antippen eine Erklärung zeigt, sass beim Begriff etwa
  3 Pixel tiefer als die Labels daneben.

## [0.24.0] – 2026-12-25

### Neu

- **Suche von jeder Seite aus (#866):** `Ctrl+K` (Mac: `⌘ K`), die Taste `/` oder die Lupe in der Kopfzeile öffnen eine
  Suche nach Begriffen und Seiten. Pfeiltasten wählen, Enter öffnet. Auf dem Handy steht «Suchen» im Menü. Seiten zeigt sie
  nur, wenn Ihre Rechte reichen; was Sie eingeben, bleibt im Browser.
- **Anmeldung mit EduKSX-Ident (#185, #202, #342):** Bestehende Konten lassen sich mit EduKSX-Ident verknüpfen, auf der
  Anmeldeseite oder unter «Mein Konto», immer mit dem bisherigen Passwort und dem eingerichteten zweiten Faktor. Abmelden
  beendet auch die Sitzung bei EduKSX-Ident, und Abmelden dort beendet die Sitzung hier. Zum Verknüpfen ist immer eine
  neue Anmeldung bei EduKSX-Ident nötig. Sperren und Löschungen aus EduKSX-Ident gelten für verknüpfte Konten. Ab Werk
  aus; Einrichtung in `docs/UMGEBUNGSVARIABLEN.md`. Drei Migrationen legen neue, leere Tabellen an. Auf test lässt sich mit
  einem Schalter zusätzlich der zweite Faktor von EduKSX-Ident erproben; mit anderen Anmeldediensten wirkt er nicht.
- **Höchstens eine Verknüpfung mit EduKSX-Ident je Konto (#185):** Ein zweites Verknüpfen wird mit Grund abgewiesen. Lösen
  unter «Mein Konto» verlangt neben dem Passwort auch den eingerichteten zweiten Faktor und beendet die Sitzungen über
  EduKSX-Ident. Die Benutzerverwaltung kann eine Verknüpfung lösen und eine neue für 7 Tage freigeben, bestätigt mit dem
  eigenen zweiten Faktor; die Person erhält eine E-Mail. Bis zur Freigabe entsteht für das gelöste Konto von EduKSX-Ident auch
  kein neues Konto im Glossary (#834). Hat ein Konto kein eigenes Passwort, setzt die Person zuerst eines. **Fünf Migrationen.** Vor dem Ausrollen prüfen, ob Konten mehrere
  Verknüpfungen haben, und danach alle Sitzungen beenden, Ablauf in `DEPLOY.md`.
- **Sperren und Fristen von Konten aus EduKSX-Ident (#185, #186):** Eine Sperre aus EduKSX-Ident steht getrennt von einer
  Sperre der Verwaltung und endet, sobald sich die Person dort wieder anmelden kann. Ein in EduKSX-Ident gelöschtes Konto lässt
  sich nicht mehr übernehmen, nur noch löschen. Endet eine eingeschränkte Bearbeitung, beginnt die Frist eines ruhenden Kontos
  neu, mit einer Mitteilung. Eine ruhende Aufgabe als Organisations-Admin endet nach 12 Monaten. Mails zu Bewerbungen und
  gemeldeten Organisationen gehen an Personen, die heute entscheiden dürfen, sonst an das Postfach des Betriebs. Abbrechen
  und Löschen des eigenen Kontos melden auch bei EduKSX-Ident ab. **Eine Migration.**
- **Rollen und zweiter Faktor aus EduKSX-Ident (#185, #186):** Wer sich über EduKSX-Ident anmeldet, hat im Glossary die
  dort vergebenen Rollen und bestätigt heikle Schritte auch dort. Mit Passwort angemeldet hat ein verknüpftes Konto nur die
  Grundrechte; ein Hinweis nennt den Grund. Bisherige Rollen im Glossary ruhen nach dem Verknüpfen, auch jene als
  Organisations-Admin, und kommen nach dem Lösen erst mit einer Bestätigung zurück. Ab Werk aus (`GLOSSARY_IDENT_ROLLEN`),
  Ablauf in `DEPLOY.md`. Kopfzeile und «Mein Konto» nennen die Rolle, die gerade gilt, woher sie kommt und bis wann; die Benutzerliste weist die
  bisherigen Rollen als solche aus (#838) und verlinkt die Seite «Rechte» nur, wenn das eigene Konto sie öffnen kann. **Sechs Migrationen** ergänzen leere
  Tabellen und Spalten.
- **Organisationen aus EduKSX-Ident (#186):** Der Betrieb kann eine Organisation einer Schule in EduKSX-Ident zuordnen. Wer
  sich für diese Schule anmeldet, sieht deren Darstellung der Begriffe, und die Kopfzeile nennt die Schule. Das Glossary
  speichert die Schule nicht beim Konto. Wirkt nur mit `GLOSSARY_IDENT_ROLLEN`.
- **Neues Konto bei der ersten Anmeldung mit EduKSX-Ident (#185):** Wer an einer Schule arbeitet und dort in EduKSX-Ident eine Rolle hat, erhält das
  Konto von selbst, mit Vorname, Name und bestätigter E-Mail-Adresse von dort. Ein eigenes Passwort braucht es nicht. Vorher nennt eine Seite, was das Glossary übernimmt; erst nach der Bestätigung fragt es
  EduKSX-Ident danach, bei gewöhnlichen Anmeldungen nie (#826). Wer doch ein eigenes Passwort möchte, fordert unter «Mein Konto» einen Link dafür an (#837). Danach zeigt eine Seite die übernommenen Angaben. Führt die Schule die Person nicht mehr, ruht das Konto 30 Tage und wird dann gelöscht; bis dahin lässt es sich als eigenes übernehmen. Gibt es
  schon ein Konto mit dieser Adresse, wird es nie von selbst übernommen, sondern einmal mit dem bisherigen Passwort bestätigt.
  Nennt EduKSX-Ident keine bestätigte E-Mail-Adresse, entsteht kein Konto, und die Seite sagt, an wen Sie sich wenden. Dasselbe gilt für Personen ohne Rolle in EduKSX-Ident.
  Wirkt nur mit `GLOSSARY_IDENT_ROLLEN`, für alle Mitarbeitenden erst mit `GLOSSARY_IDENT_ZUGANGSROLLE`; diese verlangt EduKSX-Ident ab 0.4.0-beta.10.
- **Konto von EduKSX-Ident vor dem Verknüpfen zeigen (#808):** Eine Seite zeigt die E-Mail-Adresse des Kontos, mit dem Sie bei
  EduKSX-Ident angemeldet sind. Erst nach der Bestätigung entsteht die Verknüpfung; ein anderes Konto lässt sich dort
  wählen. Das Glossary übernimmt die Adresse nicht ins Konto. Ab Werk aus (`GLOSSARY_IDENT_KONTO_ZEIGEN`), wirkt nur mit
  `GLOSSARY_IDENT_ROLLEN`.
- **Abgleich mit EduKSX-Ident (#820):** Ein täglicher Lauf findet Austritte und Löschungen, deren Meldung nie ankam. Ein Konto
  aus EduKSX-Ident ruht dann 30 Tage und wird gelöscht, ein eigenes Konto verliert nach der Frist nur die Verknüpfung, und ein
  Konto, das es dort nicht mehr gibt, ist sofort gesperrt. Bestätigt EduKSX-Ident ein ruhendes Konto wieder, gilt es sofort weiter. Zusammen mit dem Ruheregister ist er Voraussetzung, damit lokale
  Rollen neben EduKSX-Ident im Betrieb gelten. Die Systemseite zeigt den letzten Lauf und was fehlt. Ab Werk aus
  (`EDUKSX_IDENT_RECONCILIATION`), Ablauf in `DEPLOY.md`. **Drei Migrationen** (drei leere Tabellen, drei leere Spalten);
  `compose.yaml` bringt das neue Volume `eduksx-ruheregister` mit.
- **Alle Sitzungen beenden (#774):** Im Notfall meldet der Betrieb mit `glossary:sitzungen-beenden` alle Personen auf
  einmal ab und macht offene Links zum Zurücksetzen des Passworts ungültig. Der Befehl zeigt zuerst nur die Anzahl und
  schreibt weder Namen noch Adressen in Ausgabe oder Protokoll.
  Ablauf in `DEPLOY.md`.
- **Sitemap (#771):** Die Seite «Sitemap» in der Fusszeile zeigt alle Seiten, die eine Person mit ihren Rechten öffnen
  kann, auch jene ohne eigenen Menüpunkt mit dem Weg dorthin.
- **Paket lokal in Docker testen (#864):** `docker-lokal.bat` (Windows) bzw. `docker/lokal.sh` holt den gewünschten Stand,
  baut das Image und ersetzt den Container «eduksx-glossary». Die Daten bleiben erhalten. Nur für den eigenen Rechner.

### Geändert

- **Knöpfe und Dialoge aus `@eduksx/ui` (#866):** Alle Knöpfe, Rückfragen, der PDF-Dialog und die Erklärung zu Kategorie
  und Herkunft sehen aus wie in den anderen EduKSX-Anwendungen. Rückfragen stehen zuerst auf «Abbrechen»: Die Eingabetaste
  löst nichts mehr aus, was Sie nicht gewählt haben, und ein Klick daneben schliesst die Rückfrage nicht. Nach dem PDF-Dialog
  steht der Fokus wieder auf «Export».
- **Neu anmelden nach dem Zurückspielen einer Sicherung:** Wer eine Sicherung zurückspielt, beendet damit alle Sitzungen
  (EduKSX-Core 0.12.0). Meldet sich im selben Browser eine andere Person an, gilt eine frühere Bestätigung mit dem zweiten
  Faktor nicht mehr.
- **Basis-Images fest (#775):** Das Image baut auf genau festgelegten Basis-Images (Digest) auf. Dependabot schlägt neue
  Stände wöchentlich als Pull Request vor.
- **Core 0.11.0 (#778):** Das Glossary verlangt `eduksx/core` ^0.11.0. Vier Migrationen ergänzen leere
  Spalten im Sicherheitsprotokoll und bei den Versionen der Rechte. Nach dem Löschen eines Kontos lässt sich sein Prüfwert
  in neuen Einträgen des Sicherheitsprotokolls nicht mehr nachrechnen. Die geplanten Aufräumläufe stammen wieder
  unverändert aus dem Core und entfernen beim ersten Lauf alles Fällige.
- **Fusszeile in einheitlicher Reihenfolge (#866):** Die Links stehen in derselben Reihenfolge wie in den anderen
  EduKSX-Anwendungen: zuerst Version, Hilfe, Datenschutz und Rechtliches, zuletzt Quellcode und «Fehler melden». Das
  Aussehen bleibt gleich.
- **Verlauf im eigenen Konto (#185):** Der Verlauf unter «Mein Konto» und die Datenherausgabe enthalten auch
  Einträge, die nur die Kennung aus EduKSX-Ident nennen. Ohne Verknüpfung steht dort ein Hinweis, dass Einträge fehlen
  können.
- **Besser lesbar und leichter zu treffen (#866):** Sehr kleine Schrift ist jetzt mindestens 12 Pixel gross, zum Beispiel
  in der Buchstabenleiste auf dem Handy und in der Vorschau des Excel-Imports. Filter und Links auf Startseite und
  Anmeldung sind mindestens 24 Pixel hoch, und der Link zur Hilfe auf der Anmeldeseite ist unterstrichen.
- **Core-Updates über Dependabot (#783):** Neue Versionen von `eduksx/core` schlägt Dependabot als eigenen Pull Request ohne
  Wartezeit vor. Renovate entfällt.

- **KI-Funktionen besser geschützt (#776):** Antworten des MCP-Servers kennzeichnen ungeprüften Text von Dritten, und die
  Zahl der Anfragen ist zusätzlich je Herkunft begrenzt. Die KI-Recherche übernimmt nur noch Angaben mit wörtlichem Beleg
  und sendet keine Fundstellen mit erkennbaren Personenangaben. Die Prompts in «Mit KI recherchieren» warnen vor
  versteckten Anweisungen auf Webseiten.
- **Schutz vor zu vielen Anfragen (#763):** Die Zähler speichern IP-Adressen nur noch verschlüsselt abgeleitet, sie lassen sich
  nicht mehr zurückrechnen. Abgelaufene Zähler löscht der tägliche Lauf. Die Grenzwerte bleiben gleich.
- **Ausrollen auf dev (#797):** Der Entwicklungsserver holt neue Images selbst. Der Workflow «deploy» und das Skript für den
  Server sind entfernt, `DEPLOY.md` beschreibt nur noch den neuen Weg.
- **Startseite schneller (#754):** Beim Wechsel zwischen Seiten kommen die Daten komprimiert, und der Browser behält unveränderte
  Skripte und Stile.

### Behoben

- **Löschfrist bei eingeschränkter Bearbeitung (#860):** Ein zum Löschen vorgemerktes Konto, dessen Bearbeitung eingeschränkt ist, wird
  erst gelöscht, wenn die Einschränkung endet.
- **Meldungen geplanter Befehle (#810):** Was geplante Befehle protokollieren, steht jetzt im Protokoll des Containers.
  Bisher ging es verloren. Datenbankfehler nennen dort nur noch Art, Code und Stelle, nie die Abfrage oder ihre Werte.
- **Verknüpfen mit EduKSX-Ident (#185):** Die Seite «Konto verknüpfen» und «Mein Konto» sagen jetzt, dass das Passwort vom
  Glossary gemeint ist und nicht jenes von EduKSX-Ident.
- **Sicherheitsupdate `league/commonmark` 2.11.1:** Schliesst die am 22.12.2026 gemeldete Lücke der Bibliothek.
- **Anleitung «Mit KI recherchieren» (#776):** Der Name des Suchwerkzeugs im Prompt für geplante Aufgaben stimmt wieder.
- **Sicherheitsupdate `phpseclib` 4.0.5:** Schliesst die am 21.12.2026 gemeldeten Lücken der Bibliothek.
- **Geplante Aufräumaufgaben der Plattform (#760):** Befristetes Debug läuft wieder von selbst ab. Mehrere Aufgaben aus
  `eduksx/core` brachen im Zeitplan mit einem Fehler ab, darunter das Aufräumen von Mail-Protokoll, Protokollpaketen und
  Sicherungen; neu laufen sie.
- **Menü ohne Administration (#771):** Wer nur Grundrechte hat (z. B. Exportieren), sieht keinen Link zur Administration
  mehr, den die Person ohnehin nicht öffnen konnte.

- **Anmeldung nicht mehr durch CSP-Berichte gebremst (#761):** Jede Abrufbremse zählt neu für sich. Bisher teilten sich
  Bremsen ohne eigenen Namen einen Zähler je Adresse, sodass einige Berichte zur Sicherheitsrichtlinie die Anmeldung
  mit «Zu viele Anfragen» sperren konnten. Die Grenzen selbst bleiben gleich. Titel und Ladebalken der Seiten lösen
  keine Berichte zu Trusted Types und Inline-Stilen mehr aus.

## [0.23.0] – 2026-12-20

### Geändert

- **Systemseite über die Plattform (#740):** Prüfungen, Werte der Umgebung und Hinweis auf neue Versionen kommen aus dem
  gemeinsamen Baustein der Plattform; das Glossary ergänzt eigene Prüfungen (Sicherungen, Testkonten, Dienste).
  `glossary:pruefen` bleibt. Der Hinweis auf neue Versionen ist neu Opt-in je Instanz (`EDUKSX_UPDATE_CHECK=true`,
  Quelle `EDUKSX_UPDATE_REPO`; ersetzt `GLOSSARY_UPDATE_CHECK`/`GLOSSARY_UPDATE_REPO`), die Einstellung «Auf neue
  Versionen prüfen» schaltet ihn zusätzlich aus. Werte aus einer Datei (`*_FILE`) zeigen nur noch «gesetzt (aus Datei)»
  ohne Pfad.
- **Spam-Schutz über die Plattform (#739):** Die Registrierung prüft gegen Spam über den gemeinsamen Baustein der
  Plattform. Vorgabe ist neu ein Schutz ohne externen Dienst (verstecktes Feld und Mindestzeit zwischen Anzeige und
  Absenden, ohne Cookie). Cloudflare Turnstile gilt nur noch mit `EDUKSX_SPAM_PROVIDER=turnstile` und beiden Schlüsseln
  (Freigabe je Instanz, Hinweis in der Datenschutzerklärung); der Server sendet Cloudflare keine IP-Adresse mehr, und
  ohne Turnstile nennt die Sicherheitsrichtlinie Cloudflare nicht mehr.
- **Excel und CSV über die Plattform (#738):** Import und Export von Excel- und CSV-Dateien laufen über den gemeinsamen
  Baustein der Plattform; Dateien, Spalten und Meldungen bleiben gleich. Neu weist der Import Tabellen mit mehr als
  16 384 Spalten ab, und Downloads tragen zusätzlich `X-Content-Type-Options: nosniff`.
- **Datensicherung über die Plattform (#741):** Die tägliche Sicherung entsteht verschlüsselt über den gemeinsamen
  Baustein der Plattform (`glossary:sicherung` bleibt); `glossary:wiederherstellen` spielt neue Sicherungen und weiterhin
  bisherige Dumps ein. Endgültig gelöschte Konten stehen im Löschregister und werden nach einer Wiederherstellung erneut
  gelöscht; Sperren seit der Sicherung gelten danach wieder; eine seither aufgehobene Löschvormerkung bleibt aufgehoben.
  Konten, deren Sperre nach der Sicherung aufgehoben wurde, nennt der Befehl zur Prüfung (nur Kennung). Nach einer
  Wiederherstellung werden laufende Hinweise zu inaktiven Konten zurückgesetzt: Betroffene erhalten einen neuen Hinweis
  mit voller Frist, niemand wird wegen eines alten Hinweises gelöscht. Das Löschregister liegt auf einem eigenen Volume
  (`eduksx-loeschregister`) und wird ausser Haus getrennt gesichert (30 tägliche, 13 monatliche Stände). Ausser Haus geht nur noch die neueste Sicherung, und die
  bisherige Kopie entfällt, sobald die neue Sicherung läuft. Ein Download der Sicherung über die Oberfläche gibt es nicht.
- **Sicherheitsprotokoll aus dem Core (#736):** Protokolleinträge zu Konten, Rollen, Organisationen und System gehen ins
  unveränderliche Sicherheitsprotokoll des Core (1 Jahr); das bisherige Protokoll wird nur noch gelesen. Der Verlauf des
  Kontos zeigt die neuen Einträge ohne Namen der Gegenseite, die Datenauskunft enthält sie ohne Kennungen anderer
  Personen. Einstellungen stehen im Änderungsverlauf.
- **Rollenmodell der Plattform (#682):** Rechte und Rollen lassen sich auf das Rollenmodell aus dem Core umschalten
  (`GLOSSARY_ACCESS_CORE`, ab Werk aus; ausgeschaltet ändert sich nichts). Eingeschaltet werden die bisherigen Rollen
  übernommen, Rollen nur noch auf der Seite «Rechte» vergeben (immer mit Ablaufdatum, mit frisch bestätigtem zweitem
  Faktor), die Rollenseite zeigt nur noch an. Das Umschalten wird protokolliert und als Mail ohne Namen an den Plattformbetrieb gemeldet (`GLOSSARY_BETRIEB_EMAIL` und Konten mit Betriebsrolle). Wird der Schalter danach wieder
  ausgeschaltet, gilt das Rollenmodell weiter (Warnung auf der Systemseite), bis `glossary:rechte-zurueck` nach einer
  Vorschau die bisherigen Rollen aus den Zuweisungen setzt; so kehrt kein entzogenes Recht zurück. Zuweisungen werden mit dem Konto gelöscht.
  **Selbst gegründete Organisationen:** Ein Konto gründet höchstens eine Organisation; nach dem Löschen gilt eine
  Sperrfrist (Einstellung «Sperrfrist für eine neue Gründung», Vorgabe 90 Tage). Je Organisation höchstens 50 offene
  Einladungen, gültig 14 Tage. Über die E-Mail-Domain wird niemand mehr automatisch aufgenommen: Schalten die
  Organisations-Admins den Vorschlag über die Domain ein, sehen Konten mit der Domain die Organisation als Vorschlag
  und fragen den Beitritt an; ein Organisations-Admin bestätigt oder lehnt ab (Anfragen verfallen nach 14 Tagen). Die
  Zahl der Konten mit der Domain steht nicht mehr auf der Seite. Auch wer sich mit einer eingeladenen Adresse
  registriert, nimmt die Einladung unter «Meine Organisation» selbst an. Organisationen sind als «nicht verifiziert»
  gekennzeichnet, bis die Verwaltung sie prüft; sie lassen sich melden (die Organisation erfährt nicht, wer gemeldet
  hat; höchstens eine Mail an die Verwaltung je Organisation und Tag), und die Verwaltung kann sie umbenennen, sperren
  oder als verifiziert markieren. Bei Sperre, Entsperrung und Umbenennung erhalten die Organisations-Admins eine Mail;
  im Verlauf steht «Verwaltung der Plattform» statt eines Namens. Tokens der Servicekonten einer gesperrten
  Organisation werden abgewiesen. Das Protokoll nennt Organisationen nur noch mit ihrer Kennung. Die Sperrfrist für
  eine neue Gründung steht am Konto und geht mit ihm. Bei der Löschung eines Kontos entfällt die Angabe, wer eine
  Organisation gegründet hat. Eigene Darstellungen löschen und eigene Vorschläge zurückziehen geht auch, wenn das
  Grundrecht abgeschaltet ist.
- **Core 0.9.0:** Das Glossary verlangt `eduksx/core` ^0.9.0.
- **Servicekonten aus Core (#697):** Anlegen, Tokens, Scopes, Prüfung und Protokoll laufen über
  `EduKSX\Core\Service\ServiceAccounts` (Core #291). Die Modelle des Glossary erben von denen aus Core, die Regeln
  des Glossary (Scopes, Recht je Scope, Konten einer Organisation, alte Namen bis 1.0) stehen in der Konfiguration.
  Bestehende Tokens (`glossary_sa_` und `gls_`) gelten weiter. Den Organisations-Scope kann nur noch ein
  Organisations-Admin vergeben, auch beim nachträglichen Ändern (bisher auch Admins mit «Konten verwalten»).
- **Sitzungsdauer aus Core, ohne «Angemeldet bleiben» (#699, KONZEPT-ANMELDUNG AN5):** Eine Sitzung endet nach
  30 Minuten ohne Anfrage in der Administration, sonst wie bisher nach 120 Minuten (`SESSION_LIFETIME`), in jedem
  Fall nach 12 Stunden (`SessionTimeout` aus `eduksx/core`). Das Häkchen «Angemeldet bleiben» entfällt; gespeicherte Erinnerungs-Tokens
  werden bei der Migration geleert, alle melden sich einmal neu an.
- **Drosselung der Anmeldung aus Core (#699):** Die Anmeldung bremst über `EduKSX\Core\Auth\LoginThrottle`: wie bisher
  5 Fehlversuche je Konto und Adresse, dazu 20 je Adresse über alle Konten (je 60 Sekunden); die Route bremst
  weiterhin schon nach 10 Anfragen je Minute und Adresse.
- **Datenklassen und Änderungsverlauf aus Core (#696):** `DataClass`, `DataChanges` und `RecordsDataChanges` kommen aus
  `eduksx/core`; die Liste der Datenklassen des Glossary wird dort angemeldet (`DataClasses::register()`), der Akteur
  im Verlauf bleibt wie bisher (Rolle und Anzeigename aus dem Journal). Zwecke, Auskunft und Anonymisierung bleiben im
  Glossary. Verlauf, Sperren und Papierkorb verhalten sich wie vorher.
- **Messwerte aus Core (#698):** `GET /metrics`, das Zählen der Anfragen und der Anmeldungen kommen aus `eduksx/core`.
  Die Namen folgen dem Plattformstandard: `eduksx_http_requests_total{module,class,status}` statt
  `glossary_http_requests_total{group,status}`, eigene Bestandszahlen als `eduksx_glossary_terms_published` usw.
  Das Token bleibt die Einstellung «Token für die Metriken» (`GLOSSARY_METRICS_TOKEN`), muss aber neu mindestens
  32 Zeichen haben; ein kürzeres schaltet `/metrics` aus (404).
- **Datenbank-Abzug nur in der Entwicklung herunterladen (#734):** Auf test und produktion fehlt der Download unter
  Administration › System; dort bleibt der Befehl `glossary:dump` auf dem Server (Ablauf in DEPLOY.md), der neu
  ebenfalls im Protokoll steht und dort ohne Passwort abbricht. Als Entwicklung gelten nur `APP_ENV` `local`,
  `staging` und `testing`; nur dort wirkt auch `GLOSSARY_DEV_BACKUPS`.
- **Recht für die Administration heisst `administration.access` (#723, Architektur #132):** Das abgeleitete Gate
  `administer` ist umbenannt; wer es hat, ändert sich nicht (aktives Konto mit einem Recht ausserhalb der Grundrechte).
- **Passwortregeln aus Core (#695):** Die Regeln kommen aus `eduksx/core` (`Auth\PasswordRules`). Neu lässt sich eine
  Sperrliste bekannter Passwörter hinterlegen (`EDUKSX_PASSWORD_BLOCKLIST`). Der Abgleich mit bekannten Lecks ist neu
  auch unter Administration › Einstellungen schaltbar; `GLOSSARY_PASSWORD_CHECK_EXTERNAL` hat Vorrang, Vorgabe bleibt aus.
- **Scopes nach Standard C2 (#725):** `glossary:terms.drafts` heisst neu `glossary:term-drafts.read`, `glossary:sync.publish`
  neu `glossary:sync.admin`. Tokens mit den alten Namen funktionieren bis 1.0 weiter; beim Anlegen werden alte Namen
  umgesetzt, gespeichert bleiben beide (Rücksprung auf die Vorversion). Eine Gegenstelle mit älterem Stand wird erkannt.
- **Sync-Upload mit `Idempotency-Key` (#726):** `POST /api/v1/sync/upload` nimmt den Schlüssel an, und der Entwicklungs-Sync
  sendet ihn bei jedem Upload. Ein wiederholter Upload legt damit nichts doppelt an. Pflicht wird der Schlüssel erst,
  wenn dev, test und prod ihn senden.
- **API-First (#727):** Jede schreibende Web-Route nennt ihre API-Operation oder steht in der Liste der fehlenden
  (`docs/API-FIRST-ROUTEN.md`); ein Test prüft das.
- **API näher am Standard (#701, #702, #703, #704):** Eine wiederholte Antwort trägt neu die Kopfzeile `Idempotent-Replayed: true`;
  `Idempotency-Replayed` kommt bis 1.0 zusätzlich mit. Ein `Idempotency-Key` gilt je Servicekonto, Methode und Pfad:
  Derselbe Schlüssel auf einem anderen Endpunkt ist ein neuer Auftrag.
  Vorschläge einreichen und zurückziehen braucht neu den Scope `glossary:proposals.write` (#702); Tokens mit dem
  bisherigen `glossary:proposals.create` funktionieren bis 1.0 weiter, beim Anlegen wird der alte Name umgesetzt (gespeichert
  bleiben beide, damit ein Rücksprung auf die Vorversion die Konten nicht sperrt).
  Die internen Endpunkte des Entwicklungs-Syncs liegen neu unter `/api/v1/sync/*` und stehen in
  `openapi/glossary-v1.json`, markiert als intern (#703); die öffentliche Beschreibung, die API-Doku und die
  Postman-Sammlung zeigen sie nicht. `/api/sync/*` gilt bis 1.0 weiter, und eine Gegenstelle mit älterem Stand wird
  über diesen Pfad erreicht.
  **Bricht:** Das Zurückziehen eines Vorschlags (`DELETE /api/v1/proposals/{id}`) antwortet neu mit `204` ohne Inhalt
  (#704); den Stand liefert `GET`. Die Wiederholung mit demselben ETag ergibt wieder `204`. Die Felder von `changes`
  beim Einreichen sind beschrieben, die Beschreibung nennt API-Standard 1.3.
- **Zweiter Faktor aus Core (#692):** Einmalcodes (TOTP) und Wiederherstellungscodes kommen aus `eduksx/core`
  (`Auth\Totp`, `Auth\RecoveryCodes`); die eigene Klasse `App\Support\Totp` und ihr Test entfallen. Ablauf,
  Speichern und Protokoll bleiben im Glossary. Früher gespeicherte Wiederherstellungscodes gelten weiter (neuer Test).
  Einziger Unterschied: Beim Eintippen eines Wiederherstellungscodes gelten nur noch Bindestrich und Leerzeichen als
  Trennzeichen.
- **`@eduksx/ui` kommt von npm (EduKSX-UI #223):** `package.json` bezieht das Paket neu aus der öffentlichen npm-Registry
  (`^0.13.0`) statt über die Adresse am GitHub-Release. Der Inhalt ist derselbe (gleiche Prüfsumme in
  `package-lock.json`); neue Versionen schlägt weiter der Workflow «Pakete aus Releases» vor (ab Blueprint 0.14.0,
  mit «Übernahme nötig» obenauf), Dependabot lässt das Paket aus.
- **`eduksx/core` kommt von Packagist (EduKSX-Core #166):** `composer.json` bezieht das Paket nicht mehr über eine Git-Quelle;
  der Eintrag `repositories` entfällt, `composer.lock` ist nachgeführt. Version unverändert (0.8.0).
- **Absender der Plattform-Ereignisse (#717):** Ab EduKSX-Core 0.9.0 ist `EDUKSX_EVENTS_SOURCES` Pflicht; leer weist
  Core jedes Ereignis mit 403 ab. Die Tests setzen den Absender des Test-Idents in `phpunit.xml`, ein neuer Test prüft
  die Abweisung fremder Absender. `.env.example` und `docs/UMGEBUNGSVARIABLEN.md` nennen die Pflicht. **Vor dem
  Core-Update auf test und produktion die Adresse von Ident in `EDUKSX_EVENTS_SOURCES` eintragen**, sonst kommen Sperr-
  und Löschereignisse nicht mehr an.
- **Fremdkomponenten geprüft (#675):** 30 neue Stände vom 17.12.2026 in `docs/third-party.json` übernommen; Lizenzen
  unverändert (MIT, ISC, BSD-3-Clause), auch bei den Hauptversionen `mermaid` 13 und `rollup` 5. Die Liste hält nur den
  geprüften Stand fest, an `package.json` und `composer.json` ändert sich nichts.

- **Mail-Protokoll und Testmail aus Core (#694):** Das Protokoll der versendeten Mails schreibt jetzt der Baustein von
  `eduksx/core` (`Mail\MailLog`) in dieselbe Tabelle `mail_log`; die Bezeichnungen der Mails stehen in
  `config/eduksx.php` (`mail_log.kinds`). `App\Support\MailLog`, `App\Mail\TestMail` und deren Ansicht entfallen.
  Jede Mail steht genau einmal im Protokoll (Test). Die Testmail der Systemseite kommt aus Core und geht **sofort
  statt über die Warteschlange**: Ein Fehler erscheint gleich auf der Seite, die drei Versuche entfallen. Die Mail
  nennt neu den Versandweg.

### Doku

- **DSFA bzw. Vorabkontrolle geklärt (#630):** `docs/DATENSCHUTZ.md` hält fest (Haltung des Projekts, rechtliche Prüfung offen), wer verpflichtet ist
  und warum für das Glossary allein keine Vorabkontrolle nötig ist; die Kurz-Folgenabschätzung vor dem öffentlichen
  Betrieb bleibt Pflicht. Der Entscheid steht im Abschnitt «Entscheide».
- **Logformat und Einstellungen geprüft (#693):** `App\Logging\ModuleProcessor` und der Wrapper `App\Support\Settings`
  bleiben (Core setzt keine Version in die Logzeile; der Wrapper trägt die Regeln des Glossary). Befunde, auch zur
  Tabelle `settings`, in `docs/plan/PLAN-681-CORE-UEBERNAHME-2026-12.md` Abschnitt 5; neue Tests `LogFormatTest` und
  `test_aenderung_genau_einmal_protokolliert`.
- Rechte-Matrix aus Core (#682), Vorbereitung: `docs/PLAN-RECHTE-MATRIX-2026-12.md` ordnet die 14 Rechte und sechs Rollen
  dem Berechtigungsmanifest zu und nennt Lücken und Reihenfolge; ein Test hält die Rechte jeder Rolle vollständig fest.
  Noch nichts umgestellt, die Umstellung wartet auf EduKSX-Core #148, #156 und #157.
- Plan zur Übernahme der Bausteine aus Core (#681): `docs/plan/PLAN-681-CORE-UEBERNAHME-2026-12.md` mit zwölf Bausteinen,
  Unterschieden, Risiko und Reihenfolge; Folge-Issues #692 bis #700. Noch nichts umgestellt.
- `AGENTS.md` mit Abschnitt «Arbeitsweise»: Grundsätze (Konzepte, Datenschutz, Bedienbarkeit, Geschwindigkeit,
  Wartbarkeit), Tokenkosten, Fragen und Entscheide als Kachel mit Empfehlung und «Eigener Text». Steht hier statt in
  `CLAUDE.md`, weil `/CLAUDE.md` in `.gitignore` steht (my-github-blueprint #176).

### Hinzugefügt

- **Endtest im Browser (#683):** Workflow `endtest` (nur von Hand, nach einer Vorabversion auf test und vor jedem
  Release) öffnet sieben Hauptabläufe je Rolle, Desktop und Mobil, und prüft jede Seite mit axe-core. Die Prüfungen
  je Push bleiben unverändert. Beschreibung in `docs/BARRIEREFREIHEIT.md`.
- **Testkonten für die Bildschirmfotos (#671, Stufe 2):** Mit `GLOSSARY_DOKU_LOGIN_TOKEN` (nur auf test) legt
  `php artisan glossary:doku-konten` Testkonten je Rolle unter `doku.example` an; die Workflows «doku-bilder» und
  «doku-vorbereiten» melden sich damit über `POST /doku/anmelden` an und fotografieren auch Konto, Vorschläge und
  Administration. Ohne Token gibt es weder Konten noch Anmeldung, auf dem Master ist beides gesperrt.
- **Doku mit KI vorbereiten (#671, Stufe 3):** Der Workflow «doku-vorbereiten» schreibt auf dem Branch eines
  Versions-PRs die Neuigkeiten, die Entwickler-Release-Note (`docs/releases/X.Y.Z.md`) und die betroffenen Kapitel der
  Anleitung nach den Vorgaben in `hilfe/PROMPTS.md` und nimmt die Bildschirmfotos neu auf. Freigabe nur über den PR.
  Läuft erst mit dem Secret `ANTHROPIC_API_KEY`; der Verbrauch steht im Artefakt `verbrauch-X.Y.Z`. Die Anleitung wird
  zusätzlich auf tote Links geprüft.
- **Anleitung und Neuigkeiten (#671, Stufe 1):** Die Hilfe hat einen neuen ersten Reiter «Anleitung» mit allen
  Funktionen in einfacher Sprache, Bildschirmfotos (Desktop und Handy), Suche und Sprungmarke je Kapitel
  (`/hilfe/anleitung#<kapitel>`). Das Fragezeichen im Kopf öffnet das Kapitel zur aktuellen Seite. «Versionen» zeigt je
  Version «Das ist neu» in einfacher Sprache. Quelle ist der Ordner `hilfe/` (Kapitel, Neuigkeiten, Bilder); GitHub
  Pages veröffentlicht dieselben Inhalte unter `anleitung/` und `neuigkeiten/` mit Suche (Pagefind). Die
  Bildschirmfotos nimmt der Workflow «doku-bilder» mit Playwright auf. Ein Test prüft, dass jede Seite ein Kapitel hat
  und alle Bilder vorhanden sind (docs/KONZEPT-DOKU.md).

### Behoben

- **Datensicherung ohne Litestream-Tabellen (#747):** Die Sicherung über den Core lässt `_litestream_lock` und
  `_litestream_seq` aus, damit eine Wiederherstellung auf prod Litestream nicht stört.

- **Protokoll ohne Adressen (#733):** Eine Änderung der E-Mail-Adresse steht im Protokoll nur noch als «geändert»;
  frühere Einträge verlieren die Adressen (Migration, Zählung als Eintrag «Protokoll bereinigt»). Beim Löschen eines
  Kontos zeigt kein Eintrag im Protokoll und im Protokoll der Servicekonten mehr auf das Konto. Ein fehlgeschlagener
  Datenbank-Abzug, eine fehlgeschlagene Wiederherstellung und ein fehlgeschlagener Abgleich protokollieren einen festen
  Grund statt der Fehlermeldung. Das Protokoll der Servicekonten wird nach derselben Frist gelöscht wie das
  Audit-Protokoll.
- **Endtest (#728):** Der Admin-Ablauf öffnet nicht mehr `/admin/einstellungen` (Recht nur für Developer), sondern
  Rollen, Listen und Servicekonten. Die Suche auf dem Handy findet den Begriff auch in der Kachelansicht. Der Link
  «Meine Vorschläge» im Text von «Begriff vorschlagen» ist unterstrichen (WCAG 1.4.1).
- **Endtest: Kontrast und Tastatur (#708):** Der Kontrastfund auf allen sieben Seiten war das blaue «SX» der Wortmarke
  (4,46 : 1) in Kopf- und Fusszeile. Die Wortmarke ist ein Logo (WCAG 1.4.3, keine Kontrastanforderung): Das Glossary
  nutzt jetzt `BrandWordmark` aus `@eduksx/ui` (mit `data-wortmarke`, eigene Kopie entfernt), und der Endtest nimmt
  Funde darin von `color-contrast` aus, wie der GUI-Tester von EduKSX-UI. Seitlich scrollende Codeblöcke und Tabellen
  («Für Entwickler», «Mit KI recherchieren», Hilfe, Datenschutz) sind mit der Tastatur erreichbar (`tabindex="0"`,
  bei gerendertem Markdown nur, wenn sie wirklich scrollen). Nichts in `tests/endtest/axe-bekannt.json` eingetragen.

- **Sicherheitsupdates:** Guzzle 8.8.1 (Proxy-Header auf CLI-Servern, GHSA-jxpx-53gf-mvvw) und Symfony 8.2.2
  (http-foundation, http-kernel, mime, routing, mailer, error-handler); `composer audit` meldete hohe Befunde.
- **Beta-Image für TEST:** Das Release wartet jetzt auch auf den Workflow «image». Vorher legte release.yml den Tag
  schon an, bevor das Image gebaut war; das Image von 0.23.0-beta.1 bekam darum die Tags `:0.23.0-beta.1` und `:beta`
  nicht, und TEST wurde nicht aktualisiert. Steht der Tag bereits auf demselben Commit, gilt der Stand trotzdem als
  Beta bzw. Release. Neue Vorabversion 0.23.0-beta.2.

## [0.22.0] – 2026-12-10

### Hinzugefügt

- **Core-Updates per Renovate (#656):** `renovate.json` lässt Renovate wöchentlich nach einer neuen Version von
  `eduksx/core` fragen und schlägt sie als Pull Request vor (Versionsangabe und composer.lock angepasst); übernommen
  wird erst mit dem Merge. Andere Pakete bleiben bei Dependabot. Der CI-Job `core-version` warnt, solange eine
  neuere Core-Version vorliegt (kein Abbruch). Im Composer-Eintrag für Core steht dafür `"name": "eduksx/core"`.
  Einrichten: Renovate-App (github.com/apps/renovate) nur für dieses Repository installieren.
- **Abgleich mit dem öffentlichen Glossary (#180):** Selbst gehostete Installationen übernehmen auf Wunsch die
  veröffentlichten Begriffe, Kategorien und Herkünfte des öffentlichen Glossary, stündlich oder mit «Jetzt
  abgleichen» (Einstellungen › Abgleich mit dem Master). Neue Begriffe bleiben je nach Einstellung zuerst ausgeblendet;
  unter Administration › Abgleich lassen sie sich einzeln oder gesammelt ein- und ausblenden. Ausgeblendete Begriffe
  erscheinen nirgends öffentlich. Übernommene Begriffe sind schreibgeschützt; Änderungen, Rückzüge und
  Zusammenführungen im öffentlichen Glossary werden nachgeführt, Reihenfolge und Farben der Kategorien ebenfalls.
  Neu auch als Serverbefehl `glossary:abgleich`.
- **Stufe als Stempel hinter der Version (#649):** Fusszeile, Seite «Versionen» und Administration zeigen hinter der
  Version die Stufe des laufenden Stands: «DEV» auf dev, «BETA» bzw. «RC» auf test, auf prod nur die Version ohne
  Stempel; der Commit steht im Tooltip. Die Werte kommen beim Bauen aus `release.py build-info`; ohne Angabe gilt
  «DEV». Die Status-API liefert neu `app_label` und `app_stage`.
- **Konten durch die Verwaltung löschen (#626):** Unter «Benutzer» lässt sich ein Konto löschen. Es ist sofort gesperrt
  und wird nach der Frist (Vorgabe 30 Tage, unter «Einstellungen → Löschfristen») endgültig gelöscht; dabei werden die
  Angaben auch im Verlauf ersetzt. Bis dahin können Super-Admins es wiederherstellen; es bleibt gesperrt, bis es
  entsperrt wird. Jeder Schritt steht im Protokoll. Neu auch als Serverbefehl `glossary:konto-loeschen`.

### Geändert

- **EduKSX-Core 0.8 (#646):** `eduksx/core` ^0.8.0. `ProblemException` neu aus `EduKSX\Core\Problem`, die
  request_id für Historie und Fehlerseiten über `EduKSX\Core\RequestId`. E-Mail-Versand gehärtet: Eine in der
  Administration eingerichtete Standard-Verbindung gilt erst nach erfolgreicher Testmail (bis dahin der Mailer der
  Umgebung); SMTP nur zu öffentlichen Adressen und den Ports 25, 465, 587 und 2525 (`EDUKSX_MAIL_SMTP_PRIVATE_HOSTS`
  für interne Server); Änderungen an Verbindungen und Testmails stehen im Sicherheitsprotokoll.
- **E-Mail-Versand über den Baustein von EduKSX-Core (#657):** `eduksx/core` 0.7 statt 0.4. Unter Administration ›
  System lassen sich mehrere Verbindungen verwalten (SMTP mit Vorlagen für Infomaniak und Hostinger, Microsoft 365 über
  Graph, Google Workspace über die Gmail-API), je mit Testmail; genau eine ist Standard. Die bisherige Einstellung wird
  beim Update zur Standard-Verbindung, das Passwort bleibt verschlüsselt und wird nie angezeigt. Steht `MAIL_MAILER` in
  der Umgebung, gilt wie bisher die Umgebung. Ohne geprüfte Standard-Verbindung bleibt die Selbstregistrierung aus.
- **Blueprint 0.11.0 übernommen (vorher 0.6.1, #642, #647, #665):** Die Konformitätsprüfung meldet ihr Ergebnis an den
  Blueprint (auch nach dem Merge eines Update-PRs), CodeQL legt als «Nicht geplant» geschlossene Funde nicht erneut an,
  die Prüfungen kennen Umgebungsvariablen (`[ci] umgebung`), und erzeugte Markdown- und JSON-Dateien sind
  Prettier-konform. Die Lizenzübersicht hat neu einen markierten Block, eigener Text darüber bleibt beim Neuerzeugen
  erhalten. Beim Schliessen eines Issues verschwindet das Status-Label; ist die Testliste nicht abgehakt, öffnet es sich
  wieder. Neue Versionen von `@eduksx/ui` kommen automatisch als Pull Request. Ein finales Release entsteht nur, wenn
  sein Meilenstein erledigt ist; Vorabversionen gehen nur auf test. Die Renovate-Einstellung für `eduksx/core` liegt
  neu in `renovate.json` im Hauptordner und kommt aus `.github/blueprint.toml`; Dependabot nimmt Core aus. Blueprint-
  Dateien tragen Prüfsummen (`.github/blueprint/DATEIEN`), sodass Updates angepasste Dateien sicher erkennen.
- **Lucide-Symbole über `@eduksx/ui` (#645):** `@eduksx/ui` 0.12.0 statt 0.5.1; alle Bediensymbole kommen aus
  `@eduksx/ui/lucide`, `lucide-react` steht nicht mehr in der eigenen `package.json`. Ältere Symbolnamen auf die
  aktuellen umgestellt (z. B. `Trash2` → `Trash`, `Filter` → `Funnel`), das Aussehen bleibt gleich.
- **Lizenzübersicht vollständig (#631):** Alle Fremdkomponenten in `docs/third-party.json` mit Verwendung, Lizenz,
  Link und Einschätzung zum Vermarkten; `@eduksx/ui` und `eduksx/core` werden über ihre GitHub-Releases geprüft statt
  über npm bzw. Packagist (dort nicht veröffentlicht). `docs/LIZENZEN.md` neu erzeugt.
- **Mail-Fuss auf Deutsch (#664):** Statt «All rights reserved.» steht im Fuss der Mails neu «Inhalte unter CC BY 4.0,
  Quellcode unter AGPL-3.0.», passend zu den Lizenzen des Glossary.

### Behoben

- **Composer-Installation trotz fehlerhafter Sicherheitswarnungen (#650):** Zwei Packagist-Warnungen zu
  `laravel/framework` mit fehlerhafter Versionsangabe sperrten jede Version; nur diese zwei sind ausgenommen, dafür
  verlangt das Glossary mindestens Laravel 13.46 (wie EduKSX-Core).
- **Browser-Erweiterung bei unveränderlichen Releases (#640):** Der Workflow lädt die Erweiterung in die Stores, auch
  wenn das Release keine Dateien mehr annimmt; der stündliche Lauf überspringt solche Releases.

## [0.21.0] – 2026-12-06

### Hinzugefügt

- **Browser-Erweiterung 0.21.0: Stand des Index im Menü (#634):** Unter «Index aktualisieren» steht, wie viele
  Begriffe mit den Einstellungen erkannt werden, von wie vielen im Index, und wann er zuletzt abgerufen wurde.

### Geändert

- **Stores der Browser-Erweiterung einzeln wählen (#636):** Der Upload lässt sich auf einzelne Stores beschränken
  (Variable `EXTENSION_STORES` bzw. Eingabe «stores»), etwa zuerst nur Chrome und nach dem Test Edge und Firefox.
- **Farbschema ohne Cookie (#622, EduKSX-UI DS16):** Hell / Dunkel / Wie System wird nur noch im Browser
  (`localStorage`) gespeichert; das Cookie `appearance` und die Middleware `HandleAppearance` entfallen, ein vorhandenes
  Cookie wird gelöscht. Das Skript gegen das Aufblitzen ist der feste Text aus `@eduksx/ui`. Gemeinsame Schlüssel aller
  Module `eduksx:farbschema` und `eduksx:ansicht` (EduKSX-UI #72); die bisherige Wahl aus `appearance` bzw.
  `view-width` wird einmalig übernommen. Datenschutzerklärung (Tabelle Cookies/Speicher) nachgeführt.
- **Umschalter aus `@eduksx/ui`:** Ansicht und Farbschema nutzen die Bausteine `ViewWidthToggle`, `ColorSchemeToggle`
  und `FullscreenButton` (EduKSX-UI DS9/DS15/DS16) – gleiches Aussehen wie in allen Modulen, neu mit Vollbild-Knopf.

- **Branches aufräumen wie im Blueprint:** Der Ablauf heisst neu `branch-aufraeumen` und ist in allen Projekten gleich.
  Branches mit offenem Pull Request bleiben stehen, gemergte `release*`-Branches werden ebenfalls gelöscht (Versionen
  bleiben als Tags), und Branch-Namen wie `repo-…` brechen den Lauf nicht mehr ab.
- **Einbindung 1.2.0: sicher in React, Vue und anderen Single-Page-Apps (#620):** Die Zeile zur Einbindung markiert
  Abkürzungen neu, ohne den Text der Seite zu verändern, und folgt Änderungen der Seite selbst – weitere Aufrufe sind
  nicht mehr nötig. Per Tastatur sind alle Erklärungen über den Knopf «Begriffe auf dieser Seite» erreichbar
  (Alt+Shift+G). Die bisherige Darstellung bleibt mit `data-mode="wrap"` verfügbar; fest eingebundene ältere Versionen
  ändern sich nicht.

### Behoben

- **Browser-Erweiterung: Warnungen von Firefox Add-ons (#632):** Icons im Manifest in ihrer echten Grösse,
  Mindestversion für Firefox für Android 142, Paket für Firefox ohne den dort nicht unterstützten Service Worker.

## [0.20.0] – 2026-12-04

### Hinzugefügt

- **Browser-Erweiterung 0.20.0: Index aktualisieren (#610):** Ein Knopf im Menü lädt den Index sofort neu (mit ETag),
  statt bis zu einem Tag auf den gespeicherten Stand zu warten – etwa nach einem Import.
- **Text prüfen für alle und Rückmeldung zum Begriff (#437):** «Text prüfen» steht ohne Anmeldung zur Verfügung (höchstens
  10 Texte je Minute, 20 000 Zeichen); fehlende Kürzel zählt die Redaktion als Kandidaten, der Text wird nicht gespeichert.
  Auf der Begriffsseite fragt «War diese Erklärung hilfreich?»; Aufrufe und Rückmeldungen sieht nur die Redaktion,
  überwiegend «nein» erscheint unter Prüfbedarf.
- **Quellen beobachten und Paten je Kategorie (#438):** Herkünfte lassen sich unter Listen › Herkunft beobachten:
  Ändert sich die Seite, werden die Begriffe dieser Herkunft zur Prüfung fällig und neue Kürzel erscheinen als Kandidaten;
  ist sie nicht erreichbar, erscheint das unter Prüfbedarf. Jede Kategorie kann einen Paten haben, der einmal im Monat
  per Mail auf fällige Begriffe hingewiesen wird.
- **Kandidaten mit Langform, Punkten und KI-Recherche (#603, #604, #605):** Kandidaten aus beobachteten Quellen kommen
  mit Langform und Fundstelle; «Als Entwurf anlegen» übernimmt die Langform. Kandidaten werden über alle Kanäle bewertet
  und nach Punkten sortiert; Kantone, Monate, Masseinheiten, Dateitypen und Ähnliches werden nicht mehr gesammelt. Neu
  recherchiert eine KI auf Wunsch wöchentlich die besten Kandidaten nur aus ihren Fundstellen und reicht Vorschläge ein
  (Vorgabe aus); alternativ listet der MCP-Server die Kandidaten für eine geplante KI-Aufgabe.
- **KI-Recherche als Vorschläge (#588, #597, #608):** Über die API lassen sich jetzt alle Felder vorschlagen (auch Herkunft,
  Aliase, Gültigkeit, Status, Übersetzungen und das Kennzeichen «KI-unterstützt»), auch zu Entwürfen. Unter Vorschläge ›
  «Gesammelt prüfen» übernimmt oder lehnt die Redaktion viele Vorschläge auf einmal ab, Feld für Feld abwählbar. Die
  KI-Anleitung beschreibt den Weg über die API mit zwei Prompts. Der Prompt zum Kopieren fragt jetzt Schritt für Schritt
  nach Weg (mit Servicekonto Vorschläge, sonst Datei), Quellen (vorhandene Herkünfte als Standard, neue Adresse als
  eindeutig bestimmte neue Herkunft), Thema und Umfang und beginnt erst nach einem bestätigten Ausführungsplan; wo der
  Assistent es kann, erscheinen Fragen und Plan als klickbare Antworten, sonst als nummerierte Liste. Schwerpunkt
  Kanton Zürich. Seite und Markdown zeigen die Adressen der jeweiligen Umgebung; Beispiele berichtigt.
- **MCP-Server mit Token (#491):** Mit dem Token eines Servicekontos zeigt der MCP-Server je nach Scope zusätzlich
  Werkzeuge zum Vorschlagen neuer Begriffe und von Änderungen, zum Stand eines Vorschlags, zum Arbeitsstand (auch
  Entwürfe, neuer Scope «Arbeitsstand lesen») und zur Darstellung der eigenen Organisation. Begrenzer je Token, Protokoll
  ohne Eingaben; veröffentlichen kann eine KI nie.

### Geändert

- **Protokollierung nach Plattform (#586):** Fehlerseiten zeigen eine Fehlernummer, mit der der Support den Eintrag im
  Protokoll findet. Das Sicherheitsprotokoll und der Änderungsverlauf werden nur noch 1 Jahr aufbewahrt (Höchstfrist der
  Plattform); die Datenschutzerklärung ist dazu als Version 1.1 nachgeführt.
- **Passwortregeln nach Plattform (#585):** Neue Passwörter brauchen mindestens 15 Zeichen, mit zweitem Faktor 12 (bis
  128); Vorgaben zu Gross-/Kleinbuchstaben, Ziffern und Sonderzeichen entfallen. Wer sich mit einem kürzeren Passwort
  anmeldet, erhält einen Hinweis. Der Abgleich mit bekannten Lecks über einen externen Dienst ist nur noch per Schalter aktiv.

### Behoben

- **Einbindung 1.1.2:** neu gebaut nach der Änderung am gemeinsamen Ladecode; Verhalten unverändert. Die feste Version 1.1.1
  bleibt unverändert, damit ihr Integritätswert gültig bleibt.
- **Abhängigkeit:** DOMPurify (über das Diagramm-Paket) auf 3.5.1 angehoben – behebt eine bekannte Lücke der Stufe «hoch».
- **Befunde aus dem Pentest behoben (#612, #613):** Fehlermeldungen der Eingabeprüfung erscheinen auf Deutsch statt
  als interne Schlüssel. Die API antwortet auf ein gültiges Token ohne den nötigen Scope mit 403 und nennt den Scope.

## [0.19.0] – 2026-12-03

### Hinzugefügt

- **Einsammeln: Text aus Datei prüfen (#434):** «Text prüfen» nimmt neben eingefügtem Text auch eine Datei an (Text,
  Markdown, CSV, Webseite als HTML oder Word als .docx). Die Datei wird nur gelesen und nicht gespeichert; Text aus einem
  PDF wie bisher kopieren und einfügen.
- **Einsammeln: Kandidaten merken (#435):** Unbekannte Kürzel aus «Text prüfen» landen als Kandidaten in Administration ›
  Kandidaten (nur das Wort mit Zähler, nie der Text); weitere Funde zählen hoch. Verworfene erscheinen in «Text prüfen»
  nicht mehr. Neu lässt sich ein Kandidat als Alias eines bestehenden Begriffs erledigen; «Als Entwurf anlegen» markiert
  ihn beim Speichern als erledigt.
- **Einsammeln: Prüfintervall (#436):** Jeder Begriff hat eine nächste Prüfung, Vorgabe 24 Monate, je Kategorie in den
  Listen einstellbar (bei mehreren Kategorien gilt das kürzeste Intervall). Fällige Begriffe stehen in Einsammeln ›
  Prüfbedarf. «Geprüft, unverändert» (ab Moderation) schiebt die nächste Prüfung ohne neue Revision und steht im
  Verlauf; jede neue Revision setzt sie ebenfalls neu. Bisherige Begriffe ohne Datum gelten 24 Monate nach der letzten
  Prüfung bzw. Änderung als fällig.
- **Revisionen vergleichen (#529):** Im Verlauf eines Begriffs lassen sich zwei beliebige Revisionen nebeneinander
  vergleichen (Vorgabe: veröffentlichter Stand gegen Entwurf). Angezeigt werden nur geänderte Felder, auf Wunsch alle;
  Wortunterschiede in Beschreibung, Notiz und Übersetzungen sowie hinzugefügte und entfernte Kategorien, Herkünfte, Aliase,
  Links und Beziehungen sind hervorgehoben. Aus dem Vergleich lässt sich eine Revision wiederherstellen.

### Geändert

- **Vollexport des Intranets übernehmen (#85):** Der Excel-Import nimmt den Vollexport des Intranets an: die eigenen
  Spalten des Intranets werden ignoriert und in der Vorschau genannt, «Doppelte geprüft» wird als «mehrdeutig belassen»
  übernommen (abweichende Gruppen nur gemeldet), «Erstellt»/«Geändert» stehen im Journal. Felder, die seit dem letzten
  Import im Glossary geändert wurden, sind in der Vorschau markiert.
- **Servicekonten: Scopes nachträglich ändern (#554):** Die Berechtigungen eines Servicekontos lassen sich jetzt ändern,
  ohne ein neues Token zu erstellen; bestehende Token erhalten sofort die neuen Rechte. Die Änderung steht im Protokoll.
- **Trusted Types für den Service Worker (#512):** Die WebApp registriert ihren Service Worker über die eigene Regel
  `glossary-sw` (nur `/sw.js`); der CSP-Bericht dazu entfällt. Die Richtlinie nennt die zugelassenen Regeln.
- **Datenschutzerklärung Version 1.0:** Die Datenschutzerklärung ist kein Entwurf mehr. Neu darin: Melden von Begriffen
  aus Erweiterung und Einbindung, Statistik ohne Personenbezug, KI-Assistenten (MCP), Anmeldung mit Microsoft als
  freiwillige Wahl, Cloudflare nur DNS, Aufsicht EDÖB. Das Audit-Protokoll wird neu nach 2 statt 5 Jahren gelöscht.
  Angemeldete Personen werden einmal um Kenntnisnahme der neuen Version gebeten.
- **Sicherheitshinweise per Mail (#351):** Nach einer Passwortänderung, einem zurückgesetzten Passwort und dem
  Einrichten des zweiten Faktors erhält das Konto einen Hinweis per Mail – wer das nicht selbst veranlasst hat, kann
  sofort reagieren. Dazu ein Bedrohungsmodell je Funktion in der Dokumentation.
- **Branches aufräumen (#571):** Nach dem Merge eines Pull Requests wird sein Branch automatisch gelöscht; jeden
  Sonntag räumt ein Ablauf liegengebliebene, bereits gemergte Branches auf.
- **Browsererweiterung mit eigener Version (#567, #568, #569):** Die Erweiterung erhält nur noch eine neue Version, wenn
  an ihr eine Funktion hinzukommt oder ein Fehler behoben wird; nur dann geht sie in die Stores. Das Menü zeigt die
  installierte Version. Behoben: «An EduKSX-Glossary senden» funktionierte in den Store-Versionen nicht, weil eine Datei
  im Paket fehlte. Version der Erweiterung: 0.19.0.
- **Angemeldete Seiten nicht zwischenspeichern (#537):** Mit Anmeldung senden alle Seiten `Cache-Control: no-store,
  private`, damit der Browser sie z. B. auf einem geteilten Schul-PC nicht aufbewahrt. Öffentliche Seiten und die API
  ohne Anmeldung bleiben unverändert.
- **CI: Abhängigkeiten- und Secret-Scan (#538):** Die Prüfung scheitert bei bekannten Lücken ab Stufe «hoch» in
  Composer- oder npm-Paketen und bei eingecheckten Geheimnissen in neuen Commits (Gitleaks); Ausnahmen begründet in
  `.gitleaks.toml`. Symfony-Pakete auf die aktuellen Patch-Versionen angehoben.
- **Sicherheits-Kopfzeilen auch für statische Dateien (#542):** Der Webserver im Image setzt `Strict-Transport-Security`
  (nur über HTTPS) und `Permissions-Policy` auch für Skripte, Schriften und Bilder unter `/build`.
- **Suchen ohne Treffer ohne mögliche Personendaten (#449):** Eingaben mit «@», mehr als fünf Ziffern oder mehr als
  vier Wörtern werden nicht mehr gespeichert (z. B. Mailadressen, Telefon- oder AHV-Nummern, ganze Sätze). «Gesucht»
  in Einsammeln zeigt nur Suchen, die mindestens zweimal vorkamen.

## [0.18.1] – 2026-12-01

### Behoben

- **Entwicklungs-Sync auf SQLite (#555):** Grosse Uploads brachen mit «database is locked» ab, sobald ein anderer
  Schreibvorgang (z. B. die Sicherung) dazwischenkam; Transaktionen holen die Sperre jetzt sofort und warten. Der
  Vergleich zeigt zudem Begriffe mit gleichem Inhalt, die nur auf einer Seite veröffentlicht sind («nur Status
  verschieden»), und schlägt vor, sie auch dort zu veröffentlichen.
- **Erweiterung in den Stores (#551):** Firefox Add-ons lehnte die Kategorien ab («Other» nicht zusammen mit einer
  anderen); jetzt nur «Language Support». Lehnt ein Store ab, steht seine Begründung im Protokoll des Ablaufs «stores».

## [0.18.0] – 2026-12-01

### Geändert

- **Erweiterung für Edge Add-ons (#545):** Der Build erzeugt zusätzlich ein Paket für Edge
  (`eduksx-glossary-extension-<Version>-edge.zip`), weil Edge das für Firefox nötige `background.scripts` ablehnt. Der
  Ablauf «stores» lädt dieses Paket in Edge Add-ons; Chrome, Firefox und der Download am Release bleiben unverändert.
- **Einstellungen über eduksx/core 0.4 (#523):** Die Einstellungen laufen über den Baustein von Core (Vorrang
  Umgebung → Administration → Vorgabe unverändert). Änderungen stehen zusätzlich in der Historie `data_changes`; das
  Protokoll in der Administration zeigt sie wie bisher. «GitHub-Repository» ist ein Text mit Muster «Besitzer/Repository».
- **Protokoll nach eduksx/core 0.3 (#521):** Im Image (`LOG_FORMAT=json`) schreibt `stderr` das Format von Core: Zeit
  in UTC, `request_id`, `trace_id` (W3C traceparent), Modul und Version; Personendaten werden maskiert. Befristetes
  Debug je Organisation (`php artisan eduksx:debug`) und Protokollpaket für den Support stehen damit bereit.
- **Stack (#518):** PHP 8.5, CI mit Node 26 und PostgreSQL 18 (EduKSX-Architektur KONZEPT-STACK ST2).
- **`@eduksx/ui` (#518):** Bezug über das gebaute Paket am Release (`eduksx-ui-0.1.0.tgz`) statt als git-Abhängigkeit;
  npm 11 (Node 26) führt `prepare` mit `ignore-scripts=true` nicht mehr aus (EduKSX-UI #62).
- **Image mit PHP 8.5 (#518):** OPcache ist ab PHP 8.5 fest eingebaut und wird nicht mehr als Erweiterung
  installiert; Node im Build auf `node:26-trixie-slim`.

### Geändert

- **Excel-Import prüfen (#505, #508, #510, #514, #527):** Einzelne Zeilen lassen sich abwählen («alle wählen» / «keine»), Bezeichnung und
  Inhalt stehen sauber ausgerichtet untereinander. Neue Schalter: «Alle importierbaren Felder anzeigen» (auch leere und
  unveränderte, bei Änderungen mit dem bisherigen Wert), «Detailauswahl» (einzelne Felder nicht importieren) und «Werte
  überschreiben» (Wert anklicken und vor dem Import ändern, mit «Erneut prüfen») sowie «Alle als KI-unterstützt
  recherchiert markieren» (#508, für neue Begriffe ohne Angabe in «Recherche»); alle standardmässig aus.
  Zeilen ohne ID werden einem bestehenden Begriff mit gleicher Abkürzung und Bezeichnung zugeordnet (Gross/Klein und
  Leerzeichen egal), statt ihn ein zweites Mal anzulegen; passen mehrere, meldet der Import einen Fehler.
  Unveränderte Zeilen erscheinen als «existiert bereits» und sind nicht gewählt.
  Bei geänderten Begriffen trägt jedes Feld das Label «neu» (bisher leer) oder «geändert» (bisheriger Wert
  durchgestrichen darüber); Filter «Nur Zeilen mit überschriebenen Werten».
- **Icons nur noch aus EduKSX-UI (22.11.2026):** neue Abhängigkeit `@eduksx/ui` (Repo EduKSX-UI, MIT). `public/icon.svg`
  und `public/favicon.svg` erzeugt `scripts/eduksx-icons.mjs` vor `build`/`dev` aus dem Paket (nicht mehr im Repo);
  `GlossaryIcon` nutzt `EduksxIcon`; die Icons der Browser-Erweiterung kommen beim Bauen aus dem Paket; die
  Produktseite (`site/`) verweist direkt auf EduKSX-UI.

- **Farbwerte wie EduKSX-UI (EduKSX-UI #16):** Feldrahmen `--input` hell `#8a94a6`, dunkel `#6b7a90` (mind. 3 : 1 zur
  Fläche, WCAG 1.4.11; neues Prüfpaar im ContrastTest). `--brand`, `--brand-accent`, `--brand-ink` entfernt; die Farbe
  «brand» der Palette nutzt für Punkt, Balken und Symbol `--brand-orange`.

### Neu

- **Sicherheitsnachweis (#530, #531, #532, #533):** Pentest-Matrix PT-01 bis PT-14 als automatisierte Tests
  (`tests/Feature/Pentest`), Nachweisliste nach OWASP ASVS Level 2 (`docs/ASVS-L2.md`), Übersicht und Befunde in
  `docs/SECURITY-REVIEW.md`, Anleitung für den Pentest mit kostenlosen Werkzeugen (`docs/PENTEST-SELBST.md`) und
  automatischer Scan mit OWASP ZAP gegen test (Workflow `zap`, wöchentlich und von Hand).
- **Hauptlink und weitere Links (#536):** Pro Begriff gibt es neben dem Hauptlink («URL») beliebig viele weitere
  Links mit optionalem Titel. Wird der Hauptlink ersetzt (z. B. per Excel-Import), bleibt der bisherige als weiterer
  Link erhalten; im Formular macht «Zum Hauptlink machen» einen weiteren Link zum Hauptlink und tauscht. In der
  Importvorschau sind Links anklickbar, und pro Zeile lässt sich wählen, ob der neue oder der bisherige Link Hauptlink
  wird. Excel-Spalte «Weitere Links» (`Titel | URL; URL`), API v1 und MCP mit `links`, Begriffsseite mit «Weitere
  Links». Vorschläge (Formular und API) können weitere Links enthalten; beim Zusammenführen bleiben die Links aller
  Begriffe erhalten.
- **Badge zur Recherche (#479):** Begriffe, die mit KI-Unterstützung recherchiert wurden, zeigen «KI-unterstützt
  recherchiert» auf der Begriffsseite, in der Einbindung und in der Browser-Erweiterung, in Liste, Tabelle und Kacheln
  kurz «KI». Moderator/innen bestätigen mit «Als geprüft bestätigen»; danach steht auf der Begriffsseite «Von Mensch
  geprüft» mit Datum, in Liste, Tabelle und Kacheln entfällt das Label. Neue Spalte «Recherche» im
  Excel (der Import setzt höchstens «KI-unterstützt»), Filter «KI-unterstützt, noch nicht geprüft» in der Redaktion,
  API mit `research_basis` und `reviewed_at`. Einbindung 1.1.0.
- **Mit KI recherchieren (#481):** Neue Seite mit Anleitung, Prompt zum Kopieren und leerer Vorlage, damit mit einem
  KI-Assistenten recherchierte Begriffe ohne Nacharbeit durch den Excel-Import laufen (Bestand über die API prüfen,
  Regeln für Inhalte und Quellen, Recherche «KI-unterstützt»). Auch als Markdown und auf GitHub Pages; Spalten und Werte
  kommen aus dem Code.
- **Entwicklungs-Sync dev ↔ test ↔ prod (#478, #503):** Administration › System › Sync mit Gegenstellen (Adresse
  und Token eines Servicekontos dort). Der Vergleich liest beide Seiten und zeigt pro Begriff, Kategorie und Herkunft
  den Zustand (nur hier, nur dort, hier bzw. dort geändert, Konflikt) mit den Änderungszeitpunkten beider Seiten und
  den Unterschieden je Feld. Die Richtung ist pro Zeile wählbar, vorgeschlagen wird der jüngere Stand; «Synchronisieren»
  legt Fehlendes an und aktualisiert Unterschiedliches als neue Revision in beide Richtungen, mit dem Status der Quelle
  (veröffentlicht nur mit dem Recht dazu), ohne je zu löschen. «Ganze Instanz ersetzen» übernimmt den ganzen Stand
  der Gegenstelle ohne Konten, mit anonymisierten Personendaten und vorheriger Sicherung. Rolle je Umgebung
  (`GLOSSARY_SYNC_ROLE`: Master, Test, Entwicklung), Scopes `glossary:sync.read`, `.write` und `.publish`.
- **Statistik ohne Cookies (#495):** Administration › Statistik zeigt pro Tag, wie oft Begriffe aufgerufen werden –
  getrennt nach Website, Browser-Erweiterung, Einbindung, API und MCP –, die meistgenutzten Begriffe, die geschätzten
  aktiven Installationen der Erweiterung und die Webseiten mit Einbindung. Gespeichert werden nur Tageszähler: keine
  Cookies, keine IP-Adressen, keine Wiedererkennung; der Cookie-Hinweis bleibt unverändert. Einbindung und
  Web-Komponenten 1.1.1.
- **MCP-Server für KI-Assistenten (#261):** Unter `/mcp` lesen Assistenten wie Claude, ChatGPT, Copilot oder Rovo
  veröffentlichte Begriffe: suchen, Begriff abrufen, Abkürzung auflösen, Abkürzungen in einem Text erklären sowie
  Kategorien und Herkunft – mit Permalink und Lizenzhinweis, ohne Anmeldung (60 Anfragen pro Minute). Texte zum
  Erklären werden nicht gespeichert. Einschalten in den Einstellungen bzw. mit `GLOSSARY_MCP`; Anleitung auf der
  Entwicklerseite.
- **Begriff melden aus Erweiterung und Einbindung (#480, #400):** In der Browser-Erweiterung ein Wort markieren und mit
  Rechtsklick «An EduKSX-Glossary senden»; in der Erklärbox «Erklärung falsch?». Vor dem Senden zeigt ein Dialog, was
  übertragen wird (nur Wort, freiwilliger Kommentar und Adresse der Seite ohne Abfrage). Geht auch ohne Anmeldung;
  angemeldete Personen erkennt die Erweiterung. Alles landet als Kandidat in der neuen Seite Administration ›
  Kandidaten (als Entwurf anlegen, erledigt, verwerfen) – nichts wird ohne Redaktion sichtbar. Schutz durch Abruflimit,
  Sperrliste und einen Schalter, der nur das anonyme Melden sperrt. Für Webseiten mit Einbindung: `data-report="true"`
  bzw. `<glossary-search report>`, wenn die Webseite in den Einstellungen eingetragen ist (Einbindung 1.1.0,
  Web-Komponenten 1.1.0). In Firefox fragt die Erweiterung beim ersten Melden nach der Zustimmung zur Datenübertragung
  (optionale Datenerhebung «Website-Inhalte» und «Browserverlauf»); ohne Zustimmung sendet sie nichts. Store-Texte und
  Datenschutzangaben für Chrome, Edge und Firefox entsprechend nachgeführt.

### Geändert

- **Content Security Policy (#397):** Alle Seiten senden zusätzlich eine vollständige Richtlinie mit Nonce für Scripts
  und Stile sowie Trusted Types, vorerst nur als Bericht (`Content-Security-Policy-Report-Only`, Verstösse unter
  `/csp-bericht` im Protokoll). Mit `GLOSSARY_CSP_ENFORCE=true` wird sie erzwungen. Turnstile ist als eingebettete
  Quelle erlaubt.
- **Einbindung: erste Fundstelle je Ansicht (#474):** `EduksxGlossary.scan(element, { firstOnly: true })` markiert in
  Single-Page-Apps auf jeder Ansicht die erste Fundstelle je Begriff, `EduksxGlossary.reset()` setzt die gemerkten
  Begriffe zurück. Ohne diese Aufrufe bleibt alles wie bisher. Die Browser-Erweiterung erkennt Ansichtswechsel selbst.

## [0.17.1] – 2026-11-16

### Neu

- **Mail-Protokoll (#463):** Administration › System zeigt die Warteschlange (wartend, fehlgeschlagen, erneut versuchen
  oder verwerfen) und die zuletzt versendeten Mails – mit Zeit, Art und gekürzter Adresse, ohne Inhalt. Fehlgeschlagene
  Aufträge werden jetzt festgehalten. Einträge werden nach 90 Tagen gelöscht.
- **Einladung automatisch angenommen (#461):** Wer mit einer eingeladenen Adresse ein Konto anlegt, ist nach dem
  Bestätigen der Adresse Mitglied der Organisation; der einladende Organisations-Admin erhält einen Hinweis. Offene
  Einladungen, die so schon erledigt sind, werden auch nachträglich beim Anmelden bzw. beim Öffnen der Organisation
  bereinigt.
- **Domain der Organisation (#462):** Organisations-Admins übernehmen die Domain ihrer bestätigten Adresse (eine je
  Organisation, keine öffentlichen Mail-Anbieter) und können Konten dieser Domain automatisch aufnehmen. Die Personen
  und die Organisations-Admins erhalten eine Mail, austreten ist jederzeit möglich; die Administration kann eine Domain
  lösen.
- **Als Moderator/in bewerben (#460):** Nach der Anmeldung erscheint einmal ein Hinweis; bewerben geht unter «Mein Konto»
  mit kurzer Begründung (Voraussetzung: zweiter Faktor und bestätigte E-Mail-Adresse). Admins sehen alle Anfragen unter
  Administration › Benutzer › Anfragen, erhalten bei einer neuen Bewerbung eine Mail und nehmen an oder lehnen mit
  Begründung ab; die Person erhält eine Mail.

### Geändert

- **Hinweise wieder anzeigen (#469):** «Mein Konto» listet weggeklickte und einmalige Hinweise und zeigt sie auf Wunsch
  wieder an; «Ansichten und Cookies löschen» setzt alles zurück, was der Browser für das Glossary gemerkt hat.
- **Benutzerverwaltung (#458):** Die Liste zeigt zuerst nur aktive Konten, gesperrte über «Gesperrt» bzw. «Alle». Auf
  Wunsch sind die Konten nach Organisation gruppiert, die Gruppen anfangs eingeklappt.

### Behoben

- **Administration › Begriffe schneller (#454):** Die Liste lädt nur noch die nötigen Revisionen, misst die
  Spaltenbreiten an den ersten Zeilen und zeigt die übrigen schrittweise an.
- **Hinweis «Handy verloren?» (#456):** Die Seite «Zweiter Faktor» beschreibt den Weg über die Anmeldung bzw. die
  Administration statt eines Serverbefehls.

## [0.17.0] – 2026-11-15

### Neu

- **Organisationen in der Administration (#412, #413, #414):** Unter «Benutzer» gibt es die Reiter Benutzer und
  Organisationen. Die Liste der Konten zeigt die Organisation mit Rolle, die letzte Anmeldung und das Datum der
  Anlage. Organisationen erscheinen mit Mitgliedern, Organisations-Admins und offenen Einladungen. Die Detailseiten von
  Konto und Organisation zeigen alle Angaben lesend, ohne Passwörter, Codes oder Token.
- **Zweiter Faktor durch Organisations-Admins (#404):** In «Meine Organisation» löschen Organisations-Admins den
  zweiten Faktor eines Mitglieds, etwa nach Verlust des Handys. Das Mitglied wird abgemeldet und erhält eine Mail.
  Andere Organisations-Admins und Konten mit weiteren Rechten bleiben der Administration vorbehalten.
- **Zweiten Faktor selbst zurücksetzen (#403):** Wer keinen Zugriff mehr auf die Authenticator-App hat, fordert im
  Schritt «Code» einen Link per Mail an und bestätigt dort mit E-Mail und Passwort. Danach ist der zweite Faktor
  entfernt, und nach der nächsten Anmeldung wird das Einrichten angeboten. Gilt für Konten ohne erhöhte Rechte.
- **E-Mail-Adresse ändern (#416):** In «Mein Konto» lässt sich die Adresse ändern. Ein Link geht an die neue Adresse,
  die bisherige erhält einen Hinweis; erst nach der Bestätigung gilt die neue.
- **Verlauf (#417):** «Mein Konto», «Meine Organisation» (für Organisations-Admins) und die Detailseiten der
  Administration zeigen ganz unten einen aufklappbaren Verlauf: wer wann was geändert hat, auch Änderungen durch
  Administration und Organisations-Admins. Personenbezogene Werte erscheinen nur als «geändert».
- **Impressum (#411):** Neue Seite `/impressum`, verlinkt in der Fusszeile. Die Angaben trägt jede Instanz unter
  Administration › Einstellungen › Impressum ein (oder in der Umgebung). Die Datenschutzerklärung nennt die
  verantwortliche Stelle.

### Geändert

- **Lesefassung im breiten Format (#441):** Auf breiten Bildschirmen zeigt die Lesefassung auf GitHub Pages je Begriff
  eine Zeile mit Abkürzung, Begriff, Kurzbeschreibung und Kategorien, mit Zebrastreifen.
- **Zweiter Faktor bei der Anmeldung (#440):** «Code eingeben» zeigt das Konto, mit dem man sich anmeldet, und
  bietet «Mit anderem Konto anmelden» an.
- **GitHub und Lesefassung (#409, #410):** README und Hinweise zum Betrieb beschreiben den Stand der öffentlichen Beta.
  Die Lesefassung auf GitHub Pages holt die Begriffe täglich aus der öffentlichen API und hat ein Produkt-Intro.
- **Rechtliches, Datenschutz und Hilfe (#406, #407, #408):** «Rechtliches» erklärt kurz, was CC BY 4.0 für die
  Begriffe und AGPL-3.0 für den Code heisst, und listet die Lizenzen aller ausgelieferten Teile und der wichtigsten
  Drittkomponenten mit Link auf den vollständigen Lizenzbericht. Die Datenschutzerklärung (Entwurf) und die Hilfe
  beschreiben den aktuellen Stand (Verlauf, E-Mail ändern, zweiter Faktor, Browsererweiterung, Cookies).
- **Liste der Begriffe (#425):** Jeder Begriff zeigt seine Version als kurzen Tag (z. B. «V2») ganz rechts, in den
  Kacheln unten rechts. In der Balken-Ansicht ist jede zweite Zeile leicht hinterlegt, Begriffe ohne Abkürzung tragen
  den fetten Hinweis «k. Abk.», Kategorien stehen direkt nach dem Begriff und die Herkunft rechtsbündig in derselben
  Zeile, beide mit kleiner Beschriftung.
- **Mehr Details in der Liste (#428):** Gültigkeit und der Hinweis «angepasst» (eigene Darstellung bzw. die der
  Organisation) stehen immer unter dem Begriff, wenn gesetzt. Der Schalter «Mehr Details» blendet Aliase,
  Beschreibung, Quelle, Permalink und das Datum der Version ein; die Wahl bleibt im Browser gemerkt.
- **Öffentliche Beta (#401):** Der Hinweis oben auf jeder Seite sagt jetzt, dass das Glossary als öffentliche Beta
  nutzbar ist, und lädt zu Rückmeldungen ein.
- **Anmeldung (#402):** «Passwort vergessen?» steht unter dem Anmelde-Button, sobald der Mailversand eingerichtet
  ist, auch wenn die Registrierung zu ist. «Konto erstellen» steht daneben, wenn die Registrierung offen ist.
- **Mailserver einrichten (#405):** In Administration › System führt ein Button neben «Testmail senden» direkt zum
  Formular für den Versand.
- **Mein Konto (#418):** «Meine Organisation» kommt direkt nach den eigenen Angaben.
- **Art der Einrichtung (#415):** In «Mein Konto» stehen neu Persönlich, Primarschule, Sekundarschule, Gesamtschule,
  Firma – Dienstleister, Volksschulamt, Gemeindeamt, Kanton, Datenschutz und andere zur Wahl; bei den Schulen zusätzlich
  «Einheitsgemeinde». Das Feld daneben heisst «Schule / Gemeinde / Organisation / Behörde».

### Behoben

- **Sicherheits-Review (#445, #446, #447, #448):** Konten ohne eigenes Passwort löschen sich nur noch über einen Link an
  die eigene Adresse oder mit dem Code des zweiten Faktors. Neue Wiederherstellungscodes verlangen den aktuellen Code
  und lösen eine Hinweismail aus. Die API reserviert einen Idempotency-Key vor der Aktion, gleichzeitige Anfragen
  erhalten 409. Der Excel-Import weist Dateien ab, die entpackt grösser als 50 MB sind.
- **Lizenz der Browsererweiterung (#408):** Der ZIP liegt jetzt die MIT-Lizenz bei, unter der die Erweiterung steht.

## [0.16.0] – 2026-11-15

### Neu

- **Browsererweiterung zum Herunterladen (#385, #386):** Jedes Release enthält die Erweiterung für Chrome, Edge und
  Firefox als ZIP. Die Seite «Für Entwickler» verlinkt sie und erklärt, wie man sie von Hand installiert. Die Erweiterung
  trägt jetzt die Version der App und das aktuelle Logo. Sobald die Store-Konten eingerichtet sind, kommt jede neue
  Version automatisch in den Chrome Web Store, zu Edge Add-ons und zu Firefox Add-ons. Für Firefox erklärt die
  Erweiterung, dass sie keine Daten erhebt, und braucht deshalb Firefox 140 oder neuer.
- **Sitemap und Suchmaschinen (#393):** Die öffentliche Instanz liefert `/sitemap.xml` mit allen veröffentlichten
  Begriffen und eine `robots.txt`, die auf die Sitemap zeigt. Andere Instanzen wie Test- und Entwicklungsumgebungen
  oder selbst gehostete Kopien erscheinen nicht in Suchmaschinen; einschalten mit `GLOSSARY_SUCHMASCHINEN=true`.

### Behoben

- **Wiederherstellen mit Schlüssel der Quelle (#387):** `glossary:wiederherstellen` entfernt Leerzeichen und
  Zeilenumbrüche aus dem eingegebenen Schlüssel und liest ihn mit `--schluessel-datei=` auch aus einer Datei. Passt die
  Form nicht, nennt die Meldung die erwartete Form und Länge, ohne den Schlüssel anzuzeigen.
- **Sicherheitskopfzeilen (#396):** `X-Content-Type-Options` und `Referrer-Policy` kommen nur noch einmal (vorher
  doppelt), der Server nennt keine Version mehr, und das Sitzungs-Cookie trägt über HTTPS das Präfix `__Host-`. Nach dem
  Update ist man einmal abgemeldet.

## [0.15.0] – 2026-11-14

### Neu

- **Datenmodell-Diagramm bedienbar (#371, #376, #378):** Auf der Seite «Für Entwickler» lässt sich das Diagramm einpassen,
  vergrössern, verkleinern, verschieben (Maus oder Finger) und im Vollbild ansehen; zoomen auch mit Ctrl/⌘ + Mausrad
  oder zwei Fingern. «SVG» lädt das ganze Diagramm in Originalgrösse und hell herunter, «PDF …» öffnet es als eine Seite
  in der Druckansicht zum Speichern als PDF.
- **Alle Einstellungen auf einer Seite (#366):** Administration › Einstellungen zeigt neben den einstellbaren Werten
  auch die Umgebung (`.env`) zum Ansehen – mit Herkunft je Wert, Geheimnisse nur als «gesetzt». Neu einstellbar:
  Token für die Metriken (erzeugen, erneuern, entfernen), Adresse des Quellcodes und die Passwortpflicht für Dumps.
  Werte in der Administration gelten sofort; ist ein Wert in der Umgebung gesetzt, hat er Vorrang und ist gesperrt.
- **Sicherung und Wiederherstellung auf dev (#355):** Administration › System › «Vollständige Sicherung (Restore)»:
  vor einem Versuch eine Sicherung auf dem Server anlegen und sie später wieder einspielen – oder einen Dump
  hochladen. Konten mit Passwort und zweitem Faktor, Anmeldungen über Microsoft, Rollen und die laufenden Sitzungen
  bleiben; alles andere kommt aus der Sicherung. Der Stand davor wird automatisch gesichert. Nur mit
  `GLOSSARY_DEV_BACKUPS=true` (dev).
- **PostgreSQL im Stack (#357):** Zusatz `compose.postgres.yaml` mit PostgreSQL 18 nur im internen Netz; die App
  erhält einen Zugang nur auf das Schema `glossary`, die Passwörter liegen als Dateien in `secrets/`. Das
  Installationsskript fragt «SQLite oder PostgreSQL» und bietet bei einer bestehenden Installation die Umstellung an.
  Beim ersten Start mit PostgreSQL übernimmt die App eine vorhandene SQLite-Datenbank automatisch (Kopie vorher,
  Zählung je Tabelle; bei Abweichung startet sie nicht). Auf PostgreSQL sichert der Container mit einem Dump vor jedem
  Update und täglich; die Sicherung ausser Haus nimmt ihn mit. Das Image enthält jetzt den Treiber für PostgreSQL.
- **API Stufe 2 (#347, #348, #349, #350):** Servicekonten können einen eigenen offenen Vorschlag mit
  `DELETE /api/v1/proposals/{id}` zurückziehen; nötig ist `If-Match` mit dem ETag aus GET bzw. POST (fehlt: 428,
  veraltet: 412). `POST /api/v1/proposals` nimmt `Idempotency-Key` an: Wiederholungen liefern dieselbe Antwort ohne
  zweiten Vorschlag. Die OpenAPI nennt je Operation Zweck und Datenklassen; die CI vergleicht sie mit dem letzten
  Release und schlägt bei brechenden Änderungen fehl.
- **Protokolle und Metriken (#192):** Im Container schreibt die Anwendung ihre Protokolle als JSON, eine Zeile je
  Eintrag mit Anfrage-ID, Modul und Version (`LOG_FORMAT=json`). Mit `GLOSSARY_METRICS_TOKEN` gibt es unter `/metrics`
  Metriken für Prometheus: Anfragen und Antwortzeiten je Bereich, Anmeldungen, veröffentlichte Begriffe, offene
  Vorschläge, Warteschlange – ohne Personendaten, nur mit Token.
- **Plugins für Gastgeber (#338):** Der Steckbrief nennt unter `ui` die Web-Komponenten (`/ui/v1/glossary.js`), die
  Kachel «Glossary-Suche» (`<glossary-search>`, öffentlich) und die Suche für Gastgeber. Mit einer Script-Zeile lässt
  sich die Suche in eine beliebige Seite einbinden – ohne Anmeldung, nur öffentliche Daten, ohne Cookies.
- **Einsammeln (Prototyp, #360):** Administration › «Einsammeln» mit «Text prüfen» (unbekannte Kürzel samt vermuteter
  Langform aus einem eingefügten Text, als Entwurf übernehmen), «Gesucht» (häufigste Suchen ohne Treffer) und
  «Prüfbedarf» (Regeln für veröffentlichte Begriffe). Der geprüfte Text wird nicht gespeichert. Das Konzept dazu steht zur Abnahme (`docs/KONZEPT-EINSAMMELN.md`).

### Geändert

- **Seitenbreite (#369, #382):** Einsammeln, Suchen ohne Treffer, Servicekonten, Einstellungen, Papierkorb, System und
  die Seite «Für Entwickler» folgen der gewählten Breite (Darstellungsoptimiert, Breit, Voll), ebenso die Leisten mit
  Mitteilungen (News, Cookies, neue Version, App installieren); Fliesstext bleibt auf Lesebreite.
- **«Für Entwickler» im Menü der Administration (#383).**
- **Vorschläge mit UUID (#344):** Vorschläge haben intern eine UUID als Schlüssel; Adressen wie `/vorschlaege/…` und
  die API verwenden sie. Die gewohnte «Vorschlag Nr. …» bleibt als Anzeige. Bestehende Vorschläge und ihr Verlauf
  werden beim Update vollständig übernommen.
- **Lizenz AGPL-3.0 (#336):** Der Code steht ab dieser Version unter der GNU Affero General Public License 3.0 oder
  später (bisher MIT; frühere Versionen bleiben MIT). Die Daten bleiben unter CC BY 4.0. Die Fusszeile verweist auf
  den Quellcode der laufenden Version (`GLOSSARY_SOURCE_URL`).

### Behoben

- **`COMPOSE_FILE` im Container:** Der Wert aus der `.env` gilt nicht mehr als Datei mit einem Geheimnis (Meldung beim
  Start).
- **Tabellen ohne unnötigen Scrollbalken (#370):** Die Spalte, die den freien Platz aufnimmt, zählt für die
  Mindestbreite der Tabelle nur noch mit ihrer Mindestbreite; ein Scrollbalken erscheint erst, wenn die übrigen
  Spalten wirklich nicht mehr hineinpassen.


## [0.14.0] – 2026-11-14

### Neu

- **API nach Plattform-Standard (#320, #321, #322, #323, #324, #326, #327, #337):** Fehler mit `type`, `code`,
  `request_id` und Titel in der Sprache der Anfrage, auch 401 und 429. Sprache mit `?locale=` oder `Accept-Language`
  (`?lang=` gilt weiter), Antwort mit `Content-Language` und `locale` je Objekt. Begriffsliste mit Cursor (`cursor`,
  `limit`, `meta.next_cursor`, `has_more`), Gesamtzahl nur mit `with_total=1`; `page`/`per_page` übergangsweise.
  Ungültige und unbekannte Parameter ergeben 422. Vorschläge über UUID. Scopes `glossary:proposals.create`,
  `glossary:proposals.read`, `glossary:terms.read` und Tokens `glossary_sa_…`; bestehende Servicekonten und
  `gls_…`-Tokens gelten weiter. OpenAPI ohne Warnungen nach dem Regelsatz der Plattform, geprüft in der CI.
- **Datenbank nach Plattform-Standard (#191, #311, #330, #331, #332, #333):** Einheitliche Namen in Datenbank, API und
  Export (u. a. `terms.status`, `term_aliases.locale`, `term_organization_overrides`, `proposals.author_id`);
  Plattform-IDs für Organisationen und Konten (`glossary:plattform-id`); Ereignis-IDs für Feed und Protokolle. Auf
  PostgreSQL liegen alle Tabellen im Schema `glossary`; Umzug einer SQLite-Datenbank mit `glossary:umzug-postgres`.
  Das Update auf 0.14 läuft mit kurzem Unterbruch; ein Rücksprung auf 0.13 geht nur mit der Sicherung.
- **Datenschutz nach Plattform-Standard (#312, #313, #314):** «Mein Konto» → «Meine Daten» lädt alle Daten des
  Kontos als JSON herunter, die Verwaltung exportiert sie für eine Anfrage per Brief (jeder Aufruf im
  Sicherheitsprotokoll). Bearbeitung eines Kontos einschränken (`glossary:einschraenken`). Zweck, Rechtsgrundlage und
  Löschfrist je Tabelle im Code; daraus das Verzeichnis der Bearbeitungen (`docs/DATENSCHUTZ-VERZEICHNIS.md`).
  Kopien für dev und test nur anonymisiert (`glossary:dump --anonymisiert`, `glossary:dump-einspielen`).
- **Vollständige Sicherung wiederherstellen (#353):** `php artisan glossary:wiederherstellen <datei>` spielt einen Dump
  aus `glossary:dump` ein – als Rückweg oder um die Daten auf eine neue Instanz zu bringen (z. B. von dev nach prod),
  auf SQLite oder PostgreSQL. Vorher Prüfung von Prüfsummen, Version und Schlüssel (`--trocken` prüft nur), danach
  Zählung je Tabelle; der bisherige Stand wird zuerst gesichert, ein Abbruch ändert nichts. Stammt der Dump von einer
  Instanz mit anderem `APP_KEY`, werden zweiter Faktor und Mailpasswort mit dem Schlüssel der Quelle neu verschlüsselt.
  Alle melden sich danach neu an. Nur in production; dev und test erhalten weiter nur anonymisierte Dumps.
- **Steckbrief und Bereitschaft (#189, #325):** `/.well-known/eduksx-module.json` mit Modulschlüssel, Version,
  API-Version, Datenlizenz, Verweisen auf OpenAPI und Dokumentation sowie den Ereignissen, die das Glossary von Ident
  annimmt; `/health` meldet Datenbank, Migrationen, Warteschlange und Speicher (503, wenn Datenbank oder Migrationen
  nicht stimmen). `/up` bleibt. Beides aus `eduksx/core` 0.2.
- **Ereignisse von Ident (#187):** Signierte Ereignisse unter `/api/v1/platform-events` (aktiv mit
  `EDUKSX_EVENTS_KEYS`): «Konto gelöscht» löscht das Konto wie heute, «Konto gesperrt» sperrt es. Unsignierte, falsche
  oder über 5 Minuten alte Ereignisse werden abgewiesen, Wiederholungen nur einmal verarbeitet. Abmelden über die
  Plattform (Back-Channel-Logout) folgt mit der Anmeldung über Ident (#185).

### Geändert

- **Gemeinsame Bausteine der Plattform (#334):** Fehler der API, Request-ID, Sicherheitskopfzeilen, Abruflimit,
  STRICT-Tabellen, optimistisches Sperren und ETag der Lese-API kommen aus `eduksx/core`. Fehler der API enthalten
  zusätzlich `code` und `request_id`, Antworten die Kopfzeilen `X-Request-Id` und `EduKSX-Release`; ein
  Konformitätstest der Plattform läuft mit den Tests; die bisherigen eigenen Umsetzungen sind entfernt.

## [0.13.0] – 2026-11-13

### Neu

- **Umgebungsvariablen (#306):** Übersicht aller Variablen mit Standardwerten, Werten für dev, test und prod sowie
  den Einstellungen in GitHub (`docs/UMGEBUNGSVARIABLEN.md`).

### Geändert

- **DB-Guideline (#310):** Version 1.2 nach dem DB-Standard 1.2 der Plattform: Schema je Modul, Plattform-IDs für
  Organisationen und Konten, Auskunft und Datenherausgabe, Zweck je Tabelle, anonymisierte Kopien für dev und test.
- **Versionsbezeichnung (#308):** Entwicklungsstände heissen jetzt z. B. `0.13.0-dev.5` (geplante Version und Zahl der
  Änderungen seit dem letzten Release), Betas `0.13.0-beta.1`, Releases `0.13.0`. Test und Produktion zeigen nach einem
  Release bzw. einer Beta genau diese Version.
- **Umgebungen (#304):** dev unter `glossary-dev.markussx.ch` (`glossary.markussx.ch` leitet weiter); Beta-Versionen
  gehen auf test, Releases auf prod (Image-Tags `beta` und `stable`).
- **Mail-Versand und Registrierung (#300, #302):** Der Betrieb versendet über den Mail-Service von Infomaniak mit
  Absender aus `eduksx.ch`; neue Server lassen sich direkt in der Administration einrichten. Neue Konten (E-Mail oder
  Microsoft) gibt es nur, wenn «Registrierung offen» in den Einstellungen an ist (Vorgabe aus).

## [0.12.0] – 2026-11-13

### Neu

- **DB-Entwickler-Guideline (#270, #272):** Regeln für Datenbank, Migrationen und Modelle (`docs/KONZEPT-DB-GUIDELINE.md`), verlinkt aus AGENTS.md und dem Datenbank-Konzept; seit Version 1.1 Anwendung des gemeinsamen DB-Standards der Plattform mit Geltungsbereichen, Datenklassen und Löschregister; offene Punkte entschieden, Löschkonzept 1.1 mit Kontolöschung nach Frist und Papierkorb (#274).
- **Vollständiger Dump (#268):** Administration › System und `php artisan glossary:dump`: ZIP mit Kopie der Datenbank,
  allen Tabellen als JSON und Manifest; mit Passwort AES-256-verschlüsselt, ohne Passwort nur bis zur Einstellung
  `GLOSSARY_DUMP_REQUIRE_PASSWORD`.
- **Übersetzungen (#282, #291):** Begriffe, Kategorien und Herkünfte lassen sich auf Französisch, Italienisch und Englisch
  erfassen. Übersetzungen von Begriffen gehören zur Revision und werden mit dem Begriff veröffentlicht. Die API liefert
  sie in `translations`; mit `?lang=fr|it|en` ersetzen sie die deutschen Felder, fehlende bleiben deutsch und
  `language` zeigt je Feld die gelieferte Sprache. Die Website bleibt deutsch. Im Excel-Export und -Import stehen sie in
  Spalten wie «Bezeichnung (FR)»; fehlt eine Spalte in der Datei, bleibt der Wert.
- **Beziehungen zwischen Begriffen (#283):** In der Redaktion lassen sich Nachfolger, «siehe auch», Ober- und
  Unterbegriffe erfassen; sie werden mit dem Begriff veröffentlicht. Die Seite eines Begriffs zeigt sie unter
  «Verwandte Begriffe», auch in Gegenrichtung (z. B. Vorgänger). Die API liefert sie in `relations`.
- **Organisation mit Microsoft-Tenant (#284):** Organisations-Admins können den Microsoft-Tenant ihrer Organisation
  hinterlegen, sofern sie selbst damit verknüpft sind. Wer sich aus diesem Tenant mit Microsoft anmeldet und noch
  keiner Organisation angehört, erhält eine Einladung; Rechte entstehen dadurch keine.
- **Suchen ohne Treffer (#285):** Findet eine Suche auf der Website oder in der API nichts, zählt die Anwendung den
  Suchtext ohne Personenbezug. Die Redaktion sieht die Liste unter «Ohne Treffer»; Einträge werden 90 Tage nach der
  letzten gleichen Suche gelöscht.
- **Papierkorb (#286):** Gelöschte Kategorien, Herkünfte und Organisationen kommen zuerst in den Papierkorb und werden
  nach 30 Tagen endgültig gelöscht. Developer können sie unter «Papierkorb» wiederherstellen.
- **Änderungsprotokoll (#276, #286):** Änderungen an Listen, Organisationen, Konten, Rollen und Servicekonten werden mit
  Zeitpunkt und handelnder Person festgehalten; personenbezogene und geheime Werte nur als «geändert». Jede Spalte hat
  eine Datenklasse, die Übersicht steht in `docs/DATENKLASSEN.md`.
- **Gleichzeitiges Bearbeiten (#286):** Haben zwei Personen denselben Begriff oder Listeneintrag offen, überschreibt das
  spätere Speichern nichts mehr; es erscheint ein Hinweis, die Seite neu zu laden.

### Geändert

- **Datenbank bereinigt (#266, #275):** Neuer Anfangsstand mit strikten Tabellen, Prüfregeln für alle Status und Arten,
  Fremdschlüsseln und Indizes; Namen nach dem DB-Standard. Bestehende Daten werden beim Update überführt und gezählt.
  Suchbegriffe nur noch als Aliase. Altwerte und der Import des alten Excel-Formats des Intranets entfallen; die Werte
  sind verschlüsselt archiviert.
- **Rollen-Schlüssel englisch (#288):** Die Rollen Gast und Benutzer heissen intern `guest` und `user`. Die Anzeige bleibt
  gleich, und bestehende Zuordnungen bleiben erhalten.
- **API: Werte englisch (#266):** Status eines Begriffs `current`, `historical`, `under_review`; Status eines Vorschlags
  `organization_review`, `submitted`, `query`, `accepted`, `rejected`, `withdrawn`. Feldnamen bleiben; der Filter
  `status` nimmt auch die bisherigen Werte an.
- **Microsoft-Anmeldung (#277):** Ein verknüpftes Konto wird über Aussteller und Kennung erkannt, unabhängig vom
  Anbieter; bestehende Verknüpfungen bleiben erhalten.
- **PostgreSQL (#287):** Migrationen und alle Tests laufen in der CI zusätzlich gegen PostgreSQL; Abfragen nach ID oder
  Slug und die neueste Revision funktionieren auf beiden Datenbanken.

## [0.11.0] – 2026-11-12

### Neu

- **WebApp und Icon (#239, #240, #251):** Glossary-Symbol aus dem CI für Browser-Tab, Home-Bildschirm und vor dem
  Titel; das Glossar lässt sich als App installieren, auf dem Handy mit Hinweis «App installieren» (iPhone mit
  Anleitung).
- **Hinweis nach einem Update (#255):** «Aktualisiert auf Version …» mit Link zu den Neuerungen, bis er weggeklickt
  wird.
- **Scroll-Leiste A–Z (#254):** Auf dem Handy rechts, zeigt beim Scrollen den aktuellen Buchstaben und springt beim
  Antippen.
- **Labels mit Erklärung (#258):** Antippen eines Labels zeigt Bezeichnung, Beschreibung und Link.
- **Flyout-Menü auf dem Handy (#259, #263):** links mit Person, Ab-/Anmelden, Wechsel Website/Administration,
  Menüpunkten mit Icons, «App installieren» und Farbschema.

### Geändert

- **Handy-Ansicht (#225, #226, #227, #233, #235, #236, #237, #241):** Kacheln passen auf den Bildschirm; Kopfzeile auf
  einer Zeile mit Titel, Person und Ab-/Anmelde-Icon (Farbschema und Wechsel im Flyout-Menü, ohne Ansichtsbreite);
  Fusszeile eingeklappt mit Version und Ausklapp-Button; Suchfeld ohne Autofokus; Index A–Z und Filter einklappbar;
  PDF-Dialog passt auf den Bildschirm.
- **Kacheln (#229):** Kopf zweizeilig – Abkürzung mit Herkunft und Status, Bezeichnung mit Kategorien (auf dem Handy
  untereinander, #232).
- **Startseite (#238):** Anzahl und Ansicht bleiben beim Scrollen unter der Kopfzeile.
- **Export (#234, #247):** Icons in den Farben der Formate.
- **Kacheln öffnen die Details (#249, #250):** Symbol unten links und Tippen auf die Kachel; Detailansicht mit
  «Schliessen».
- **Handy-Startseite (#244, #245, #246, #248, #253):** Suchfeld mit Leiste (Filter, Anzahl, Export) fixiert, immer
  Kacheln, Text in Kacheln nicht markierbar; auch quer, dort zwei Kacheln nebeneinander.

## [0.10.0] – 2026-11-12

### Neu

- **Selbst hosten (#179, #197, #198, #199):** Installationsskript `docker/install.sh` für Ubuntu 24.04/26.04 und Debian
  12/13 mit Bausteinen für Caddy (Standard), vorhandenen Traefik, Schulnetz (Proxy, eigene Zertifizierungsstelle),
  Update-Dienst und Sicherung ausser Haus (restic, verschlüsselt, 30 Tage, monatlicher Wiederherstellungstest);
  Anleitung `docs/SELBST-HOSTEN.md`.
- **Updates (#176, #177, #178):** Hinweis auf neue Versionen in der Administration (höchstens täglich, abschaltbar);
  «Jetzt aktualisieren» auf der Systemseite mit Update-Dienst (`docker/compose.updater.yaml`): Image holen, Datenbank
  sichern, Neustart, Prüfung, bei Fehler zurück; Protokoll auf der Systemseite. Automatische Updates nach Richtlinie
  (Vorgabe «nur Korrekturen», abschaltbar, mit Zeitfenster); optionaler Update-Schlüssel.
- **Mail-Versand in der Administration (#219):** Systemseite «Versand einrichten» mit Vorlagen (Microsoft 365, Google,
  Infomaniak, Hostinger); Speichern sendet sofort eine Testmail, erst danach gilt der Versand als eingerichtet. Passwort
  verschlüsselt gespeichert und nie angezeigt; Einstellungen in der Umgebung des Servers haben Vorrang.

## [0.9.1] – 2026-11-12

### Neu

- **Prüfung der Konfiguration (#196):** `php artisan glossary:pruefen` und Systemseite zeigen fehlende, unsichere oder
  widersprüchliche Einstellungen (Schlüssel, Adresse, sichere Cookies, Datenbank, Sicherung, Mail, Dienste), ohne Werte
  von Geheimnissen. Geheimnisse auch als Datei (`NAME_FILE`); Vorlage für den Server in `.env.example`.
- **Docker-Image in der Registry (#175, #195):** Jeder geprüfte Stand und jedes Release als fertiges, signiertes Image
  (`ghcr.io/markuskeller8200/eduksx-glossary`) mit Herkunftsnachweis; `docker/compose.yaml` startet es ohne Bauen,
  Zusätze für Traefik und Caddy. Der Entwicklungsserver holt jeden Stand als Image statt zu bauen, prüft ihn und
  springt bei Fehlern zurück; der Deploy-Schlüssel kann nur noch ausrollen.

### Geändert

- **Ansichten der Begriffe (#205, #213):** drei Darstellungen in der Administration und auf der Startseite: Tabelle,
  Balken (eine Zeile je Begriff) und Kacheln mit allen Werten (Herkunft und Kategorien, Kurzbeschreibung, Beschreibung
  und Notiz gekürzt, Aliase, Schreibweisen, Suchbegriffe, Gültigkeit, Daten, Permalink und Quelle), bis drei
  nebeneinander. Auf der Startseite umschaltbar mit Symbolen, im Browser gemerkt, ohne Funktionen der Administration
  und nur mit öffentlichen Werten.
- **Datenschutzerklärung und Löschkonzept (#207):** Betrieb bei Infomaniak in der Schweiz (Server, verschlüsselte
  Sicherungen, Mail-Versand); Cloudflare nur für DNS, ohne Cloudflare-Cookies; Fristen festgelegt: Serverlogs 14 Tage,
  Sicherungen 30 Tage.

## [0.9.0] – 2026-11-09

### Neu

- **Datenmodell (#170):** «Für Entwickler» zeigt alle Tabellen mit Spalten, Schlüsseln und Verweisen, ein
  ER-Diagramm (Mermaid, nachgeladen) und ein SQL-Script der Struktur zum Herunterladen (ohne Daten).
- **News-Einwilligung (#169):** freiwillig, keine Werbung: Kästchen bei der Registrierung (nicht vorausgewählt),
  einmalige Frage nach der Anmeldung, änderbar unter «Mein Konto»; Datenschutzerklärung ergänzt.
- **Übernehmen in die Organisation (#165):** Organisations-Admins übertragen «Meine Darstellung» eines
  Begriffs mit «Übernehmen» in die Darstellung der Organisation (mit Warnung; «Meine Darstellung danach löschen»
  standardmässig an). Hinweis: persönliche Texte sind für die Organisation nicht sichtbar.
- **Permalink (#154):** Jeder Begriff hat eine kurze, unveränderliche Adresse `/g/{Code}` («g» für
  Glossary), z. B. `/g/7KQ2MX`; leitet auch nach dem Zusammenführen weiter. Auf der Seite des Begriffs mit «Link
  kopieren».
- **API (#159):** Felder `code` und `permalink`, Abruf über den Code, kompakter Index `/api/v1/index` mit ETag für
  Renderer und Browser-Erweiterung; CORS erlaubt `Authorization`.
- **Einbindung für Entwickler (#155):** Eine Script-Zeile (`/embed/v1/glossary.js`, versioniert mit
  SRI-Prüfsumme) markiert Abkürzungen und Begriffe auf der eigenen Webseite fein und erklärt sie per Maus und
  Tastatur; `<glossary-term code="…">` für ausdrücklich markierte Begriffe. Suche nur im Browser, keine Cookies.
  Anleitung unter «Für Entwickler» (`/entwickler`), Testseite `/embed/demo.html`. Gemeinsamer Kern
  `packages/highlighter` mit Tests.
- **Browser-Erweiterung (#153):** Manifest V3 für Chrome, Edge und Firefox: auf der aktuellen Seite
  hervorheben (nur `activeTab`) oder für eine Website immer; Einstellungen für Bezeichnungen und erste Fundstelle.
  Kein Seiteninhalt verlässt den Browser. Bauen mit `node scripts/build-extension.mjs`, Anleitung in
  `extension/README.md`; Veröffentlichung in den Stores folgt.
- **Swagger-Seite (#157):** `/api/swagger` mit «Try it out» und «Authorize» für Token, selbst ausgeliefert.
- **Postman-Sammlung (#158):** `/api/postman.json` zum Import mit Variablen `baseUrl` und `token`; aus der
  OpenAPI-Beschreibung erzeugt (`scripts/postman.py`), die CI prüft den Stand.

### Geändert

- **Anzeigetexte (#172):** ohne interne Entscheidnummern in Hilfe, Einstellungen, Versionsverlauf und API-Beschreibung.
- **Anmeldeseite (#168):** Funktionen mit Konto, Hinweis zum zweiten Faktor ab Organisations-Admin und «Noch kein
  Konto? Hier ein Konto erstellen».
- **Detailseite eines Begriffs (#163):** optimale Breite; alle öffentlichen Felder einzeln (offizielle Aliase,
  alternative Schreibweisen, Suchbegriffe, Status, Gültig ab/bis, Revision, Permalink, Code), Herkunft, Kategorien
  und Status als farbige Labels.
- **Herkunft vor Kategorie (#162):** auf der Startseite (Filter und Liste), in der Begriffstabelle (neue Spalte
  Herkunft) und auf der Detailseite.
- **Hilfe (#164, #166):** Reiter je Rolle (Gast / Benutzer, Organisations-Admin, Moderator; Admin und Developer nur
  mit dieser Rolle) mit den passenden Feldern und Abläufen; Gültig ab/bis, Revision, Veröffentlicht und Stand je eine
  Zeile; neue Gruppen «Meine Darstellung» und «Organisation».

## [0.8.0] – 2026-11-08

### Neu

- **Organisation (#148):** Benutzer gründen unter «Meine Organisation» eine Organisation und werden
  Organisations-Admin (globale Rolle, zweiter Faktor). Einladen per E-Mail (mehrere, mit `;` oder `,` getrennt, 14 Tage
  gültig); die eingeladene Person nimmt die Einladung unter «Meine Organisation» an. Vorschläge von Mitgliedern
  bestätigt zuerst ein Organisations-Admin, dann prüft die Redaktion. Organisations-Admins legen die
  Darstellung eines Begriffs für alle Mitglieder fest (persönlich vor Organisation vor gemeinsam), sperren oder
  entfernen Mitglieder und ernennen weitere Admins; es bleibt immer mindestens einer. Servicekonto mit Scope
  `read-org` liefert die Begriffe in der Darstellung der Organisation (`/api/v1/org/terms`). Neues Grundrecht
  «Organisation gründen».
- **Meine Darstellung nur mit Organisation (#148):** persönliche Alternativtexte nur noch für Mitglieder einer
  Organisation und erst nach Freigabe durch einen Organisations-Admin (eigene Texte der Organisations-Admins sofort).
  Bisherige Anpassungen bleiben gespeichert und gelten nach Freigabe.
- **Passwort-Link (#147):** In der Benutzerverwaltung kann ein Admin einer Person einen Link zum Zurücksetzen des
  Passworts senden (ohne das Passwort zu sehen, protokolliert); auch für Konten, die sich bisher nur mit Microsoft
  anmelden.

### Geändert

- **Kopfzeile (#146):** auf Website und Administration gleich – Titel, Ansicht, Farbschema, angemeldete Person mit
  Rolle bzw. «Gast», Anmelden/Abmelden.
- **Ansicht (#142, #144):** Mobil, Darstellungsoptimiert, Breit und Voll als Symbole; «Voll» und «System» mit eigenen
  Symbolen. Formulare und Detailseiten bleiben bei «Breit» und «Voll» optimiert breit und zentriert.
- **Filter (#145):** Kategorie und Herkunft als farbige Labels in der Listenfarbe, Mehrfachauswahl, Zurücksetzen –
  auf der Startseite und in der Begriffstabelle.
- **Bedienung (#139):** Bestätigungen als Dialog statt Browser-Fenster, Meldungen auf der Website einheitlich oben,
  erste Spalte der Vergleichstabellen fixiert; Prüfprotokoll `docs/BARRIEREFREIHEIT.md`.
- **Leistung (#137):** Öffentliche Sicht (Startseite, API, Exporte) je Datenstand zwischengespeichert – nach
  Veröffentlichung und Änderungen an den Listen sofort aktuell; PDF-Dialog wird erst beim Öffnen geladen; weniger
  Abfragen bei Einstellungen und im Protokoll der Servicekonten.
- **Aufgeräumt (#138):** Konto der Anfrage im Basis-Controller statt 13 Kopien, ein Baustein für Datei-Downloads,
  gemeinsamer Titel aus Abbildern; «Mein Konto» nutzt das Export-Menü.
- **Dokumentation (#141):** Changelog je Thema zusammengefasst (Regel in AGENTS.md), README mit Funktionsübersicht,
  Datenmodell um Servicekonten und Einstellungen ergänzt, Hilfe mit Rollen und Rechten, Export, zweitem Faktor und API.
- **Begriffstabelle (#143):** Darstellung (Tabelle/Kacheln), Gruppierung und Sortierung in einem Menü «Ansicht» mit
  «Ansicht zurücksetzen».

## [0.7.0] – 2026-11-08

### Neu

- **Hilfe (#135):** Seite «Hilfe» mit allen Feldern eines Begriffs – Bedeutung, Format und Beispiel, Pflicht,
  Sichtbarkeit (öffentlich, Suche, intern), Excel-Spalte und API-Name; Link in der Fusszeile.
- **Export-Menü (#131):** Auf der Startseite und bei den Begriffen der Administration ein Knopf «Export» wie im
  Intranet: Excel und CSV (sichtbare Spalten), Excel vollständig, PDF und Markdown – jeweils für die sichtbaren
  Zeilen in angezeigter Reihenfolge. Website: veröffentlichte Daten ab Rolle Benutzer; ohne Recht ist der Knopf
  ausgegraut mit Hinweis zur Anmeldung. Administration: Arbeitsstand.
- **Tabellen (#103, #108):** Alle Listen der Administration (Begriffe, Benutzer, Listen, Prüfung, Altwerte,
  Import-Vorschau, Vorschläge, Servicekonten) mit verstellbaren Spaltenbreiten (Splitter, auch mit Pfeiltasten) und
  Sortierung per Klick auf den Spaltenkopf; Breiten und Sortierung bleiben im Browser. Beim horizontalen Scrollen
  bleiben Schlüsselspalte links und Aktionen rechts sichtbar; Aktionen als Symbole mit Tooltip.
- **Listen per Excel (#101):** Kategorien und Herkunft je Liste exportieren und mit Vorschau importieren (neu,
  geändert, Fehler; nie löschen). Spalten wie das Formular, Format wie der Listen-Export des Intranets
  (sek-intranet#157); Zuordnung über Schlüssel, sonst Kürzel oder Label.
- **Allgemeine Einstellungen (#106):** neue Seite für Löschfristen, Wiedervorlage der Quellenprüfung,
  Vier-Augen-Prinzip bei der Freigabe (Vorgabe aus) sowie Hinweise und Links; neues Recht «Allgemeine
  Einstellungen» (systemkritisch), jede Änderung im Protokoll.
- **Vorschläge und Moderation (#113):** Ab Benutzer neuen Begriff oder Korrektur einreichen («Begriff
  vorschlagen», «Korrektur vorschlagen»); Stand, Rückfragen und Zurückziehen unter «Meine Vorschläge». Die Moderation
  vergleicht feldweise Basis, Arbeitsstand und Vorschlag (Konflikte markiert), nimmt gewählte Felder als Entwurf an,
  lehnt mit Begründung ab oder fragt nach. Servicekonten reichen per `POST /api/v1/proposals` ein. Nie öffentlich;
  Personenbezug 24 Monate nach Abschluss bzw. bei Kontolöschung entfernt. GitHub nur noch für Software-Meldungen.
- **Revisionen wiederherstellen (#95):** Im Verlauf eine frühere Revision als neue Revision wiederherstellen,
  wahlweise gleich veröffentlichen (fehlerhafte Freigabe rückgängig machen); «Entwurf verwerfen» stellt den
  veröffentlichten Stand wieder her. Als Entwurf gilt nur noch eine inhaltliche Abweichung vom öffentlichen Stand.
- **Rollen Gast, Benutzer, Organisations-Admin (#110):** neue Rechte «Exportieren», «Persönliche Darstellung» und
  «Servicekonten und Token». Vorschläge einreichen kommt aus der Rolle statt fest für jedes Konto; neue Konten und
  bisherige Konten ohne Rolle sind Benutzer.
- **Persönliche Darstellung (#114):** nur noch mit dem Recht «Persönliche Darstellung» (ab Benutzer); Gäste sehen die
  gemeinsame Form, gespeicherte Anpassungen bleiben erhalten.
- **Export für Benutzer (#111):** Excel und CSV der veröffentlichten Begriffe unter «Mein Konto» und auf der
  Startseite (Recht «Exportieren», ohne Entwürfe und Notizen). Die Redaktion exportiert den Arbeitsstand weiterhin in
  der Administration; der Import ist ein eigenes Recht.
- **PDF-Export (#112):** wie im Intranet über die Druckansicht des Browsers – A4 hoch/quer, Umfang kompakt bis
  vollständig, gruppiert, farbige Labels, Link-Spalte, Auswahl alle/gefiltert/ausgewählt, mit Lizenzhinweis
  CC BY 4.0. Auf der Website (veröffentlicht, ab Benutzer) und in der Redaktion (Arbeitsstand mit Notiz).
- **QR-Code für den zweiten Faktor (#70):** beim Einrichten scannen statt den Schlüssel abtippen (Paket `qrcode`, MIT).
- **Servicekonten mit Token (#47):** ab Organisations-Admin unter «Servicekonten»: Name, Zweck, verantwortliche Person,
  Scopes; Token einmal angezeigt, nur als Hash gespeichert, höchstens ein Jahr gültig, widerrufbar, Konto sperrbar;
  eigenes Protokoll. Kein Login. Prüfung über `GET /api/v1/service/whoami`; Vorschläge per Token siehe #113.
- **Hierarchie der Rollen (#115):** «Rollen und Rechte» zeigt die Stufen Gast bis Developer mit den Rechten, die jede
  Stufe dazubekommt, farbig nach Schutzklasse.

### Geändert

- **Seitenbreite (#99, #127):** Website und Administration einheitlich 1152 px, lange Texte auf Lesebreite;
  Versionen, Datenschutz und Rechtliches wie die übrigen Seiten.
- **Tabellen (#104, #128):** Spaltenbreiten nach Inhalt, neu berechnet nach Grössenänderungen und bei geändertem
  Inhalt (Suche, Filter, Gruppen); Doppelklick auf den Splitter (oder Enter) passt eine von Hand gezogene Spalte wieder
  an. Begriffstabelle gruppiert zusätzlich nach Erstelldatum und letzter Änderung.
- **Fusszeile (#102, #125):** auch in der Administration immer sichtbar, kürzere Links «Fehler melden» und «GitHub
  Pages».
- **Farbwahl (#107):** Farben in «Listen» als farbige Labels wählbar, neu mit den CI-Farben Violett, Orange und Blau.
- **Kategorien (#105):** werden überall untereinander angezeigt.

### Behoben

- **Korrektur vorschlagen (#133):** Die Seite bricht bei älteren Begriffen nicht mehr ab.
- **Tabellenbreite (#123):** Tabellen der Administration füllen bei «Ganze Breite» den ganzen Platz; die breiteste
  Textspalte nimmt den freien Platz auf.
- **Auswahllisten im Dunkelmodus (#107):** Einträge sind lesbar (heller Text auf dunklem Grund).

## [0.6.0] – 2026-11-07

### Neu

- **CSV-Export (#71):** Begriffe zusätzlich als CSV (UTF-8, Semikolon); Formeln werden als Text geschützt.
- **Öffentlicher Verlauf (#68):** Die Detailseite zeigt die veröffentlichten Revisionen mit Datum, ohne Personen.
- **Quellenprüfung (#69):** Prüfdatum und Belegstatus je Herkunft; Seite «Prüfung» mit jährlicher Wiedervorlage.
- **Import-Protokoll (#64):** Jeder übernommene Import mit Datei, Person, Zeitpunkt und Ergebnis.
- **Softwarelizenz (#65):** Der eigene Code steht unter der MIT-Lizenz (Datei `LICENSE`, Hinweis auf
  `/legals`).
- **Farbige Labels (#77, #91, #92):** Kategorien und Herkunft in der Farbe, die unter «Listen» gewählt wird (Palette
  aus dem Intranet, hell und dunkel mit Kontrast AA). Status der Begriffe als Label (aktuell grün, zu prüfen orange,
  historisch grau), Veröffentlichung als «V1», «V2» … und «Entwurf V…», inaktiv und zusammengeführt eigens markiert.
- **Redaktionstabelle (#67):** Begriffe nach Kategorie, Status oder Veröffentlichung gruppieren; Abkürzung,
  Bezeichnung und Kurzbeschreibung direkt in der Zelle ändern (neue Revision, offizielle Felder nur mit Recht).
- **Ansicht wählen (#76):** Neben Hell/Dunkel die Ansicht Mobil, Desktop schmal oder ganze Breite – für Website und
  Administration, gespeichert im Browser.
- **Cookie-Hinweis (#78):** beim ersten Besuch, mit Liste der Cookies in der Datenschutzerklärung.
- **API (#62):** `updated_at` je Begriff (Zeitpunkt der veröffentlichten Revision).
- **Lizenzbericht (#73):** Die CI listet alle Pakete mit Lizenz und warnt bei bedenklichen Lizenzen; jedes Release
  erhält den Bericht als Anhang.
- **Kontrastprüfung (#63):** Ein Test prüft die Farbwerte hell und dunkel; die PR-Vorlage enthält die
  Gestaltungspunkte des CI-Manuals.

### Geändert

- **Microsoft-Anmeldung (#61):** einmaliger nonce je Anmeldung, im id_token geprüft.
- **Log-Rotation (#60):** Docker rotiert die Logs je Dienst; Frist 14 Tage über den Host (DEPLOY.md).
- **Administration (#89, #90):** Kopf in zwei Zeilen – Titel, Person und Abmelden oben, alle Menüpunkte darunter;
  Beschreibungen unter den Seitentiteln in voller Breite.

### Behoben

- **Verknüpfung lösen (#59):** Das Passwort wird in einem Passwortfeld abgefragt statt im Klartext-Dialog.

## [0.5.0] – 2026-11-07

### Geändert

- **Gemeinsame und persönliche Daten (#80–#83):** Begriffe enthalten nur noch gemeinsame Fachdaten.
  «Abkürzung eigene», «Bezeichnung eigene», «Alias eigene» und «Intern genutzt in» entfallen; vorhandene Werte
  werden bei der Migration vollständig als **Altwerte** gesichert und auf der neuen Seite «Altwerte» von der
  Redaktion zugeordnet (offiziell, alternative Schreibweise, Suchbegriff) oder verworfen – nichts geschieht
  automatisch. Bestand: `php artisan glossary:bestand-eigene`. Neu **alternative Schreibweisen** (mehrere,
  öffentlich).
- **API v1 (Vorschau):** `own_abbreviation` und `own_name` entfallen; `abbreviation`/`name` sind die gemeinsamen
  Werte. Neu `official_aliases`, `alternative_aliases`, `display_label`, `is_full_term`, in Liste, Einzelbegriff und
  Vollstand zusätzlich `is_ambiguous` und `meaning_count`.
- **API v1 ergänzt (#87):** Suchbegriffe (`search_terms`) im Begriff; Kategorien und Herkunft mit Kürzel,
  Beschreibung und Farbe.
- **Excel-Format Version 2:** Spalte «Alternative Schreibweisen» statt der eigenen Spalten. Dateien im alten
  Intranet-Format werden erkannt; die alten Spalten werden gemeldet und als Altwerte gesichert.

### Neu

- **Meine Darstellung:** Angemeldete Konten legen auf der Begriffsseite eine eigene Abkürzung, Bezeichnung,
  Beschreibung und Schreibweisen fest – nur für sich sichtbar, nie öffentlich, mit dem Konto gelöscht.
- **Änderungsjournal:** Der Verlauf zeigt je Revision die Felder mit altem und neuem Wert, Rolle und Quelle
  (Excel, Altwerte, Zusammenführung). Beim Löschen eines Kontos bleibt der Verlauf, der Name wird ersetzt.

## [0.4.0] – 2026-11-07

### Neu

- **Rollen und Rechte (#36):** Rollen Moderator, Admin und Developer mit einstellbaren Rechten (Vorschläge
  einreichen, prüfen, Begriffe bearbeiten, veröffentlichen, offizielle Felder, Benutzer verwalten, Import, Listen,
  System). Jede Aktion der Administration prüft ihr Recht; Navigation und Knöpfe zeigen nur, was erlaubt ist.
  Moderatoren bearbeiten Begriffe, veröffentlichen aber nicht. Schutzregeln: niemand erhöht eigene Rechte,
  Developer nur per `php artisan glossary:developer E-MAIL`, das letzte Developer-Konto und die letzte
  Verwaltungsberechtigung bleiben erhalten. Jede Änderung steht im Protokoll.
- **Anmeldung gehärtet (#37):** Privilegierte Rechte gelten nur mit bestätigtem zweitem Faktor, auch wenn die Rolle
  sie hat. Gesperrte Konten verlieren den Zugang sofort, auch in offenen Sitzungen; Entsperren im Notfall mit
  `php artisan glossary:admin E-MAIL --entsperren`. Rollenänderungen wirken ohne neue Anmeldung. Einrichten,
  Zurücksetzen und Wiederherstellungscodes des zweiten Faktors stehen im Protokoll. Konten ohne Verwaltungsrechte
  landen nach der Anmeldung auf der Startseite. Sitzungs-Cookie im Betrieb nur über HTTPS.
- **Veröffentlichungsgrenze (#43):** Öffentliche Ausgaben (Website, API, Vollstand, Change-Feed, GitHub Pages)
  bauen nur aus einer Positivliste von Feldern. Ein automatischer Test prüft, dass Notizen, «Intern genutzt in»,
  Entwürfe, unveröffentlichte Begriffe und Kontodaten nirgends erscheinen.
- **Benutzer und Rollen verwalten (#38):** Neue Seiten «Benutzer» (Liste mit Suche und Filter, Konto anlegen,
  Detail mit Rollen, Sperren, zweiten Faktor zurücksetzen und Protokoll) und «Rollen und Rechte» (Rechte je Rolle mit
  Schutzklassen, eigene Rollen wie «Redaktion Schule» anlegen). Was ausserhalb der eigenen Befugnis liegt, ist
  ausgegraut und wird serverseitig abgewiesen.
- **Mein Konto (#39):** Seite `/konto` für alle angemeldeten Konten: Vor- und Nachname, freiwillig Community-Name
  (öffentlich nur bei Vorschlägen), Funktion, Art der Einrichtung und Gemeinde/Schule; Passwort ändern (andere
  Sitzungen werden abgemeldet), zweiter Faktor (für Community freiwillig) und Konto löschen. Gespeichert wird von
  der letzten Anmeldung nur das Datum.
- **E-Mail-Versand (#40):** an keinen Anbieter gebunden (Microsoft 365, Google, SMTP von Infomaniak/Hostinger oder
  Versanddienste), eingestellt nur in der Umgebung des Servers (Anleitung in DEPLOY.md). Neue Seite «System» für
  Developer mit Stand des Versands und Testmail. Mails laufen im Betrieb über eine Warteschlange mit Wiederholung;
  dafür kommen die Dienste `worker` und `scheduler` dazu.
- **Konto anlegen und Passwort vergessen (#41):** Selbstregistrierung mit Bestätigungslink per E-Mail (60 Minuten,
  Double-Opt-in), Spam-Schutz mit Cloudflare Turnstile (wenn eingerichtet) und Kenntnisnahme der
  Datenschutzerklärung (Version und Zeitpunkt gespeichert). Neue Konten haben nur Community-Rechte; unbestätigte
  werden nach 7 Tagen gelöscht (`glossary:loeschfristen`, täglich). «Passwort vergessen» schickt einen einmaligen
  Link; die Antworten verraten nicht, ob eine Adresse ein Konto hat. Beides nur mit eingerichtetem Mailversand.
- **Datenschutz (#42):** Seite `/datenschutz` mit Version und Hinweis «Entwurf» (Link im Fuss). Angemeldete Konten
  nehmen jede neue Version einmal zur Kenntnis (gespeichert mit Zeitpunkt, getrennt von Einwilligungen).
  Löschkonzept in `docs/LOESCHKONZEPT.md`; `glossary:loeschfristen` löscht täglich unbestätigte Registrierungen,
  inaktive Community-Konten nach 24 Monaten (Hinweis per Mail 30 Tage vorher) und Protokolleinträge nach der Frist.
- **Keine fremden Server auf öffentlichen Seiten (#44):** Die API-Doku (Scalar) wird selbst ausgeliefert statt von
  jsDelivr geladen; die Schrift Inter wird beim Build eingebunden. Datenschutzerklärung und Rechtliches nachgeführt.
- **Anmelden mit Microsoft (#45):** Knopf «Mit Microsoft anmelden» für Geschäfts-, Schul- und private
  Microsoft-Konten (OpenID Connect mit PKCE, geprüftes id_token). Neue Konten haben nur Community-Rechte. Eine
  gleiche E-Mail verknüpft nie automatisch: Bestehende Konten verknüpfen Microsoft unter «Mein Konto» nach
  Passwortbestätigung. Mit eingerichtetem zweitem Faktor folgt die Code-Abfrage. Aktiv, sobald `MICROSOFT_CLIENT_ID`
  und `MICROSOFT_CLIENT_SECRET` gesetzt sind.

### Geändert

- Bestehende Admin-Konten haben jetzt die Rolle Admin (nicht Developer); `glossary:admin` vergibt Admin.
- Der zweite Faktor wird unter «Mein Konto» eingerichtet (`/konto/zwei-faktor` statt `/admin/zwei-faktor`).
  Bisherige Namen wurden in Vor- und Nachname aufgeteilt (letztes Wort = Nachname).

## [0.3.0] – 2026-11-07

### Neu

- **Nutzung und Stabilität der API (#30):** Die API ist bis zum öffentlichen Betrieb eine Vorschau
  (`stability: preview` auf `/api/v1`, Hinweis auf `/api/docs`). Danach bleibt v1 rückwärtskompatibel. Die Daten
  stehen vorerst unter CC BY 4.0 (Feld `license` in `/api/v1` und im Vollstand, Hinweis im Fuss der Website und der
  Lesefassung).
- **Sync für Abnehmer (#29):** Vollstand und Datenstand der API enthalten den `cursor` für den Change-Feed. Neuer
  Befehl `php artisan glossary:sync-check URL` synchronisiert wie ein Abnehmer (z. B. das Intranet) und vergleicht
  mit dem Vollstand. Ein automatischer Test spielt Veröffentlichen, Ändern, Zurückziehen, Wiederaufnahme und
  Zusammenführen durch. Anleitung für das Intranet in `docs/SYNC-INTRANET.md`.

## [0.2.0] – 2026-11-07

### Neu

- **Doppelte zusammenführen (#16):** neue Seite «Doppelte» in der Administration (auch über «Doppelte prüfen» bei
  den Begriffen) mit Gruppen gleicher Abkürzung oder Bezeichnung. Je Gruppe «Zusammenführen» (verbleibenden Begriff
  und Texte wählen, Kategorien, Herkunft und Aliase werden vereinigt) oder «Mehrdeutig belassen». Alte Adressen
  und IDs leiten auf den verbleibenden Begriff weiter, im Change-Feed der API als «merged».
- **GitHub Pages (#27):** reduzierte Lesefassung mit Suche, Index A–Z und Kategorienfilter; jeder Begriff verweist
  auf seine Detailseite auf glossary.eduksx.ch. Daten aus dem veröffentlichten Stand mit
  `php artisan glossary:export-pages` (schreibt `site/begriffe.json`, ohne interne Felder).
- **Zweiter Faktor (#11):** Anmeldung in der Administration mit Passwort und sechsstelligem Code aus einer
  Authenticator-App (TOTP). Pflicht: ohne eingerichteten zweiten Faktor führt jede Seite der Administration zur
  Einrichtung (Schlüssel zum Abtippen oder als Link fürs Handy). Acht Wiederherstellungscodes, jeder einmal gültig;
  Zurücksetzen auf dem Server mit `php artisan glossary:admin E-MAIL --reset-2fa`.
- **Redaktion (#14):** Begriffe in der Administration anlegen und bearbeiten (Formular mit allen Feldern, offizielle
  Felder nur mit Recht), Detailseite mit Arbeitsstand, Stand der Veröffentlichung und Verlauf (wer, wann, welche
  Felder geändert), «Veröffentlichen» und «Zurückziehen» je Begriff. Neue Seite «Listen» zum Pflegen von
  Kategorien und Herkunft (Schlüssel bleiben fest, Löschen nur ohne Verwendung).
- **Öffentliche API v1 (#25):** `/api/v1/terms` (Suche, Kategorie, Status, Seiten), `/api/v1/terms/{id-oder-slug}`,
  `/api/v1/categories`, `/api/v1/sources`, `/api/v1/releases/latest`, `/api/v1/changes?since=` (Change-Feed mit
  Cursor inkl. Rückzügen, für den Sync des Intranets) und `/api/v1/exports?format=json`. Nur veröffentlichte
  Daten, ETag/304, Fehler als problem+json, CORS für Lesezugriffe.
- **API-Doku (#26):** interaktive Seite `/api/docs` zum Ausprobieren, Beschreibung als OpenAPI 3.1 unter
  `/api/openapi.json`; Link «API» im Fuss der Website; ohne die Entwickler-Leiste von Scalar.
- **Begriffe auf der Website (#24):** Die Startseite zeigt alle veröffentlichten Begriffe mit Suche (auch in
  Aliasen und Suchbegriffen), Index A–Z und Filter nach Kategorie; jeder Begriff hat eine Detailseite
  `/begriffe/…` mit Kurzbeschreibung, Beschreibung, Kategorien, Herkunft, Quelle und Verweis auf weitere Bedeutungen
  derselben Abkürzung. Öffentlich ist immer der freigegebene Stand; redaktionelle Notizen bleiben intern.
  Administration auch über den Fuss der Website erreichbar.
- **Excel-Import und -Export (#13, #15):** gleiches Format wie der Excel-Export des Intranets (19 Spalten,
  Mehrfachwerte mit «;»). Import immer zuerst als Vorschau (neu / geändert / Fehler), übernommen wird erst mit
  «Übernehmen»; Zeilen ohne ID werden neu angelegt, eine ID aus dem Intranet bleibt erhalten, nie wird gelöscht.
  Unbekannte Kategorien und Herkünfte auf Wunsch neu anlegen. Importierte Begriffe sind Entwürfe. Export aller
  Begriffe und leere Vorlage. Neue Seite «Begriffe» in der Administration (Liste mit Filter und Stand der
  Veröffentlichung).
- **Ausgewählte veröffentlichen (#23):** in der Begriffsliste Einträge auswählen (einzeln, alle gefilterten oder
  «Alle Entwürfe auswählen») und in einem Schritt veröffentlichen – ein gemeinsamer Datenstand; Begriffe ohne
  Änderung seit der letzten Freigabe werden übersprungen.
- **Weg in die Administration:** Knopf «Anmelden» bzw. «Administration» oben auf der Website; in der Übersicht der
  Administration Knöpfe zu Excel-Import, Begriffen und Excel-Export.
- **Datenmodell (#12):** Begriffe, Kategorien, Herkunft, Schreibweisen und Revisionen in SQLite. Jede Änderung
  ergibt eine unveränderliche Revision; öffentlich ist nur die freigegebene, Änderungen danach bleiben Entwurf.
  Jede Veröffentlichung erzeugt einen neuen Datenstand mit Prüfsumme (für den Sync). Offizielle Felder nur mit
  Recht änderbar, mehrdeutige Abkürzungen erlaubt, IDs aus dem Intranet bleiben erhalten. Administration zeigt
  Anzahl Begriffe, Listen und Datenstand.
- **Startdatei `start.bat` (#20):** lokaler Start unter Windows per Doppelklick – holt zuerst den neuesten Stand
  des Branches (`start.bat BRANCH` checkt einen anderen Branch aus, `--ohne-pull` startet ohne GitHub), bricht bei
  lokalen Änderungen ab, richtet beim ersten Start alles ein und fragt nach dem Admin, sonst Pakete und Datenbank
  nachführen.

### Behoben

- **Versionen auf dem Server (#20):** `CHANGELOG.md` wurde beim Deployment (`git archive`) ausgelassen; die Seite
  «Versionen» wäre leer geblieben. Ausserdem löst eine Änderung am CHANGELOG jetzt ein Deployment aus.

### Geändert

- **Kopf und Fuss fixiert (#28):** Bei langen Begriffslisten bleiben Kopf und Fusszeile der Website sowie der Kopf
  der Administration beim Scrollen sichtbar.

## [0.1.0] – 2026-11-07

### Neu

- **Programmiergerüst (#7):** Laravel 13, Inertia 3, React 19, Tailwind 4 wie im Intranet, SQLite als Datenbank.
  Öffentliche Startseite und Seite «Versionen» (aus diesem CHANGELOG, mit Developer Release), Anmeldung lokaler
  Konten und Administration – ohne Anmeldung lassen sich keine Daten ändern; erster Admin per
  `php artisan glossary:admin`. API-Einstieg `/api/v1` mit OpenAPI 3.1. Auftritt nach CI MarKusSXCH mit Wortmarke
  EduKSX-Glossary; Bausteine aus dem Intranet übernommen. Docker-Image, Prüfung (`ci`) und Deployment auf den
  Hostinger-VPS (`deploy`, eingeschaltet mit `DEPLOY_ENABLED`).
- **Projektkonzept** (`docs/KONZEPT*.md`, Register `docs/ENTSCHEIDE.md`): aus Konzept V1.2 (ChatGPT) und dem
  Glossar des Intranets zusammengeführt – Datenmodell, API und Sync, Stack (SQLite), Auftritt nach CI MarKusSXCH,
  Versionierung, Confluence und MCP (später).
- **Konzept Hosting (#4):** `docs/KONZEPT-HOSTING.md` – zuerst Container auf dem Hostinger-VPS hinter Traefik,
  Infomaniak später prüfen; Domain `glossary.eduksx.ch` über Cloudflare; GitHub Pages bleibt als reduzierte,
  statische Lesefassung.
- **Projekt-Setup** nach my-github-blueprint: Issue-Vorlagen, Labels, Meilensteine, Release-Ablauf, statische
  Übergangsseite über GitHub Pages.
