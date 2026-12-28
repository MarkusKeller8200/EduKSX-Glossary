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

- **Anmeldung über EduKSX-Ident (#185), Status: Im Test, vor prod ZU PRÜFEN:** Gespeichert werden Aussteller, Kennung,
  Konto-ID und Zeitpunkt der Verknüpfung, bis zum Lösen oder zur Kontolöschung. An- und Abmeldungen stehen 1 Jahr im
  Sicherheitsprotokoll, nur zur Informationssicherheit, nicht zur Kontrolle des Verhaltens. Name, E-Mail-Adresse
  und Rollen werden ohne den Schalter `GLOSSARY_IDENT_ROLLEN` nicht abgerufen; mit ihm gelten zusätzlich die Punkte zu Rollen, neuem Konto, Schule und zur Anzeige vor dem Verknüpfen. Ident erhält beim An- und Abmelden die Client-ID, die Rücksprungadresse und die
  technischen Angaben des Browsers (z. B. IP-Adresse). Vor der Bestätigung einer Verknüpfung liegt die Kennung höchstens
  10 Minuten verschlüsselt in der Sitzung. Beim Verknüpfen und Lösen geht ein Hinweis per E-Mail an das Konto.
  Meldet sich jemand bei Ident ab, endet die Sitzung im Glossary mit der nächsten Anfrage (#342); eine offene Seite bleibt
  bis dahin sichtbar. Anmeldungen nur mit Passwort oder Microsoft bleiben. Im Sicherheitsprotokoll stehen
  `logout.by_provider` (Konto-ID, Anbieter, Zeitpunkt) und `logout.rejected` (fester Grund, ohne Konto), 1 Jahr. Prüfwerte
  der Kennung und der Sitzung bei Ident stehen höchstens 24 Stunden in `federation_logout_marks`, nie die Werte selbst; in
  Sicherungen und Abzügen je Tabelle fehlen sie. Nach dem Verknüpfen in «Mein Konto» führt auch das Abmelden zu Ident.
  Ein Konto ist mit höchstens einem Konto bei Ident verknüpft (EduKSX-Core #453); die Datenbank erzwingt das. Lösen beendet die
  Sitzungen über Ident. Löst die Benutzerverwaltung, bestätigt sie das mit ihrem zweiten Faktor, die Person erhält eine
  E-Mail, und eine neue Verknüpfung braucht deren Freigabe (7 Tage gültig). Bis zur neuen Verknüpfung, zur Klärung oder zur
  Kontolöschung stehen in `identity_link_blocks` Konto-ID, Aussteller und Zeitpunkte. Bis zur Freigabe entsteht für die gelöste
  Kennung auch kein neues Konto (#834, Status: Im Test). Dafür speichert `identity_link_block_identities` nur einen Prüfwert, der
  sich ohne den Schlüssel der Anwendung nicht zurückrechnen lässt, bis zur neuen Verknüpfung oder Kontolöschung, höchstens 12 Monate
  (Frist ZU PRÜFEN, EduKSX-Architektur VK4). Er steht in keinem Protokoll; die Auskunft nennt Zeitraum und Aussteller. Dasselbe gilt,
  wenn die Verknüpfung nach dem Austritt endet. Bestätigt eine Person des Betriebs einen gehaltenen
  Lauf des Abgleichs, steht ihre Konto-ID beim Vermerk (`ident_reconciliation_marks.confirmed_by_ids`), nach dem Lösen bei der Sperre
  (`identity_link_blocks.triggered_by_ids`); wer löst oder freigibt, steht dort in `involved_ids`, allein damit sie die neue Verknüpfung nicht selbst freigibt. Die Angabe entfällt mit
  Vermerk, Sperre oder dem Konto dieser Person; die Auskunft an die betroffene Person ersetzt sie. Löst der Abgleich, nennt das
  Sicherheitsprotokoll 1 Jahr die Art der Bestätigung und je bestätigende Person einen Eintrag mit beiden Konto-IDs und einer
  Vorgangsnummer (`identity.unlink_confirmed`, #891). Zweck: Wer bestätigt hat, entscheidet nicht und gibt nicht frei, auch nach dem
  Zurückspielen einer Sicherung; ist es nicht feststellbar, entscheidet niemand. **Grenze, Status: Offen:** Entstand
  eine Verknüpfung erst nach der zurückgespielten Sicherung und wurde seither gelöst, gilt danach nur die Sperre des Kontos, und das
  Konto kommt zur Prüfung. Nach einem Wechsel von `APP_KEY` ohne `APP_PREVIOUS_KEYS` wirken die Prüfwerte nicht mehr. Lösen, Freigabe und abgewiesene
  Versuche stehen 1 Jahr im Sicherheitsprotokoll, ohne Kennung aus Ident. War ein Konto je mit mehreren Konten bei Ident
  verknüpft, sagt das die Datenherausgabe, ohne Angaben zur anderen Person.
- **Zweiter Faktor zurückgesetzt (#828, Status: Im Test):** Setzt die Benutzerverwaltung oder der Serverbefehl den zweiten Faktor eines mit Ident
  verknüpften Kontos zurück, endet auch die Verknüpfung, und alle Sitzungen enden. Die Sperre nennt in `involved_ids`, wer zurückgesetzt hat: Diese
  Person gibt eine neue Verknüpfung nicht frei. Das Sicherheitsprotokoll hält 1 Jahr beide Konto-IDs und den Anlass fest, beim Serverbefehl
  zusätzlich die Geschäftsnummer (ohne Namen). Die Person erhält immer eine E-Mail, auch ohne Verknüpfung. Der Serverbefehl nimmt als handelnde
  Person nur ein aktives Konto mit dem Recht «Benutzer und Rollen verwalten» und benachrichtigt es. Rechte aus EduKSX-Ident sind ausserhalb der
  Sitzung nicht bekannt; dann steht im Protokoll, dass das Recht nicht geprüft ist. **Restrisiko:** Wer Zugriff auf den Server hat,
  kann eine andere berechtigte Person angeben; das zeigt erst deren E-Mail. Organisations-Admins setzen bei verknüpften Konten nicht zurück. Der Link per
  Mail (nur Konten ohne erhöhte Rechte) lässt die Verknüpfung bestehen: Die Person weist sich dabei mit Passwort und Postfach selbst aus.
- **Sperren und zweiter Faktor durch die Verwaltung (#894, KONZEPT-ANMELDUNG ZF1 bis ZF7, PP6, Status: Im Test, vor prod ZU PRÜFEN):** Zu einer Sperre
  steht ihr Grund aus einer festen Liste, nie Freitext (`users.blocked_reason`), bis zum Entsperren; das Sicherheitsprotokoll nennt ihn 1 Jahr. Ein
  Zurücksetzen speichert die beteiligten Konto-IDs, Zeitpunkte und Prüfwerte von Link und Code (`account_factor_resets`), nach dem Abschluss
  30 Tage, den letzten Vorgang bis zum neuen Faktor. Der Link geht nur an die Person, gilt 60 Minuten und nur mit ihrem Passwort oder dem persönlich übergebenen Code; die Seite
  nennt das Konto nicht. Bei erhöhten Rechten, auch bis 7 Tage nach deren Ende, und bei Konten, die mit EduKSX-Ident verknüpft sind oder waren, handeln zwei Personen. Die zweite hat ein Konto,
  das seit mindestens 7 Tagen besteht, und ihre Rolle nicht eben von der ersten erhalten. Wer
  zurückgesetzt hat, sendet 24 Stunden keinen Passwort-Link. Eine Funktionsadresse (`EDUKSX_ACCOUNT_CONTACT`) erhält zur Kontrolle jede
  Rücksetzung ohne Namen und Konto. Die Auskunft enthält die Vorgänge ohne Prüfwerte und ohne andere Personen. **Grenzen:** Organisations-Admins
  setzen bei einfachen Mitgliedern und die Person selbst über den Link per E-Mail weiterhin nach den bisherigen Regeln zurück, nach
  «Passwort vergessen» aber erst nach 7 Tagen (Auflage 281, Entscheid 28.12.2026; für Organisations-Admins Auflage 283): Sonst genügte allein der Zugriff auf das Postfach. Früher hilft die Administration. Eine zweite Person
  mit Rechten aus EduKSX-Ident gilt als vorhanden, wenn ihr Konto benutzbar ist; ihre Rechte prüft das Glossary erst, wenn sie bestätigt.
- **Eigene Rollen und Rechte (#892, Status: Im Test):** «Mein Konto» zeigt der Person ihre eigenen Rollen, deren Herkunft und Ablauf. Es entstehen keine neuen
  Daten. Eine Kontaktstelle für Fragen dazu fehlt noch: Das Glossary führt keine Funktionsadresse der vergebenden Stelle (RU6).
- **Notfallkonten (#893, Status: Offen):** Zwei Konten ohne Person für den Ausfall von EduKSX-Ident, nur auf dem Server verwaltet. Sie haben bis #202 keine
  Rechte, auch wenn ihnen jemand eine Rolle zuweist. Gespeichert sind Anmeldename, Passwort (Hash), zweiter Faktor (verschlüsselt) und der Tag der letzten
  Anmeldung; das Sicherheitsprotokoll hält Anlegen, Ändern, Anmeldung und falsche Codes 1 Jahr fest, mit Geschäftsnummer. Zwei Funktionsadressen
  (`EDUKSX_EMERGENCY_CONTACTS`) erhalten dazu je eine E-Mail mit Nummer des Kontos, Ereignis und Zeitpunkt. Zweck ist nur die Sicherheit; wer ein Konto
  benutzt hat, hält das Geschäft fest, nicht das Glossary. Persönliche Adressen sind dafür nicht zulässig. Vor prod sind die Adressen und je
  Umgebung zwei verantwortliche Personen festzulegen.
- **Verantwortung für ein Servicekonto übergeben (#821, Status: Im Test):** Gespeichert sind die Konto-ID der vorgeschlagenen Person und der Zeitpunkt.
  Der Vorschlag gilt 14 Tage; danach löscht ihn der tägliche Lauf, sonst entfällt er mit einem neuen Vorschlag, der Übernahme oder dem Konto. Die Person erhält eine E-Mail ohne Namen, die bisherige nach der Übernahme auch. Eine Adresse, zu der
  es kein geeignetes Konto gibt, speichert das Glossary nicht; die Antwort verrät das nicht. Im Protokoll der Servicekonten stehen
  vorgeschlagene und bisherige Person 1 Jahr als Konto-ID, nach dem Löschen des Kontos ohne.
- **Zugang nach dem Lösen (#836, KONZEPT-ANMELDUNG VK4), Status: Im Test, vor prod ZU PRÜFEN:** Kann die Person ihr bisheriges Konto nicht
  selbst bestätigen, fordert sie einen Code an und nennt ihn der Benutzerverwaltung. Gespeichert sind nur Prüfwerte von Kennung und Code
  (`identity_link_requests`), höchstens 7 Tage. Zwei Personen wirken mit: Wer löst oder freigibt, entscheidet nicht; dazu gehört die Prüfung der
  Identität ausserhalb des Systems. Ein neues Konto entsteht nicht, wenn das bisherige gesperrt, zum Löschen
  vorgemerkt oder seit dem Lösen benutzt worden ist, und nur mit Mailversand, damit dessen Inhaber:in davon erfährt. Ob es seit dem Lösen benutzt wurde, ist nur auf den Tag genau (dazu offene Sitzungen) und nach dem Zurückspielen einer Sicherung nicht feststellbar; solche Konten kommen dann zur Prüfung. Sonst wird das bisherige gesperrt und nach der Löschfrist gelöscht; seine
  E-Mail-Adresse weicht sofort einem Platzhalter ohne Personenbezug. Rechte und Einträge gehen nie über. Nach dem Zurückspielen einer
  Sicherung verfallen alle offenen Freigaben und Entscheide. Ein anderes Konto kommt nur in Frage, wenn es Mitglied der
  Organisation ist, für die beide Personen der Verwaltung über Ident angemeldet sind und die das Token der bestätigenden Anmeldung nennt (VK4 e). Für diese Prüfung wird die Organisation aus dem Token nur verglichen und nie ans Konto geschrieben: Bis zur Bestätigung, höchstens 10 Minuten, gilt ein
  Prüfwert davon in der Sitzung, und der Core hält die Kennung so lange verschlüsselt im Cache. Bestätigt die Person auf der Anmeldeseite, nennt der Eintrag
  im Sicherheitsprotokoll wie bei jeder Anmeldung Konto und Organisation, 1 Jahr (KONZEPT-ROLLEN AI1); ein abgewiesener Versuch nennt keine Organisation. Ein verknüpftes Microsoft-Konto zählt als eigenes Anmeldemittel (VK4 f). ZU PRÜFEN: der Ausweg ohne zweite Person. Die Notfallkonten (#893) haben keine Rechte und sind kein Ausweg.
- **Konto von Ident vor dem Verknüpfen zeigen (#808, KONZEPT-ANMELDUNG VK13), Status: Im Test, vor prod ZU PRÜFEN:** Mit
  `GLOSSARY_IDENT_KONTO_ZEIGEN` zeigt das Glossary der Person vor dem Verknüpfen die bestätigte E-Mail-Adresse des eben
  angemeldeten Kontos bei Ident, damit sie nicht das falsche Konto verknüpft. Die Adresse liegt dafür höchstens 10 Minuten
  lesbar und verschlüsselt in der Sitzung (Tabelle `sessions`; der verschlüsselte Eintrag verschwindet beim nächsten Zugriff oder
  mit der Sitzung) und ist nach Bestätigen, Abbrechen und Abmelden weg, auch nach dem Abmelden bei Ident. Sie kommt nicht
  ins Konto und nicht ins Protokoll, und das Glossary gleicht damit keine Konten ab. Ein ID-Token mit
  Adresse bewahrt der Core nicht auf. Eine bestehende Verknüpfung zeigt weiterhin nur ihr Datum.
- **Erprobung auf test (EduKSX-Core #402, #405), Status: Im Test:** Mit `EDUKSX_IDENT_ERPROBUNG` hält das Glossary
  zusätzlich Kennung, Zeitangaben, das Ergebnis des zweiten Faktors (nicht die Mittel), allfällige Rollenangaben aus Ident
  (nicht ausgewertet) und ein Refresh-Token verschlüsselt im Cache, höchstens für die eingestellte Sitzungsdauer. Dazu kommt
  das zuletzt erhaltene ID-Token (EduKSX-Core #456), nur um beim Abmelden die Sitzung bei Ident zu beenden: höchstens 12 Stunden,
  einmal direkt vom Server an Ident gesendet, nie über den Browser, Abgelaufenes stündlich gelöscht, nicht in Sicherungen.
  Auch die Kopie der Datenbank vor jedem Start ist ohne Sitzungen und Cache. Eine laufende Replikation der ganzen Datei
  (Litestream) ist vor Etappe 2 zu klären, **OFFEN**. Beim
  Abmelden, beim Lösen der Verknüpfung, beim Einrichten des eigenen zweiten Faktors und beim Löschen des eigenen Kontos
  widerruft das Glossary das Token bei Ident, soweit der Eintrag noch besteht. Dasselbe gilt, wenn eine andere Stelle die
  Sitzung beendet (Verwaltung, Passwortwechsel, Notfall). Antwortet Ident nicht, läuft das Token dort von selbst ab. Nur auf test und nur mit erfundenen Personen.
- **Rollen aus EduKSX-Ident (#186), Status: Im Test, vor prod ZU PRÜFEN:** Mit `GLOSSARY_IDENT_ROLLEN` hält das Glossary je
  Sitzung über Ident dieselben Angaben wie in der Erprobung verschlüsselt im Cache, höchstens für die eingestellte
  Sitzungsdauer: Kennung, Zeitangaben, Ergebnis des zweiten Faktors, Rollen für das Glossary mit Kennung der Zuweisung,
  Kennung der Organisation, Refresh-Token und das ID-Token ohne Name und Adresse, nur für das Abmelden bei Ident. Zweck ist nur, die Rechte in dieser Sitzung zu bestimmen. Endet die
  Sitzung an anderer Stelle (Verwaltung, Passwortwechsel, Löschfrist, Notfall), widerruft das Glossary das Token bei Ident und
  löscht den Eintrag danach. Von Ident holt es den Sperrstand (Kennungen und Zeitpunkte gesperrter Konten und Zuweisungen),
  nie Namen. Ruhende lokale Rollen und der Zeitpunkt, seit dem die Aufgabe als Organisations-Admin ruht, stehen in der
  Datenherausgabe; ruhende Zuweisungen enden nach 12 Monaten. Fehlt einem Servicekonto die verantwortliche Person, geht eine
  Mail ohne deren Namen an den Plattformbetrieb. Beginn des Ruhens und lokale Anmeldung verknüpfter Konten stehen ohne
  Kennung aus Ident 1 Jahr im Sicherheitsprotokoll. Vor dem Ausschalten enden alle Sitzungen, damit die Token widerrufen sind. Die laufende Replikation der ganzen Datei (Litestream) bleibt vor dem Einschalten
  auf prod zu klären, **OFFEN**.
- **Neues Konto über EduKSX-Ident (#185), Status: Im Test, vor prod ZU PRÜFEN:** Bei der ersten Anmeldung mit einer Rolle
  an einer Schule, die das Glossary führt, entsteht ein Konto. Eine Rolle der Plattform allein genügt nicht. Dafür fordert das Glossary Vorname, Name und E-Mail-Adresse an: Vorname und Name als Anzeige des
  Kontos wie bei der Registrierung, die Adresse als Anmeldename, für Hinweise zur Sicherheit und für «Passwort vergessen». Eine
  gewöhnliche Anmeldung fordert sie nie an. Zuerst nennt eine Seite die Arten der Angaben und den Zweck; erst nach der Bestätigung
  holt eine zweite Anfrage die Werte, höchstens 10 Minuten später, für dieselbe Person und Schule (KONZEPT-ANMELDUNG FA8, #826).
  Ihr Token wird sofort verworfen. Abbrechen oder Ablauf der Frist legt nichts an. Bis zum Entscheid liegen Kennung, Schule, Rollen, Zeitangaben, Ergebnis des zweiten Faktors sowie Refresh- und ID-Token ohne Name und Adresse verschlüsselt im Cache, höchstens 10 Minuten. Abbrechen widerruft das Refresh-Token; läuft nur die Frist ab, bleibt es bei Ident bis zu seinem Ablauf gültig. Die offene Frage zur laufenden Replikation gilt auch für diese Einträge. Nach dem Anlegen zeigt eine Seite die übernommenen Werte und wo man sie
  berichtigt; spätere Änderungen in Ident überschreiben nichts. **Strengere Regel nach FA8 (Entscheid 23.12.2026), Status: Im Test:** Ohne bestätigte Adresse entsteht kein Konto, weil sie der Anmeldename ist. Die gelieferten Angaben werden sofort verworfen, aus keiner anderen Quelle ergänzt, und die Person sieht, an wen sie sich wendet. Die Systemseite zählt solche Abbrüche zusammen mit seltenen anderen Gründen; im Sicherheitsprotokoll steht dazu nur ein fester Grund mit Zeitpunkt, ohne Angaben zur Person. Danach geht ein Hinweis per E-Mail an die Adresse. Wer das Konto
  löscht und in Ident zugewiesen bleibt, erhält bei der nächsten Anmeldung ein neues, leeres Konto. Soll jemand keinen
  Zugang mehr haben, entzieht die Schule zusätzlich die Zuweisung in Ident; eine Sperre im Glossary gilt nur für das
  bestehende Konto. Eine unbestätigte Registrierung belegt ihre Adresse höchstens 7 Tage. Eine Grundrolle ohne Rechte
  (`member`) erhalten nur Mitarbeitende der Schule, nie Lernende, Eltern oder Externe. Ohne
  Zuweisung, mit unbestätigter oder schon vergebener Adresse entsteht nichts. Bei einer vergebenen Adresse bleibt das Verknüpfen des bestehenden Kontos. Führt die Schule die Person nicht mehr, enden die Sitzungen und das Konto ruht. Eine E-Mail nennt die Frist von 30 Tagen, die Übernahme als eigenes Konto und die sofortige Löschung. Meldet sich die Person innert der Frist mit einer Rolle einer anderen Schule an, gilt das Konto weiter, sonst wird es gelöscht. Ohne Anmeldung löscht der tägliche Lauf Konten aus Ident nach 12 Monaten, mit Ankündigung. Ein eigenes Konto verliert nur die Verknüpfung.
- **Eigenes Passwort für Konten ohne eines (#837), Status: Im Test:** Unter «Mein Konto» fordert die Person einen Link an die Adresse ihres
  Kontos an, 60 Minuten gültig und einmal verwendbar, höchstens dreimal je Stunde. Die Anforderung steht mit Konto-ID und Zeitpunkt
  1 Jahr im Sicherheitsprotokoll. Nach dem Setzen enden alle Sitzungen im Glossary, nicht jene beim Anmeldedienst; die Seite sagt das.
- **Schule aus EduKSX-Ident (#186), Status: Im Test, vor prod ZU PRÜFEN:** Hat der Betrieb eine Organisation von Hand einer
  Schule in Ident zugeordnet, gelten in der Sitzung mit einer Rolle dieser Schule deren Darstellung und Rollen. Das Glossary
  liest die Schule nur aus dem geprüften Token und speichert sie weder beim Konto noch bei Vorschlägen. Der
  Organisations-Admin sieht nur Mitglieder, die im Glossary selbst beigetreten sind (Name, E-Mail-Adresse, Beitritt), nie wer
  sich über Ident anmeldet. Vor der Zuordnung zeigt der Befehl dem
  Betrieb die betroffenen Konten nur auf dem Bildschirm; im Protokoll steht die Anzahl. Abgewiesene Anmeldungen stehen ohne
  Kennung und ohne Organisation 1 Jahr im Sicherheitsprotokoll. Einträge zu An- und Abmeldung, Verknüpfung und Ende der
  Zugehörigkeit nennen dort Konto und Schule, ebenfalls 1 Jahr (EduKSX-Architektur KONZEPT-ROLLEN §8g AI1). Die Hinweise vor dem Anlegen und beim Übernehmen nennen es.
- **Abgleich mit EduKSX-Ident (#820), Status: Im Test:** Ein täglicher Lauf holt verpasste Austritte und Löschungen nach. Er
  überträgt nur die Kennungen der verknüpften Konten an Ident, nie Name, Adresse oder Schule. Führt die Schule die Person nicht
  mehr, gilt dasselbe wie nach einer Meldung von Ident: Ein Konto aus Ident ruht 30 Tage und wird dann gelöscht, ein eigenes
  verliert nach der Frist nur die Verknüpfung. Fehlt ein Konto in Ident, wird es gesperrt, bis es geklärt ist. Ein ruhendes lässt sich dann nicht mehr übernehmen, nur noch löschen. Meldet Ident eine Sperre, steht ihr Zeitpunkt getrennt von einer Sperre der Verwaltung beim Konto und endet mit der nächsten gelungenen Anmeldung über Ident, spätestens mit der Löschung des Kontos nach 12 Monaten ohne Anmeldung (Konto aus Ident). Festgehalten
  werden Konto-ID, Status und Zeitpunkt, nie eine Schule; die Vermerke stehen in der Auskunft und entfallen mit der Klärung,
  der Übernahme oder dem Konto. Weichen auffällig viele Konten ab, löscht der Lauf nichts, bis der Betrieb entscheidet.
  Bestätigt Ident ein ruhendes Konto wieder als aktiv, endet das Ruhen mit diesem Lauf, auch nach einer Meldung. Damit eine
  neuere Meldung nicht untergeht, hält das Glossary zusätzlich den Zeitpunkt der letzten Meldung fest, bis das Ruhen endet. Ist die Bearbeitung eingeschränkt, wartet die Löschung. Danach gelten einmalig 30 Tage mit einer Mitteilung (#872, LOESCHKONZEPT «Eingeschränkte Bearbeitung»). Eine in Ident verlangte Löschung meldet das Glossary in dieser Zeit dem Betrieb; sie schliesst Übernahme und neue Frist aus; das Konto wird dadurch nicht zusätzlich gesperrt.
- **Ruheregister (#820), Status: Offen:** Ausserhalb der Datenbank hält das Glossary verschlüsselt fest, welche Rollen ruhen,
  welche Konten mit EduKSX-Ident verknüpft sind oder waren und welche Organisationen Ident führt (nur Art, ID, Zeitpunkt). So
  weckt eine zurückgespielte Sicherung keine ruhenden Rechte. Einträge bleiben auch nach der Kontolöschung; das Verfahren
  zum Kürzen ist vor prod zu klären.
- **Übernahme eines ruhenden Kontos (#186), Status: Im Test, vor prod ZU PRÜFEN:** Die Mitteilung geht an die Adresse aus
  Ident, meist ein Postfach der Schule. Die Übernahme verlangt darum eine eigene Adresse, die
  das Glossary mit einem Link bestätigt. Wer das Postfach der Schule liest, könnte dafür eine fremde angeben (Auflage 161). Nach einer
  Wiederherstellung trägt ein übernommenes Konto wieder die Adresse aus Ident; es bleibt gesperrt, bis die Verwaltung es geprüft hat.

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
- **KI-Recherche (#605, #776), Status: OFFEN:** Anbieter, Vertrag, Datenstandort, Unterauftragnehmer, Ausschluss des
  Trainings und Löschfrist sind ZU PRÜFEN. Bis dahin bleibt sie ausgeschaltet. Gesendet würden Kürzel und Sätze aus
  öffentlichen Quellen; ein Filter lässt erkennbare Personenangaben weg, Namen ohne Anrede können durchrutschen.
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

**Status: BESCHLOSSEN** 19.12.2026 (Entscheid Projektverantwortliche:r per Kachel, #630): Der Vorschlag des Projekts
ist als Haltung des Projekts übernommen. Die rechtliche Prüfung durch eine Fachperson steht aus; Punkte mit
**ZU PRÜFEN** bleiben offen.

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
  Start-Checkliste (`oeffentliches_organ = true` in `.github/blueprint.toml`) und trifft nach diesem Vorschlag nur
  zu, wenn eine Schule oder Gemeinde das Glossary für ihre Aufgaben einsetzt. Der Wert bleibt trotzdem `true` (S6).
- Ob für eine Schule eine Vorabkontrolle nötig ist, entscheidet nicht das Projekt
  ([Auflage 23](DATENSCHUTZ-AUFLAGEN.md)), sondern die Schule, im Zweifel mit der Datenschutzbeauftragten. Für V2 bis
  V5 gibt dieser Abschnitt nur die Einschätzung des Projekts wieder.
- Für Private gilt das DSG: Eine DSFA ist nötig, wenn die Bearbeitung ein hohes Risiko für die Persönlichkeit oder die
  Grundrechte mit sich bringen kann (Art. 22 DSG); der EDÖB wird nur konsultiert, wenn trotz Massnahmen ein hohes
  Risiko bleibt (Art. 23 DSG).

### 7.2 Beurteilung je Betriebsform

| Nr. | Betriebsform                                                                                                                                              | Verantwortlich                                                                                                                                                                                                                                                          | DSFA                                                                                                                                                                                                                                                                                                                                                        | Vorabkontrolle                                                                                                                                                                                                                                                                            | Status  |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| V1  | Zentrales Glossary des Betreibers (Privatperson)                                                                                                          | Betreiber, nach DSG                                                                                                                                                                                                                                                     | Gesetzlich nur bei hohem Risiko (Art. 22 DSG). Vorschlag, ZU PRÜFEN durch die Fachperson: kein hohes Risiko, weil keine besonders schützenswerten Daten, kein Profiling und keine Überwachung (7.3). Die Kurz-Folgenabschätzung vor dem öffentlichen Betrieb bleibt als Regel des Projekts Pflicht (DB-Standard B10, [Auflage 23](DATENSCHUTZ-AUFLAGEN.md)) | Nach Vorschlag nicht anwendbar, ZU PRÜFEN durch die Fachperson: § 10 IDG richtet sich an öffentliche Organe; vorausgesetzt ist, dass der Betreiber nicht mit öffentlichen Aufgaben betraut ist (§ 3 IDG). Eine Konsultation des EDÖB wäre nur bei hohem Restrisiko nötig; Vorschlag: nein | Im Test |
| V2  | Schule oder Gemeinde im Kanton Zürich nutzt das zentrale Glossary mit eigener Organisation (Mitglieder, eigene Darstellung)                               | ZU PRÜFEN durch die Fachperson: Nach dem Entwurf der Datenschutzerklärung ist der Betreiber verantwortlich. Setzt die Schule das Glossary für ihre Aufgabe ein, kann sie als öffentliches Organ verantwortlich sein; der Betreiber bearbeitet dann im Auftrag (§ 6 IDG) | Ist die Schule verantwortlich: DSFA der Schule vor dem Einsatz, auf dem Formular der Datenschutzbeauftragten. Das Projekt liefert dafür die Angaben aus 7.3 und dem [Verzeichnis](DATENSCHUTZ-VERZEICHNIS.md)                                                                                                                                               | Einschätzung des Projekts: nicht nötig, weil kein besonderer Risikofaktor zutrifft (7.3). Den Entscheid trifft die Schule, im Zweifel mit der Datenschutzbeauftragten                                                                                                                     | Im Test |
| V3  | Schule oder Gemeinde betreibt das Glossary selbst ([SELBST-HOSTEN.md](SELBST-HOSTEN.md))                                                                  | Schule bzw. Gemeinde, nach IDG                                                                                                                                                                                                                                          | DSFA der Schule wie V2; dazu ihr eigener Betrieb (Hosting, Sicherung, Mailversand)                                                                                                                                                                                                                                                                          | Einschätzung wie V2: nicht nötig, solange die Schule den Umfang nicht erweitert. Den Entscheid trifft die Schule                                                                                                                                                                          | Im Test |
| V4  | Plattformbetrieb mit EduKSX-Ident (sobald angeschlossen)                                                                                                  | öffentliches Organ, nach IDG                                                                                                                                                                                                                                            | Anmeldung, Konten und Rollen laufen über Ident und das Rollenmodell des Core. Dafür gibt es das Paket [Unterlagen für die Vorabkontrolle](https://github.com/MarkusKeller8200/EduKSX-Core/blob/main/docs/vorabkontrolle/README.md) (Core #244)                                                                                                              | Für das Paket Ident und Rollenmodell voraussichtlich nötig (dort Frage F1). Das Glossary ist darin ein angeschlossenes Modul und nach diesem Vorschlag kein eigener Gegenstand; seine Kurz-Folgenabschätzung geht als Beilage mit                                                         | Im Test |
| V5  | Schule oder Gemeinde bindet das Glossary nur ein (Browser-Erweiterung, Einbindung in eine Webseite, Servicekonto des Intranets), ohne eigene Organisation | Für das Konto der verantwortlichen Person des Servicekontos wie V2; sonst fallen bei der Schule keine Konten an                                                                                                                                                         | Einschätzung des Projekts: Das Lesen veröffentlichter Begriffe ist keine neue Bearbeitung von Personendaten der Schule. ZU PRÜFEN: Meldungen fehlender Begriffe mit freiwilligem Kommentar                                                                                                                                                                  | Einschätzung des Projekts: nicht nötig. Den Entscheid trifft die Schule                                                                                                                                                                                                                   | Im Test |

### 7.3 Besondere Risikofaktoren im Glossary

Die Faktoren folgen dem Formular «Datenschutz-Folgenabschätzung» der Datenschutzbeauftragten, wie es im Core-Paket
aufbereitet ist ([FORMULAR-DSFA.md, Ziffer 3.2](https://github.com/MarkusKeller8200/EduKSX-Core/blob/main/docs/vorabkontrolle/FORMULAR-DSFA.md)).
Das Original lag dort nicht vor; vor einer Verwendung mit dem aktuellen Formular vergleichen. Grundlage der Antworten
sind [DATENSCHUTZ-VERZEICHNIS.md](DATENSCHUTZ-VERZEICHNIS.md) und [DATENKLASSEN.md](DATENKLASSEN.md), Stand ohne Ident.

| Nr. | Risikofaktor                                                     | Vorschlag                                                                 | Begründung                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          | Status  |
| --- | ---------------------------------------------------------------- | ------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| R1  | Automatisierte Einzelentscheidungen                              | nein                                                                      | Über Vorschläge, Rollen und Beitritte entscheiden Personen. Automatisch laufen nur Fristen (zum Beispiel Löschung inaktiver Konten nach Hinweis)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    | Im Test |
| R2  | Systematische Überwachung                                        | nein                                                                      | Protokolle halten Änderungen und sicherheitsrelevante Vorgänge fest, ohne personenbezogene Werte, befristet auf 1 Jahr. Dazu kommen Serverlogs mit IP-Adresse (14 Tage), das Mail-Protokoll mit gekürzter Adresse (90 Tage) und das Import-Protokoll (12 Monate). Alle sind zweckgebunden und befristet, keines dient der Verhaltenskontrolle. Zugriffe von Servicekonten und Diensten stehen einzeln im Protokoll (Konto bzw. Dienst, Organisation, Scope, Zeit; 1 Jahr). Bei nur einer verantwortlichen Person sind sie indirekt auf sie beziehbar; Zweck ist allein die Informationssicherheit, keine Auswertung nach Person oder Arbeitszeit (#852). Die Nutzungsstatistik zählt nur je Tag, ohne Personenbezug | Im Test |
| R3  | Besondere Personendaten                                          | nein                                                                      | Höchste Datenklasse ist «personenbezogen» (Konten, Organisationen, Vorschläge); keine Spalte ist «besonders schützenswert». Restrisiko Freitext (Kommentare, Vorschläge)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | Im Test |
| R4  | Personendaten in grossem Umfang                                  | nein                                                                      | Konten haben Personen, die mitarbeiten (Redaktion, Moderation, Mitglieder von Organisationen); Lesen und Suchen brauchen kein Konto. ZU PRÜFEN, falls die Zahl der Konten stark wächst                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | Im Test |
| R5  | Zusammenführen von Personendaten aus unterschiedlichen Prozessen | nein                                                                      | Keine Übernahme von Personendaten aus anderen Systemen; die Anmeldung mit Microsoft liefert nach Verknüpfung durch die Person die Kennung beim Anmeldedienst (Aussteller, Kennung, Mandant) und die angeforderten Attribute; gespeichert wird dazu die letzte Nutzung                                                                                                                                                                                                                                                                                                                                                                                                                                               | Im Test |
| R6  | Neue Technologien oder biometrische Verfahren                    | nein                                                                      | Der MCP-Server für KI-Assistenten gibt ohne Token nur veröffentlichte Begriffe ab. Mit Token eines Servicekontos je Scope auch Entwürfe, interne Notizen, Kandidaten, eigene Vorschläge und die Darstellung der Organisation; Kandidaten mit erkennbaren Personenangaben werden ausgefiltert, Namen ohne Anrede erkennt der Filter nicht. Eingesandte Texte werden nicht gespeichert. Die KI-Recherche auf dem Server ist aus; vor dem Einschalten sind Abschnitt 4 und R6 neu zu beurteilen (#776). Keine Biometrie                                                                                                                                                                                                | Offen   |
| R7  | Zusammenarbeit von mindestens drei öffentlichen Organen          | ZU PRÜFEN, sobald drei Organe dieselbe Instanz nutzen; Einschätzung: nein | Mehrere Schulen können dieselbe Instanz nutzen, jede sieht aber nur ihre eigenen Mitglieder; gemeinsam ist nur das öffentliche Verzeichnis ohne Personendaten                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Im Test |
| R8  | Scoring oder Profiling                                           | nein                                                                      | Keine Bewertung von Personen                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | Im Test |
| R9  | Online-Zugriffe bzw. Abrufverfahren                              | nein, ZU PRÜFEN                                                           | Kein Abruf von Personendaten durch Dritte: Öffentliche API, öffentliche Exporte und Servicekonten geben Begriffe ab; Servicekonten können Vorschläge einreichen und ihre eigenen lesen. Eingeschaltet lesen auch Dienste mit Token von EduKSX-Ident die Darstellung ihrer Organisation, ohne Konten und Mitglieder; protokolliert werden bei Diensten und Servicekonten Dienst bzw. Konto, Organisation, Scope und Zeit, 12 Monate (#188, #852). Personendaten geben nur «Meine Daten» (an die Person selbst) und der Export in der Verwaltung ab. Der Abgleich zwischen den eigenen Umgebungen läuft ohne Konten. Mit Ident kommen Ereignisse und Abrufe von Rollen dazu (V4)                                      | Im Test |

### 7.4 Wann neu zu beurteilen ist

| Nr. | Auslöser                                                                                                                                           | Folge                                                                                                                                                        | Status |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| A1  | Eine Spalte der Klasse «besonders schützenswert» entsteht                                                                                          | R3 wird «ja»; DSFA nachführen, Vorabkontrolle prüfen. Wächter: Test aus [PLAN-PLATTFORMREGELN-2026-12.md](PLAN-PLATTFORMREGELN-2026-12.md), Abschnitt 3 (D4) | Offen  |
| A2  | Anschluss an EduKSX-Ident                                                                                                                          | V4 gilt; Abschnitt 7.3 mit dem gebauten Stand nachführen                                                                                                     | Offen  |
| A3  | Personendaten gehen an einen KI-Dienst oder an neue Empfänger, oder eine Schnittstelle gibt Personendaten ab                                       | R6 bzw. R9 neu beurteilen                                                                                                                                    | Offen  |
| A4  | Lernende oder Eltern werden Zielgruppe für Konten, oder die Zahl der Konten wächst stark                                                           | R4 und die Beurteilung insgesamt neu                                                                                                                         | Offen  |
| A5  | Ein drittes öffentliches Organ nutzt dieselbe Instanz mit eigener Organisation                                                                     | R7 mit der Fachperson klären                                                                                                                                 | Offen  |
| A6  | Hosting oder Mailversand wechseln zu einem Anbieter mit Bearbeitung im Ausland (zum Beispiel Mailversand über Microsoft 365 oder Google Workspace) | Bekanntgabe ins Ausland beurteilen, DSFA nachführen                                                                                                          | Offen  |
| A7  | Besondere Personendaten tauchen im Freitext auf (Kommentare, Vorschläge)                                                                           | R3 neu beurteilen, Hinweise in den Formularen prüfen                                                                                                         | Offen  |
| A8  | Das totalrevidierte IDG tritt in Kraft                                                                                                             | Abschnitt 7 gesamthaft prüfen (S5)                                                                                                                           | Offen  |

### 7.5 Offene Schritte

| Nr. | Schritt                                                                                                                                                                                                                                                                                                                | Wer                      | Status      |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ | ----------- |
| S1  | Vorschlag für V1 entscheiden und die Einschätzung für V2 bis V5 als Haltung des Projekts abnehmen (Abschnitt «Entscheide»). Die Risikofaktoren aus 7.3 sind mit den Merkblättern verglichen (24.12.2026), der Vergleich mit dem Formular selbst ist offen ([Folgenabschätzung](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) 4.1) | Projektverantwortliche:r | Erledigt 🟢 |
| S2  | Kurz-Folgenabschätzung des Glossary vor dem öffentlichen Betrieb erstellen (DB-Standard B10, Auflage 23); sie dient auch als Beilage für V2 bis V4. Entwurf: [DATENSCHUTZ-FOLGENABSCHAETZUNG.md](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) (#751)                                                                             | Projekt                  | Im Test     |
| S3  | Verantwortung bei V2 klären (Betreiber oder Schule), ebenso ob der Betreiber mit öffentlichen Aufgaben betraut ist (§ 3 IDG), und in Datenschutzerklärung und Nutzungsbedingungen festhalten                                                                                                                           | Fachperson               | Offen       |
| S4  | Hinweis für öffentliche Organe in [SELBST-HOSTEN.md](SELBST-HOSTEN.md): eigene DSFA, Entscheid über die Vorabkontrolle liegt beim Organ. Steht dort im Abschnitt «Datenschutz» (#751)                                                                                                                                  | Projekt                  | Im Test     |
| S5  | Begriffe und Paragrafen nach Inkrafttreten des totalrevidierten IDG prüfen (EduKSX-Architektur #234)                                                                                                                                                                                                                   | Projekt                  | Offen       |
| S6  | Wert `oeffentliches_organ` in `.github/blueprint.toml`: bleibt `true` (Entscheid 24.12.2026, #751). Er meint laut Blueprint die Zielgruppe («Anwendung für ein öffentliches Organ»), nicht den Betreiber, und verlangt nur die Folgenabschätzung. Schulen und Gemeinden setzen das Glossary ein                        | Projektverantwortliche:r | Erledigt 🟢 |

Eine DSFA wurde nicht eingereicht und kein Termin vereinbart: Nach dem Vorschlag ist das für den Betreiber des
zentralen Glossary nicht nötig; für Schulen entscheidet das jeweilige Organ.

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

| Datum      | Punkt                           | Entscheid                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | Quelle                                                                                                                                                                   | Status      |
| ---------- | ------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------- |
| 19.12.2026 | DSFA bzw. Vorabkontrolle (#630) | **BESCHLOSSEN als Haltung des Projekts, ZU PRÜFEN durch die Fachperson:** Der Betreiber des zentralen Glossary (Privatperson, DSG) reicht keine Vorabkontrolle ein; nach Vorschlag besteht mangels hohem Risiko auch keine gesetzliche Pflicht zur DSFA. Setzt eine Schule das Glossary ein, trifft nach Einschätzung des Projekts kein besonderer Risikofaktor zu; den Entscheid über DSFA und Vorabkontrolle trifft die Schule. Die Kurz-Folgenabschätzung vor dem öffentlichen Betrieb bleibt Pflicht (Regel des Projekts). Im Plattformbetrieb mit Ident läuft die Vorabkontrolle über das Paket Ident und Rollenmodell | Kachel Projektverantwortliche:r 19.12.2026; Abschnitt 7; Merkblätter der Datenschutzbeauftragten (V 3.1 und V 2.1, Oktober 2025); § 10 IDG, § 24 IDV; Art. 22 und 23 DSG | Erledigt 🟢 |
