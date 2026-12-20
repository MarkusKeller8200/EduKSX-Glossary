# Plan: Sicherheitsprotokoll aus Core übernehmen (#700)

**Stand:** 18.12.2026. Plan für den Wechsel vom eigenen Protokoll `user_audit` auf `Security\SecurityLog` aus
`eduksx/core`. Nichts ist umgestellt. Grundlage: Glossary auf Stand `main`, EduKSX-Core 0.8.0 und
`docs/KONZEPT-ROLLEN.md` Version 1.14 (Abschnitt «Sicherheitsprotokoll», E33, E40, E47). Gehört zu
[PLAN-681-CORE-UEBERNAHME-2026-12.md](plan/PLAN-681-CORE-UEBERNAHME-2026-12.md), Baustein 11, und hängt mit
[PLAN-RECHTE-MATRIX-2026-12.md](PLAN-RECHTE-MATRIX-2026-12.md) zusammen (L7, Schritt 6).

**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

## 1. Ausgangslage

| Punkt                | Befund                                                                                                                                                                                                                                    | Status      |
| -------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| Protokoll heute      | Tabelle `user_audit`, geschrieben über `App\Access\Audit::log()` und direkt in `RoleManager`, `AccountManager`, `OrganizationService` und `RoleRequests`; rund 66 Stellen in 27 Dateien, rund 70 Ereignisschlüssel                        | 🟢 Erledigt |
| Felder heute         | Akteur (`actor_id`, `actor_label`), Ziel (`target_user_id`, `target_role_id`), `action`, `old_values`, `new_values`, `result` (`ok`, `denied`, `failed`), `event_id`. Keine IP-Adresse, kein User-Agent, keine Organisation               | 🟢 Erledigt |
| Anzeige heute        | Keine eigene Protokollseite. Ausschnitte im Konto (100 Einträge, Recht `manage-users`), im Verlauf (`History`) und auf der Seite «Einstellungen» (50 Einträge, Recht `settings`). Kein Filter, kein Export                                | 🟢 Erledigt |
| Frist heute          | 1 Jahr, fest als Höchstwert (`glossary:loeschfristen`, [LOESCHKONZEPT.md](LOESCHKONZEPT.md))                                                                                                                                              | 🟢 Erledigt |
| Auskunft heute       | `PersonalData::export` nimmt `user_audit` mit, wo die Person Akteur oder Ziel ist                                                                                                                                                         | 🟢 Erledigt |
| Protokoll in Core    | Tabelle `security_events` mit verketteten Einträgen (`previous_hash`, `hash`), `SecurityLog::record()`, `verify()`, `prune()`, `forget()`, Befehl `eduksx:sicherheitsprotokoll`. Details und Grund werden maskiert                        | 🟢 Erledigt |
| Was Core nicht kennt | Ziel und Ergebnis als Felder, Bezeichnung des Akteurs bei Serverbefehlen, Lesen mit Filter, Fristen je Kategorie, Auskunft. Einzelheiten in Abschnitt 3                                                                                   | 🟢 Erledigt |
| Servicekonten        | Die Tabelle `service_account_audit` dient demselben Zweck. Für sie gilt dieser Plan gleich: Ereignisse (Ausstellen, Wechsel, Sperren, Zugriffe nach E47), Altbestand, Frist, Auskunft und Vergessen. Die Umstellung selbst läuft mit #697 | Offen       |
| Tabelle in Core      | Core lädt keine Migration von selbst. `security_events` entsteht erst mit `vendor:publish --tag=eduksx-security-migrations`                                                                                                               | 🟢 Erledigt |

## 2. Felder im Vergleich

| Glossary `user_audit`                    | Core `security_events`                                | Folge                                                            | 🟢 Erledigt |
| ---------------------------------------- | ----------------------------------------------------- | ---------------------------------------------------------------- | ----------- |
| `event_id`                               | `event_id`                                            | gleich                                                           | 🟢 Erledigt |
| `created_at`                             | `occurred_at`                                         | gleich                                                           | 🟢 Erledigt |
| `actor_id`                               | `actor_id`, dazu `actor_ref` (Pseudonym in der Kette) | gleich; `forget()` leert `actor_id`                              | 🟢 Erledigt |
| `actor_label` («Löschfrist», «Abgleich») | fehlt, nur `actor_type`                               | Serverbefehle über `actor_type` und einen Schlüssel in `details` | 🟢 Erledigt |
| `target_user_id`, `target_role_id`       | fehlt                                                 | braucht Core (K1)                                                | 🟢 Erledigt |
| `result`                                 | fehlt                                                 | braucht Core (K2)                                                | 🟢 Erledigt |
| `old_values`, `new_values`               | `details` (maskiert, nur Referenzen und Kennzahlen)   | Inhalte fallen weg, siehe Abschnitt 5                            | 🟢 Erledigt |
| `new_values.reason`                      | `reason` (500 Zeichen, maskiert)                      | feste Begründungsschlüssel statt Fehlermeldungen                 | 🟢 Erledigt |
| fehlt                                    | `organization_id`, `request_id`                       | Organisation wandert aus dem Detail in das Feld                  | 🟢 Erledigt |
| Sperre im Modell gegen Ändern            | Kette mit täglicher Prüfung                           | stärker als heute                                                | 🟢 Erledigt |

## 3. Was Core dafür braucht (EduKSX-Core #188)

Das Glossary baut nichts davon selbst nach. Die Punkte stehen im Core-Issue; umgesetzt wird dort nach Freigabe.

| Nr. | Punkt                     | Vorschlag                                                                                                                                                                              | Status      |
| --- | ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| K1  | Ziel                      | eigene Felder `target_type` und `target_id` (in der Kette), damit Anzeige, Auskunft und `forget()` das Ziel finden, ohne `details` zu durchsuchen                                      | 🟢 Erledigt |
| K2  | Ergebnis                  | eigenes Feld `result` mit `ok`, `denied`, `failed` (das Konzept nennt «Ergebnis» als Pflichtangabe)                                                                                    | 🟢 Erledigt |
| K3  | Lesen                     | Abfrage mit Filter (Zeitraum, Aktion, Akteur, Ziel, Organisation) und Blättern, gebunden an `access.audit.read`; die Oberfläche kommt mit der gemeinsamen Rechteverwaltung (Etappe 10) | 🟢 Erledigt |
| K4  | Fristen je Kategorie      | `prune()` kennt eine einzige Frist. E40 verlangt 12 Monate und 5 Jahre je Kategorie, dazu einen Halt bei laufendem Vorfall oder Auskunftsgesuch                                        | 🟢 Erledigt |
| K5  | Vergessen auch als Ziel   | `forget()` leert heute nur `actor_id`. Mit K1 muss auch der Bezug als Ziel entfernbar sein, ohne die Kette zu brechen (Pseudonym wie beim Akteur)                                      | 🟢 Erledigt |
| K6  | Auskunft                  | Lesefunktion «Einträge zu dieser Person» für die Datenauskunft des Moduls                                                                                                              | 🟢 Erledigt |
| K7  | Akteur bei Serverbefehlen | feste Werte für `actor_type` (Person, Servicekonto, System) und ein Schlüssel für den Auslöser (z. B. `retention`, `sync`)                                                             | 🟢 Erledigt |
| K8  | Nachweis der Löschung     | E40: Core vermerkt die Löschung als Zählung ohne Personendaten. Fehlt in 0.8.0                                                                                                         | 🟢 Erledigt |

## 4. Ereignisse zuordnen

Das Konzept (E33) verlangt im Sicherheitsprotokoll Ablehnungen, privilegierte Vorgänge, Exporte, alle Vorgänge der
Rechteverwaltung, Servicekonten und technische Sicherheit, aber kein Verhaltensprotokoll. Die heutigen Schlüssel
erfüllen das Namensmuster von Core schon.

| Gruppe heute                   | Beispiele                                                                                                                                              | Vorschlag                                                                                                          | Kategorie nach E40     | 🟢 Erledigt |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------ | ---------------------- | ----------- |
| Rollen                         | `role.assigned`, `role.revoked`, `role.permissions`, `role.request_*`                                                                                  | ins Sicherheitsprotokoll; Namen nach den Rechten `access.*`, sobald #682 umgestellt ist                            | Rollenverwaltung       | Im Test     |
| Konto: Sicherheit              | `account.blocked`, `account.password_reset`, `account.email_changed`, `account.deleted`, `account.data_exported`                                       | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | 🟢 Erledigt |
| Zweiter Faktor, Anmeldedienste | `mfa.*`, `identity.linked`                                                                                                                             | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | 🟢 Erledigt |
| Organisation: Rechte           | `organization.admin_granted`, `.admin_revoked`, `.member_blocked`                                                                                      | ins Sicherheitsprotokoll, mit `organization_id`                                                                    | Rollenverwaltung       | 🟢 Erledigt |
| Organisation: Fachliches       | `organization.renamed`, `.display`, `.proposal_confirmed`                                                                                              | nicht ins Sicherheitsprotokoll; steht schon im Änderungsverlauf `data_changes`                                     | –                      | 🟢 Erledigt |
| System                         | `system.dump`, `system.restore`, `system.update.requested`                                                                                             | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | 🟢 Erledigt |
| Einstellungen                  | `settings.changed`                                                                                                                                     | nur noch im Änderungsverlauf (Core schreibt ihn schon); beendet die doppelte Protokollierung                       | –                      | 🟢 Erledigt |
| Abgleich                       | `sync.peer.created`, `sync.pulled`, `abgleich.run`                                                                                                     | Gegenstellen ins Sicherheitsprotokoll; Läufe bleiben im Ablaufprotokoll des Abgleichs                              | Sicherheitsereignisse  | 🟢 Erledigt |
| Ohne Sicherheitsbezug          | `news.answered`, `privacy.acknowledged`, `account.notices_reset`                                                                                       | nicht ins Sicherheitsprotokoll. Die Kenntnisnahme der Datenschutzhinweise bleibt als Datum beim Konto              | –                      | Offen       |
| Konto: gewöhnliche Vorgänge    | `account.registered`, `account.verified`, `organization.invited`, `organization.joined`                                                                | nicht ins Sicherheitsprotokoll (sonst Verhaltensprotokoll); Nachweis bleibt beim Konto bzw. bei der Mitgliedschaft | –                      | 🟢 Erledigt |
| Aufheben und Wiederherstellen  | `account.unblocked`, `account.deletion_restored`, `mfa.reset`, `mfa.recovery_used`, `organization.restored`, `system.backup`, Abzüge über den Abgleich | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | 🟢 Erledigt |
| Zu klären                      | fehlgeschlagene Anmeldungen, Sperren nach Fehlversuchen                                                                                                | heute ohne Eintrag; das Konzept nennt «Sperren, fehlgeschlagene Prüfungen». Klären mit #699 (Anmeldung)            | Sicherheitsereignisse  | Offen       |
| Neu                            | abgelehnte Zugriffe auf privilegierte Rechte                                                                                                           | kommt mit der Rechte-Matrix (#682) aus Core                                                                        | Zugriffsentscheidungen | Im Test     |

Die vollständige Liste aller Schlüssel mit Zuordnung entsteht als erster Schritt der Umsetzung, als Test, der jeden
Schlüssel genau einer Zeile zuordnet. Sie wird vor Schritt 6 vorgelegt. Für jeden Schlüssel, der nicht ins
Sicherheitsprotokoll geht, nennt sie, wo der Nachweis bleibt. Die Kenntnisnahme der Datenschutzhinweise entfällt im
Protokoll erst, wenn Version und Zeitpunkt beim Konto stehen.

## 5. Personendaten in den Einträgen

| Nr. | Befund heute                                                                                                                                          | Vorgabe für das neue Protokoll                                                                                                                                                           | Status      |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| P1  | `account.email_changed` speichert die alte und die neue E-Mail-Adresse im Detail. Das Verzeichnis sagt, personenbezogene Werte würden nie gespeichert | keine Adressen; nur «geändert». Für den Altbestand siehe P6                                                                                                                              | Im Test     |
| P2  | `reason` enthält bei Ablehnungen und Fehlern die Meldung der Ausnahme, die Namen enthalten kann                                                       | feste Begründungsschlüssel (z. B. `own_role`, `last_admin`); Freitext nur, wo eine Person einen Grund eingibt                                                                            | In Arbeit   |
| P3  | Organisationen stehen mit Namen und Domain im Detail                                                                                                  | `organization_id` im Feld, kein Name                                                                                                                                                     | Im Test     |
| P4  | `settings.changed` speichert alte und neue Werte                                                                                                      | entfällt im Sicherheitsprotokoll (Abschnitt 4)                                                                                                                                           | 🟢 Erledigt |
| P5  | Beim Löschen eines Kontos bleibt `user_audit` unverändert. Das Verzeichnis sagt, der Bezug werde entfernt                                             | `SecurityLog::forget()` beim Löschen des Kontos, als Akteur und als Ziel (K5)                                                                                                            | Im Test     |
| P6  | P1 und P5 betreffen den laufenden Betrieb, nicht erst die Umstellung                                                                                  | eigenes Issue als Fehler, sofort und unabhängig von Core: Adressen nicht mehr schreiben, bestehende entfernen (als Zählung vermerkt), Bezug beim Löschen leeren, Verzeichnis berichtigen | Im Test     |
| P8  | Nach dem Vergessen bleibt in Core ein Pseudonym in der Kette, und das Löschregister kennt die Kennung des Kontos                                      | festlegen, was rückführbar bleibt, durch wen und wie lange; Halt bei laufendem Vorfall oder Gesuch auch für das Vergessen. Die Rechtsfrage «Löschantrag gegen Halt» ist zu prüfen        | Offen       |
| P7  | Core maskiert `details` und `reason` nach Mustern                                                                                                     | Maskierung ist das Netz, nicht die Regel: Das Glossary übergibt von sich aus nur Referenzen                                                                                              | 🟢 Erledigt |

## 6. Bestehende Einträge

**Entschieden am 18.12.2026 (Projektverantwortliche:r, Kachel zu #700):** Variante A.

| Variante | Inhalt                                                                                                                                                              | Bewertung                                                                                                                                                                              | Status      |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| A        | Altbestand bleibt in `user_audit`, wird nur noch gelesen und läuft mit der heutigen Frist aus. Neue Einträge gehen nur noch nach Core. Danach fällt die Tabelle weg | **Entschieden.** Kein Umschreiben von Personendaten, keine rückdatierte Kette, nach spätestens einem Jahr erledigt. Anzeige und Auskunft lesen während der Übergangszeit beide Quellen | 🟢 Erledigt |
| B        | Altbestand in die Kette von Core übernehmen                                                                                                                         | Die Kette würde Einträge beglaubigen, die nie verkettet waren. Details mit Personendaten (P1 bis P4) würden unveränderlich. Nicht empfohlen                                            | 🟢 Erledigt |
| C        | Altbestand beim Wechsel löschen                                                                                                                                     | Verkürzt die zugesagte Nachvollziehbarkeit von einem Jahr. Nicht empfohlen                                                                                                             | 🟢 Erledigt |

Bei Variante A wirken Löschen des Kontos, Auskunft und Leserecht während der Übergangszeit auf beide Tabellen, je mit
einem Test. Der Altbestand wird vorher nach P6 bereinigt. Fällt der Entscheid in Abschnitt 7 auf längere Fristen,
gelten sie nur für neue Einträge.

Bei Variante A gilt die Regel «erst erweitern, eine Version später aufräumen»: Die Tabelle `user_audit` wird frühestens
entfernt, wenn der letzte Eintrag abgelaufen ist.

## 7. Löschfristen

| Punkt              | Befund                                                                                                                                                                                             | Folge                                                                                                                                                | Status |
| ------------------ | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| Widerspruch        | Glossary: 1 Jahr als Höchstfrist der Plattform (Entscheid im Chat vom 03.12.2026). Rollenkonzept E40 (17.12.2026): 12 Monate für Sicherheitsereignisse, 5 Jahre für Rollenverwaltung und Freigaben | Entscheid im Architektur-Repository. Bis dahin gilt im Glossary weiter 1 Jahr                                                                        | Offen  |
| Technik            | Core 0.8.0 löscht mit einer einzigen Frist von 365 Tagen                                                                                                                                           | Das Glossary setzt die Frist ausdrücklich in der eigenen Konfiguration. Ein Test schlägt fehl, wenn ein Core-Update eine längere Frist wirksam macht | Offen  |
| Zuständiger Befehl | Heute löscht `glossary:loeschfristen`, künftig `eduksx:sicherheitsprotokoll --prune`                                                                                                               | Während der Übergangszeit laufen beide. [LOESCHKONZEPT.md](LOESCHKONZEPT.md) und das Verzeichnis werden nachgeführt                                  | Offen  |
| Einstellung        | `retention.audit_years` gilt heute für `user_audit` und `data_changes`                                                                                                                             | bleibt für `data_changes`; für das Sicherheitsprotokoll gilt die Konfiguration von Core                                                              | Offen  |

## 8. Anzeige und Leserechte

| Punkt                 | Befund                                                                                                                                   | Vorschlag                                                                                                                                                                                                                                                                            | Status      |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------- |
| Leserecht             | Heute sieht das Protokoll eines Kontos, wer `manage-users` hat. Das Konzept trennt `access.audit.read` von den Rechten der Vergabe (E47) | Mit #682 ein eigenes Leserecht, das auch für den Altbestand gilt. Welche Rolle es erhält, ist offen (nie zusammen mit der Vergabe). Lesen und Export des Protokolls werden selbst protokolliert. Die Benutzerverwaltung sieht im Konto nur noch den Verlauf der Rollen dieses Kontos | Offen       |
| Oberfläche            | Das Konzept sieht eine gemeinsame Oberfläche vor (Etappe 10, E55)                                                                        | Keine neue Protokollseite im Glossary. Die heutigen Ausschnitte lesen bis dahin über K3                                                                                                                                                                                              | 🟢 Erledigt |
| Seite «Einstellungen» | zeigt die letzten 50 Änderungen aus `user_audit`                                                                                         | liest künftig aus dem Änderungsverlauf                                                                                                                                                                                                                                               | 🟢 Erledigt |
| Auskunft              | `PersonalData` findet Tabellen über die Spaltennamen                                                                                     | `security_events` aufnehmen, als Akteur und als Ziel (K1, K6); handelnde Dritte nur als Funktion; Test `MeineDatenTest` erweitern                                                                                                                                                    | Im Test     |

## 9. Tabelle `role_requests`

| Punkt         | Befund                                                                                                                           | Vorgabe                                                                                                                               | Status      |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| Gleicher Name | Glossary: Bewerbung als Moderator:in (fortlaufende Nummer, 24 Monate). Core: Vier-Augen-Vergabe (UUID, andere Spalten, 365 Tage) | Die Core-Migration (`eduksx-role-request-migrations`) im Glossary nie veröffentlichen                                                 | 🟢 Erledigt |
| Schutz heute  | Core veröffentlicht nur auf Befehl und überspringt eine bestehende Tabelle. Die Stufe ist ohne `eduksx.role_requests.roles` aus  | Test im Glossary: Die Konfiguration bleibt leer, und unter `database/migrations` liegt keine Core-Migration zu `role_requests`        | 🟢 Erledigt |
| Später        | Mit der Rechte-Matrix (#682) braucht das Glossary die Vier-Augen-Vergabe von Core                                                | Vorher die eigene Tabelle umbenennen (z. B. `moderation_applications`), abwärtskompatibel über zwei Versionen. Eigenes Issue bei #682 | Offen       |

## 10. Reihenfolge

| Schritt | Inhalt                                                                                                                | Voraussetzung                           | Status      |
| ------- | --------------------------------------------------------------------------------------------------------------------- | --------------------------------------- | ----------- |
| 1       | Plan (dieses Dokument) und Prüfung durch den `privacy-reviewer`                                                       | –                                       | 🟢 Erledigt |
| 2       | P6 beheben: keine Adressen im Protokoll, Bezug beim Löschen des Kontos leeren                                         | Freigabe des Issues                     | Im Test     |
| 3       | Entscheid Fristen (Abschnitt 7); Altbestand ist entschieden (Variante A)                                              | Kachel; Fristen über EduKSX-Architektur | Offen       |
| 4       | Core ergänzt K1 bis K8                                                                                                | EduKSX-Core #188                        | 🟢 Erledigt |
| 5       | Test, der jeden heutigen Schlüssel einer Zeile aus Abschnitt 4 zuordnet; Schutztest zu `role_requests` (Abschnitt 12) | –                                       | 🟢 Erledigt |
| 6       | `security_events` anlegen, `Audit::log()` schreibt nach Core, `user_audit` nur noch lesen                             | Core-Release mit Schritt 4              | 🟢 Erledigt |
| 7       | Anzeige, Auskunft, Löschen des Kontos und Löschfristen umstellen; Dokumente nachführen                                | Schritt 6                               | 🟢 Erledigt |
| 8       | Prüfung der Umsetzung durch den `privacy-reviewer`                                                                    | Schritt 7                               | 🟢 Erledigt |
| 9       | `user_audit` entfernen                                                                                                | letzter Alteintrag abgelaufen           | Offen       |

## 11. Datenschutzprüfung

Urteil vom 18.12.2026: unbedenklich mit Auflagen (Nr. 1 bis 10). Urteil und Auflagen des `privacy-reviewer` stehen im Register [DATENSCHUTZ-AUFLAGEN.md](DATENSCHUTZ-AUFLAGEN.md).

## 12. Zuordnung der Schlüssel (Schritt 5, #736)

Stand 18.12.2026. Die Zuordnung steht im Code (`App\Access\SecurityEvents`), ein Test hält fest, dass jeder Schlüssel im Code genau einer Zeile zugeordnet ist. Die Liste ist freigegeben (Kachel 18.12.2026); seit Schritt 6 schreibt `SecurityEvents::record()` ins Sicherheitsprotokoll des Core, `user_audit` wird nur noch gelesen.

### 12.1 Ins Sicherheitsprotokoll

| Schlüssel                         | Ziel         | Status      |
| --------------------------------- | ------------ | ----------- |
| `account.created`                 | Konto        | 🟢 Erledigt |
| `account.blocked`                 | Konto        | 🟢 Erledigt |
| `account.unblocked`               | Konto        | 🟢 Erledigt |
| `account.deleted`                 | Konto        | 🟢 Erledigt |
| `account.deletion_scheduled`      | Konto        | 🟢 Erledigt |
| `account.deletion_restored`       | Konto        | 🟢 Erledigt |
| `account.delete_requested`        | Konto        | 🟢 Erledigt |
| `account.processing_restricted`   | Konto        | 🟢 Erledigt |
| `account.processing_unrestricted` | Konto        | 🟢 Erledigt |
| `account.password`                | Konto        | 🟢 Erledigt |
| `account.password_reset`          | Konto        | 🟢 Erledigt |
| `password.reset_sent`             | Konto        | 🟢 Erledigt |
| `account.email_change_requested`  | Konto        | 🟢 Erledigt |
| `account.email_changed`           | Konto        | 🟢 Erledigt |
| `account.data_exported`           | Konto        | 🟢 Erledigt |
| `mfa.enabled`                     | Konto        | 🟢 Erledigt |
| `mfa.recovery_codes`              | Konto        | 🟢 Erledigt |
| `mfa.recovery_used`               | Konto        | 🟢 Erledigt |
| `mfa.reset_requested`             | Konto        | 🟢 Erledigt |
| `mfa.reset`                       | Konto        | 🟢 Erledigt |
| `identity.linked`                 | Konto        | 🟢 Erledigt |
| `identity.unlinked`               | Konto        | 🟢 Erledigt |
| `role.assigned`                   | Konto        | 🟢 Erledigt |
| `role.revoked`                    | Konto        | 🟢 Erledigt |
| `role.permissions`                | Rolle        | 🟢 Erledigt |
| `role.created`                    | Rolle        | 🟢 Erledigt |
| `role.requested`                  | Konto        | 🟢 Erledigt |
| `role.request_withdrawn`          | Konto        | 🟢 Erledigt |
| `role.request_accepted`           | Konto        | 🟢 Erledigt |
| `role.request_rejected`           | Konto        | 🟢 Erledigt |
| `organization.admin_granted`      | Konto        | 🟢 Erledigt |
| `organization.admin_revoked`      | Konto        | 🟢 Erledigt |
| `organization.member_blocked`     | Konto        | 🟢 Erledigt |
| `organization.member_unblocked`   | Konto        | 🟢 Erledigt |
| `organization.member_removed`     | Konto        | 🟢 Erledigt |
| `organization.domain`             | Organisation | 🟢 Erledigt |
| `organization.domain_cleared`     | Organisation | 🟢 Erledigt |
| `organization.domain_auto_join`   | Organisation | 🟢 Erledigt |
| `organization.tenant`             | Organisation | 🟢 Erledigt |
| `organization.deleted`            | Organisation | 🟢 Erledigt |
| `organization.restored`           | Organisation | 🟢 Erledigt |
| `system.dump`                     | –            | 🟢 Erledigt |
| `system.restore`                  | –            | 🟢 Erledigt |
| `system.backup`                   | –            | 🟢 Erledigt |
| `system.backup.deleted`           | –            | 🟢 Erledigt |
| `system.update.requested`         | –            | 🟢 Erledigt |
| `audit.cleaned`                   | –            | 🟢 Erledigt |
| `sync.peer.created`               | –            | 🟢 Erledigt |
| `sync.peer.deleted`               | –            | 🟢 Erledigt |
| `sync.pulled`                     | –            | 🟢 Erledigt |
| `sync.synchronized`               | –            | 🟢 Erledigt |

### 12.2 Nicht ins Sicherheitsprotokoll

| Schlüssel                         | Nachweis bleibt                                | Status      |
| --------------------------------- | ---------------------------------------------- | ----------- |
| `account.registered`              | Konto: Zeitpunkt der Registrierung             | 🟢 Erledigt |
| `account.verified`                | Konto: Zeitpunkt der Bestätigung der Adresse   | 🟢 Erledigt |
| `account.notices_reset`           | Konto: Hinweise (nur Anzeige)                  | 🟢 Erledigt |
| `news.answered`                   | Konto: Einwilligung Neuigkeiten                | 🟢 Erledigt |
| `privacy.acknowledged`            | Konto: Version und Zeitpunkt der Kenntnisnahme | 🟢 Erledigt |
| `organization.created`            | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `organization.renamed`            | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `organization.display`            | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `organization.invited`            | Einladung (organization_invitations)           | 🟢 Erledigt |
| `organization.invitations`        | Einladung (organization_invitations)           | 🟢 Erledigt |
| `organization.invitation_revoked` | Einladung (organization_invitations)           | 🟢 Erledigt |
| `organization.invited_by_tenant`  | Einladung (organization_invitations)           | 🟢 Erledigt |
| `organization.joined`             | Mitgliedschaft (organization_members)          | 🟢 Erledigt |
| `organization.declined`           | Einladung (organization_invitations)           | 🟢 Erledigt |
| `organization.left`               | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `organization.proposal_confirmed` | Vorschlag (proposal_events)                    | 🟢 Erledigt |
| `organization.proposal_rejected`  | Vorschlag (proposal_events)                    | 🟢 Erledigt |
| `organization.personal_approved`  | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `organization.personal_rejected`  | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `settings.changed`                | Änderungsverlauf (data_changes)                | 🟢 Erledigt |
| `system.testmail`                 | Mail-Protokoll (mail_log)                      | 🟢 Erledigt |
| `system.mail_retry`               | Mail-Protokoll (mail_log)                      | 🟢 Erledigt |
| `system.mail_forget`              | Mail-Protokoll (mail_log)                      | 🟢 Erledigt |
| `abgleich.run`                    | Ablaufprotokoll des Abgleichs                  | 🟢 Erledigt |

## 13. Schritt 6 – Befunde

| Nr. | Befund                                                                                                                                                                                                                                                                                                          | Status      |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| S1  | Neue Einträge erscheinen seit EduKSX-Core #329 im Verlauf des Kontos (eigene Seite und Administration) über die Auskunft des Core, ohne Gegenseite; die Datenauskunft liest `security_events` direkt (Auflage 36) (Lesen ohne Organisation); bis dahin zeigen diese Seiten nur den Altbestand aus `user_audit`. | 🟢 Erledigt |
| S2  | Löschkette: `account.deleted` behält in `user_audit` die Konto-ID (`Audit::KEEP_TARGET`). Im Sicherheitsprotokoll des Core leert `SecurityLog::forget()` auch dieses Ziel. Der Nachweis gelöschter Konten nach einer Wiederherstellung kommt mit #741 aus dem Löschregister des Core.                           | 🟢 Erledigt |
| S3  | Serverbefehl: Bezeichnung «Serverbefehl: <Grund>» wird zu Auslöser `console` in den Angaben und Grund als Begründung (`reason`, vom Core maskiert).                                                                                                                                                             | 🟢 Erledigt |
| S4  | Einstellungen (`settings.changed`) stehen nicht mehr im Protokoll; die Seite der Einstellungen zeigt den Änderungsverlauf (`data_changes`) und den Altbestand.                                                                                                                                                  | 🟢 Erledigt |
