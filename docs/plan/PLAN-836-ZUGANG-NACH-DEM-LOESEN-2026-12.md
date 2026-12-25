# Plan #836: Zugang nach dem Lösen über die Benutzerverwaltung

Grundlage: EduKSX-Architektur, KONZEPT-ANMELDUNG §4a VK4 (a, b, d), VK5, VK6 und VK7; Bausteine aus EduKSX-Core 0.12.0 (#500, E117).
Freigegeben am 23.12.2026 für 0.25.0. Status je Punkt: Offen, In Arbeit, Im Test, 🟢 Erledigt.

## Ausgangslage

Hat die Benutzerverwaltung die Verknüpfung mit EduKSX-Ident gelöst, entsteht für dieselbe Identität kein zweites Konto (#834). Nach
der Freigabe bestätigt die Person ihr bisheriges Konto selbst. Kann sie das nicht, bleibt sie heute ausgesperrt. Betroffen sind Konten,
die nur Microsoft als weiteren Anmeldedienst haben, Personen, die den Zugang zur alten Adresse verloren haben, und Fälle, in denen die
Identität mit dem falschen Konto verknüpft war.

## Ablauf

| Nr. | Schritt                                                                                                                                                                                                                                                                           | Status  |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| Z1  | Seite «Konto verknüpfen»: Knopf «Code anfordern». Die Seite zeigt den Code einmal. Die Antwort sagt nichts über bestehende Konten. Gespeichert sind nur Prüfwerte, höchstens 7 Tage (Core)                                                                                        | Im Test |
| Z2  | Benutzerverwaltung, Person A: Verknüpfung freigeben wie bisher, oder für ein anderes bestehendes Konto (E-Mail-Adresse des richtigen Kontos eingeben)                                                                                                                             | Im Test |
| Z3  | Benutzerverwaltung, Person B: Code eingeben und prüfen. Die Seite nennt, ob die Anfrage von der gelösten Identität stammt, bis wann sie gilt und bei Z2 das andere Konto. Wer gelöst oder freigegeben hat, wird abgewiesen                                                        | Im Test |
| Z4  | Person B entscheidet: bisheriges Konto bestätigen (nur ohne eigenes Passwort und ohne verknüpftes Microsoft-Konto), neues Konto erlauben oder dem anderen Konto zustimmen. Stammt die Anfrage von einer anderen Identität, geht nur das Bestätigen und nur mit eigener Ankreuzung | Im Test |
| Z5  | Die Person meldet sich neu mit EduKSX-Ident an; erst dann wirkt der Entscheid                                                                                                                                                                                                     | Im Test |
| Z6  | Neues Konto: In derselben Transaktion wird das bisherige gesperrt, seine Sitzungen enden, und es ist zum Löschen vorgemerkt (Frist wie bei jedem Konto, `retention.account_deletion_days`). Rollen, Mitgliedschaft und Beiträge gehen nicht über                                  | Im Test |
| Z7  | Die E-Mail-Adresse des bisherigen Kontos wird immer durch einen Platzhalter ohne Personenbezug ersetzt. Ein so ersetztes Konto lässt sich nicht wiederherstellen; bis zum Löschen gibt es weiterhin die Auskunft über die Benutzerverwaltung                                      | Im Test |
| Z8  | Anderes Konto: aktiv, nicht gesperrt, nicht ruhend, nicht eingeschränkt, nicht zum Löschen vorgemerkt, mit eigenem Passwort, schon einmal benutzt und Mitglied der Organisation der Freigabe (siehe «Selbe Organisation»). Die Person bestätigt es dort selbst mit dem Passwort   | Im Test |

## Regeln

- **Bestätigung (VK6):** Jeder Schritt der Verwaltung verlangt den eigenen zweiten Faktor, höchstens 10 Minuten alt; in einer Sitzung über
  EduKSX-Ident die Bestätigung dort. Nie am eigenen Konto, nie an einem Konto mit mehr Rechten.
- **Schutzregeln:** Das letzte Konto der Verwaltung lässt sich nicht ersetzen. Wer als einzige Person eine Organisation verwaltet, regelt
  zuerst die Nachfolge. Ist das bisherige Konto gesperrt, zum Löschen vorgemerkt oder seit dem Lösen benutzt, oder fehlt der
  Mailversand, gibt es kein neues. Ändert sich das zwischen Entscheid und Anmeldung, entsteht ebenfalls keines.
- **Nachrichten:** bestätigt, neues Konto erlaubt, Verknüpfung berichtigt (bisheriges Konto) und Verknüpfung erlaubt (anderes Konto). Die
  letzten zwei nennen nichts zum anderen Konto. Keine nennt die handelnde Person.
- **«Mein Konto»:** Eine Freigabe für ein anderes Konto erscheint beim bisherigen nicht als Freigabe.
- **Protokoll (VK7):** schreibt der Core mit beiden handelnden Personen; das Glossary ergänzt nur die Beschriftungen.
- **«Selbe Organisation» (VK4 e, #858), Status: Im Test:** siehe Abschnitt «Abgleich mit VK4 e bis h».
- **Zweite Person:** Ihr Konto muss älter sein als das Lösen.
- **Zurückspielen einer Sicherung:** Freigaben und Entscheide verfallen, ein ersetztes Konto bleibt ersetzt.
- **Schalter:** `eduksx.federation.link_requests` gilt, sobald EduKSX-Ident eingeschaltet ist. Keine neue Einstellung, keine Migration.

## Abgleich mit VK4 e bis h (#858)

| Punkt                        | Umsetzung                                                                                                                                                                                                                                                                                                                                                                                     | Status  |
| ---------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| e, Organisation der Freigabe | Beide Personen der Verwaltung handeln in einer Sitzung über EduKSX-Ident für eine Organisation. Das Zielkonto ist im Glossary aktives Mitglied genau dieser Organisation. Da ein Konto höchstens eine Mitgliedschaft hat, steht die Organisation damit fest und wird nirgends zusätzlich gespeichert. Wechselt das Konto nach der Freigabe die Organisation, zählt die Freigabe nicht mehr    | Im Test |
| e, bestätigende Anmeldung    | Das Token dieser Anmeldung muss dieselbe Organisation nennen. Bis zur Bestätigung steht nur ein Prüfwert in der Sitzung                                                                                                                                                                                                                                                                       | Im Test |
| e, bisheriges Konto          | Muss nicht Mitglied sein; das verlangt das Konzept nicht mehr                                                                                                                                                                                                                                                                                                                                 | Im Test |
| f, eigenes Anmeldemittel     | Ein Passwort oder ein verknüpftes Microsoft-Konto, solange das Glossary diese Anmeldung anbietet. Passkeys führt das Glossary nicht. Ein Entfernen durch die Verwaltung gibt es nicht                                                                                                                                                                                                         | Im Test |
| g, keine zweite Person       | Es bleibt gesperrt; kein Weg über den Betrieb                                                                                                                                                                                                                                                                                                                                                 | Im Test |
| h, Bestandsabgleich          | Im laufenden Betrieb ist ausgeschlossen, wer einen angehaltenen Lauf freigegeben hat; hat sich der Lauf selbst bestätigt, niemand. Nach dem Zurückspielen einer Sicherung ist das nicht mehr feststellbar: Dann entscheidet bei diesen Konten niemand anstelle der Person, und niemand erlaubt ein neues Konto, bis der Core die Art der Bestätigung im Protokoll festhält (EduKSX-Core #517) | Im Test |

**Folgen und Abweichungen:** Wer nur lokal angemeldet ist oder in Ident nur eine Plattformrolle hat, kann kein anderes Konto freigeben. Für
Organisationen, die EduKSX-Ident nicht führt, gibt es diesen Weg nicht. Die Organisation der
Freigabe ist aus der Mitgliedschaft abgeleitet: Ordnet der Betrieb die Organisation während der 7 Tage einer anderen Kennung zu, merkt das
Glossary es nicht (Auflage 223).

## Nicht in diesem Vorhaben

Lösen nach dem Zurücksetzen des zweiten Faktors (#828, triage) und Umstellen auf Passwort. Das Lösen bleibt abgewiesen, solange das Konto
kein eigenes Passwort hat (VK5).

## Datenschutz

Prüfung P38 vor dem Bau: mit Auflagen 197 bis 207 ([DATENSCHUTZ-AUFLAGEN.md](../DATENSCHUTZ-AUFLAGEN.md)), eingearbeitet. Offen bleibt 207 im Konzept. Prüfung P42 zum Abgleich mit VK4 e bis h (#858).
