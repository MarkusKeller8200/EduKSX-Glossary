# Plan: Sicherheitsprotokoll aus Core übernehmen (#700)

**Stand:** 18.12.2026. Plan für den Wechsel vom eigenen Protokoll `user_audit` auf `Security\SecurityLog` aus
`eduksx/core`. Nichts ist umgestellt. Grundlage: Glossary auf Stand `main`, EduKSX-Core 0.8.0 und
`docs/KONZEPT-ROLLEN.md` Version 1.14 (Abschnitt «Sicherheitsprotokoll», E33, E40, E47). Gehört zu
[PLAN-CORE-UEBERNAHME-2026-12.md](PLAN-CORE-UEBERNAHME-2026-12.md), Baustein 11, und hängt mit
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
| Was Core nicht kennt | Ziel und Ergebnis als Felder, Bezeichnung des Akteurs bei Serverbefehlen, Lesen mit Filter, Fristen je Kategorie, Auskunft. Einzelheiten in Abschnitt 3                                                                                   | Offen       |
| Servicekonten        | Die Tabelle `service_account_audit` dient demselben Zweck. Für sie gilt dieser Plan gleich: Ereignisse (Ausstellen, Wechsel, Sperren, Zugriffe nach E47), Altbestand, Frist, Auskunft und Vergessen. Die Umstellung selbst läuft mit #697 | Offen       |
| Tabelle in Core      | Core lädt keine Migration von selbst. `security_events` entsteht erst mit `vendor:publish --tag=eduksx-security-migrations`                                                                                                               | 🟢 Erledigt |

## 2. Felder im Vergleich

| Glossary `user_audit`                    | Core `security_events`                                | Folge                                                            | Status |
| ---------------------------------------- | ----------------------------------------------------- | ---------------------------------------------------------------- | ------ |
| `event_id`                               | `event_id`                                            | gleich                                                           | Offen  |
| `created_at`                             | `occurred_at`                                         | gleich                                                           | Offen  |
| `actor_id`                               | `actor_id`, dazu `actor_ref` (Pseudonym in der Kette) | gleich; `forget()` leert `actor_id`                              | Offen  |
| `actor_label` («Löschfrist», «Abgleich») | fehlt, nur `actor_type`                               | Serverbefehle über `actor_type` und einen Schlüssel in `details` | Offen  |
| `target_user_id`, `target_role_id`       | fehlt                                                 | braucht Core (K1)                                                | Offen  |
| `result`                                 | fehlt                                                 | braucht Core (K2)                                                | Offen  |
| `old_values`, `new_values`               | `details` (maskiert, nur Referenzen und Kennzahlen)   | Inhalte fallen weg, siehe Abschnitt 5                            | Offen  |
| `new_values.reason`                      | `reason` (500 Zeichen, maskiert)                      | feste Begründungsschlüssel statt Fehlermeldungen                 | Offen  |
| fehlt                                    | `organization_id`, `request_id`                       | Organisation wandert aus dem Detail in das Feld                  | Offen  |
| Sperre im Modell gegen Ändern            | Kette mit täglicher Prüfung                           | stärker als heute                                                | Offen  |

## 3. Was Core dafür braucht (EduKSX-Core #188)

Das Glossary baut nichts davon selbst nach. Die Punkte stehen im Core-Issue; umgesetzt wird dort nach Freigabe.

| Nr. | Punkt                     | Vorschlag                                                                                                                                                                              | Status |
| --- | ------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| K1  | Ziel                      | eigene Felder `target_type` und `target_id` (in der Kette), damit Anzeige, Auskunft und `forget()` das Ziel finden, ohne `details` zu durchsuchen                                      | Offen  |
| K2  | Ergebnis                  | eigenes Feld `result` mit `ok`, `denied`, `failed` (das Konzept nennt «Ergebnis» als Pflichtangabe)                                                                                    | Offen  |
| K3  | Lesen                     | Abfrage mit Filter (Zeitraum, Aktion, Akteur, Ziel, Organisation) und Blättern, gebunden an `access.audit.read`; die Oberfläche kommt mit der gemeinsamen Rechteverwaltung (Etappe 10) | Offen  |
| K4  | Fristen je Kategorie      | `prune()` kennt eine einzige Frist. E40 verlangt 12 Monate und 5 Jahre je Kategorie, dazu einen Halt bei laufendem Vorfall oder Auskunftsgesuch                                        | Offen  |
| K5  | Vergessen auch als Ziel   | `forget()` leert heute nur `actor_id`. Mit K1 muss auch der Bezug als Ziel entfernbar sein, ohne die Kette zu brechen (Pseudonym wie beim Akteur)                                      | Offen  |
| K6  | Auskunft                  | Lesefunktion «Einträge zu dieser Person» für die Datenauskunft des Moduls                                                                                                              | Offen  |
| K7  | Akteur bei Serverbefehlen | feste Werte für `actor_type` (Person, Servicekonto, System) und ein Schlüssel für den Auslöser (z. B. `retention`, `sync`)                                                             | Offen  |
| K8  | Nachweis der Löschung     | E40: Core vermerkt die Löschung als Zählung ohne Personendaten. Fehlt in 0.8.0                                                                                                         | Offen  |

## 4. Ereignisse zuordnen

Das Konzept (E33) verlangt im Sicherheitsprotokoll Ablehnungen, privilegierte Vorgänge, Exporte, alle Vorgänge der
Rechteverwaltung, Servicekonten und technische Sicherheit, aber kein Verhaltensprotokoll. Die heutigen Schlüssel
erfüllen das Namensmuster von Core schon.

| Gruppe heute                   | Beispiele                                                                                                                                              | Vorschlag                                                                                                          | Kategorie nach E40     | Status |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------ | ---------------------- | ------ |
| Rollen                         | `role.assigned`, `role.revoked`, `role.permissions`, `role.request_*`                                                                                  | ins Sicherheitsprotokoll; Namen nach den Rechten `access.*`, sobald #682 umgestellt ist                            | Rollenverwaltung       | Offen  |
| Konto: Sicherheit              | `account.blocked`, `account.password_reset`, `account.email_changed`, `account.deleted`, `account.data_exported`                                       | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | Offen  |
| Zweiter Faktor, Anmeldedienste | `mfa.*`, `identity.linked`                                                                                                                             | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | Offen  |
| Organisation: Rechte           | `organization.admin_granted`, `.admin_revoked`, `.member_blocked`                                                                                      | ins Sicherheitsprotokoll, mit `organization_id`                                                                    | Rollenverwaltung       | Offen  |
| Organisation: Fachliches       | `organization.renamed`, `.display`, `.proposal_confirmed`                                                                                              | nicht ins Sicherheitsprotokoll; steht schon im Änderungsverlauf `data_changes`                                     | –                      | Offen  |
| System                         | `system.dump`, `system.restore`, `system.update.requested`                                                                                             | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | Offen  |
| Einstellungen                  | `settings.changed`                                                                                                                                     | nur noch im Änderungsverlauf (Core schreibt ihn schon); beendet die doppelte Protokollierung                       | –                      | Offen  |
| Abgleich                       | `sync.peer.created`, `sync.pulled`, `abgleich.run`                                                                                                     | Gegenstellen ins Sicherheitsprotokoll; Läufe bleiben im Ablaufprotokoll des Abgleichs                              | Sicherheitsereignisse  | Offen  |
| Ohne Sicherheitsbezug          | `news.answered`, `privacy.acknowledged`, `account.notices_reset`                                                                                       | nicht ins Sicherheitsprotokoll. Die Kenntnisnahme der Datenschutzhinweise bleibt als Datum beim Konto              | –                      | Offen  |
| Konto: gewöhnliche Vorgänge    | `account.registered`, `account.verified`, `organization.invited`, `organization.joined`                                                                | nicht ins Sicherheitsprotokoll (sonst Verhaltensprotokoll); Nachweis bleibt beim Konto bzw. bei der Mitgliedschaft | –                      | Offen  |
| Aufheben und Wiederherstellen  | `account.unblocked`, `account.deletion_restored`, `mfa.reset`, `mfa.recovery_used`, `organization.restored`, `system.backup`, Abzüge über den Abgleich | ins Sicherheitsprotokoll                                                                                           | Sicherheitsereignisse  | Offen  |
| Zu klären                      | fehlgeschlagene Anmeldungen, Sperren nach Fehlversuchen                                                                                                | heute ohne Eintrag; das Konzept nennt «Sperren, fehlgeschlagene Prüfungen». Klären mit #699 (Anmeldung)            | Sicherheitsereignisse  | Offen  |
| Neu                            | abgelehnte Zugriffe auf privilegierte Rechte                                                                                                           | kommt mit der Rechte-Matrix (#682) aus Core                                                                        | Zugriffsentscheidungen | Offen  |

Die vollständige Liste aller Schlüssel mit Zuordnung entsteht als erster Schritt der Umsetzung, als Test, der jeden
Schlüssel genau einer Zeile zuordnet. Sie wird vor Schritt 6 vorgelegt. Für jeden Schlüssel, der nicht ins
Sicherheitsprotokoll geht, nennt sie, wo der Nachweis bleibt. Die Kenntnisnahme der Datenschutzhinweise entfällt im
Protokoll erst, wenn Version und Zeitpunkt beim Konto stehen.

## 5. Personendaten in den Einträgen

| Nr. | Befund heute                                                                                                                                          | Vorgabe für das neue Protokoll                                                                                                                                                           | Status |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| P1  | `account.email_changed` speichert die alte und die neue E-Mail-Adresse im Detail. Das Verzeichnis sagt, personenbezogene Werte würden nie gespeichert | keine Adressen; nur «geändert». Für den Altbestand siehe P6                                                                                                                              | Offen  |
| P2  | `reason` enthält bei Ablehnungen und Fehlern die Meldung der Ausnahme, die Namen enthalten kann                                                       | feste Begründungsschlüssel (z. B. `own_role`, `last_admin`); Freitext nur, wo eine Person einen Grund eingibt                                                                            | Offen  |
| P3  | Organisationen stehen mit Namen und Domain im Detail                                                                                                  | `organization_id` im Feld, kein Name                                                                                                                                                     | Offen  |
| P4  | `settings.changed` speichert alte und neue Werte                                                                                                      | entfällt im Sicherheitsprotokoll (Abschnitt 4)                                                                                                                                           | Offen  |
| P5  | Beim Löschen eines Kontos bleibt `user_audit` unverändert. Das Verzeichnis sagt, der Bezug werde entfernt                                             | `SecurityLog::forget()` beim Löschen des Kontos, als Akteur und als Ziel (K5)                                                                                                            | Offen  |
| P6  | P1 und P5 betreffen den laufenden Betrieb, nicht erst die Umstellung                                                                                  | eigenes Issue als Fehler, sofort und unabhängig von Core: Adressen nicht mehr schreiben, bestehende entfernen (als Zählung vermerkt), Bezug beim Löschen leeren, Verzeichnis berichtigen | Offen  |
| P8  | Nach dem Vergessen bleibt in Core ein Pseudonym in der Kette, und das Löschregister kennt die Kennung des Kontos                                      | festlegen, was rückführbar bleibt, durch wen und wie lange; Halt bei laufendem Vorfall oder Gesuch auch für das Vergessen. Die Rechtsfrage «Löschantrag gegen Halt» ist zu prüfen        | Offen  |
| P7  | Core maskiert `details` und `reason` nach Mustern                                                                                                     | Maskierung ist das Netz, nicht die Regel: Das Glossary übergibt von sich aus nur Referenzen                                                                                              | Offen  |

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

| Punkt                 | Befund                                                                                                                                   | Vorschlag                                                                                                                                                                                                                                                                            | Status |
| --------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------ |
| Leserecht             | Heute sieht das Protokoll eines Kontos, wer `manage-users` hat. Das Konzept trennt `access.audit.read` von den Rechten der Vergabe (E47) | Mit #682 ein eigenes Leserecht, das auch für den Altbestand gilt. Welche Rolle es erhält, ist offen (nie zusammen mit der Vergabe). Lesen und Export des Protokolls werden selbst protokolliert. Die Benutzerverwaltung sieht im Konto nur noch den Verlauf der Rollen dieses Kontos | Offen  |
| Oberfläche            | Das Konzept sieht eine gemeinsame Oberfläche vor (Etappe 10, E55)                                                                        | Keine neue Protokollseite im Glossary. Die heutigen Ausschnitte lesen bis dahin über K3                                                                                                                                                                                              | Offen  |
| Seite «Einstellungen» | zeigt die letzten 50 Änderungen aus `user_audit`                                                                                         | liest künftig aus dem Änderungsverlauf                                                                                                                                                                                                                                               | Offen  |
| Auskunft              | `PersonalData` findet Tabellen über die Spaltennamen                                                                                     | `security_events` aufnehmen, als Akteur und als Ziel (K1, K6); handelnde Dritte nur als Funktion; Test `MeineDatenTest` erweitern                                                                                                                                                    | Offen  |

## 9. Tabelle `role_requests`

| Punkt         | Befund                                                                                                                           | Vorgabe                                                                                                                               | Status |
| ------------- | -------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| Gleicher Name | Glossary: Bewerbung als Moderator:in (fortlaufende Nummer, 24 Monate). Core: Vier-Augen-Vergabe (UUID, andere Spalten, 365 Tage) | Die Core-Migration (`eduksx-role-request-migrations`) im Glossary nie veröffentlichen                                                 | Offen  |
| Schutz heute  | Core veröffentlicht nur auf Befehl und überspringt eine bestehende Tabelle. Die Stufe ist ohne `eduksx.role_requests.roles` aus  | Test im Glossary: Die Konfiguration bleibt leer, und unter `database/migrations` liegt keine Core-Migration zu `role_requests`        | Offen  |
| Später        | Mit der Rechte-Matrix (#682) braucht das Glossary die Vier-Augen-Vergabe von Core                                                | Vorher die eigene Tabelle umbenennen (z. B. `moderation_applications`), abwärtskompatibel über zwei Versionen. Eigenes Issue bei #682 | Offen  |

## 10. Reihenfolge

| Schritt | Inhalt                                                                                                                | Voraussetzung                           | Status  |
| ------- | --------------------------------------------------------------------------------------------------------------------- | --------------------------------------- | ------- |
| 1       | Plan (dieses Dokument) und Prüfung durch den `privacy-reviewer`                                                       | –                                       | Im Test |
| 2       | P6 beheben: keine Adressen im Protokoll, Bezug beim Löschen des Kontos leeren                                         | Freigabe des Issues                     | Offen   |
| 3       | Entscheid Fristen (Abschnitt 7); Altbestand ist entschieden (Variante A)                                              | Kachel; Fristen über EduKSX-Architektur | Offen   |
| 4       | Core ergänzt K1 bis K8                                                                                                | EduKSX-Core #188                        | Offen   |
| 5       | Test, der jeden heutigen Schlüssel einer Zeile aus Abschnitt 4 zuordnet; Schutztest zu `role_requests` (Abschnitt 12) | –                                       | Im Test |
| 6       | `security_events` anlegen, `Audit::log()` schreibt nach Core, `user_audit` nur noch lesen                             | Core-Release mit Schritt 4              | Im Test |
| 7       | Anzeige, Auskunft, Löschen des Kontos und Löschfristen umstellen; Dokumente nachführen                                | Schritt 6                               | Im Test |
| 8       | Prüfung der Umsetzung durch den `privacy-reviewer`                                                                    | Schritt 7                               | Offen   |
| 9       | `user_audit` entfernen                                                                                                | letzter Alteintrag abgelaufen           | Offen   |

## 11. Datenschutzprüfung

Urteil vom 18.12.2026: unbedenklich mit Auflagen (Nr. 1 bis 10). Urteil und Auflagen des `privacy-reviewer` stehen im Register [DATENSCHUTZ-AUFLAGEN.md](DATENSCHUTZ-AUFLAGEN.md).

## 12. Zuordnung der Schlüssel (Schritt 5, #736)

Stand 18.12.2026. Die Zuordnung steht im Code (`App\Access\SecurityEvents`), ein Test hält fest, dass jeder Schlüssel im Code genau einer Zeile zugeordnet ist. Die Liste ist freigegeben (Kachel 18.12.2026); seit Schritt 6 schreibt `SecurityEvents::record()` ins Sicherheitsprotokoll des Core, `user_audit` wird nur noch gelesen.

### 12.1 Ins Sicherheitsprotokoll

| Schlüssel                         | Ziel         | Status |
| --------------------------------- | ------------ | ------ |
| `account.created`                 | Konto        | Offen  |
| `account.blocked`                 | Konto        | Offen  |
| `account.unblocked`               | Konto        | Offen  |
| `account.deleted`                 | Konto        | Offen  |
| `account.deletion_scheduled`      | Konto        | Offen  |
| `account.deletion_restored`       | Konto        | Offen  |
| `account.delete_requested`        | Konto        | Offen  |
| `account.processing_restricted`   | Konto        | Offen  |
| `account.processing_unrestricted` | Konto        | Offen  |
| `account.password`                | Konto        | Offen  |
| `account.password_reset`          | Konto        | Offen  |
| `password.reset_sent`             | Konto        | Offen  |
| `account.email_change_requested`  | Konto        | Offen  |
| `account.email_changed`           | Konto        | Offen  |
| `account.data_exported`           | Konto        | Offen  |
| `mfa.enabled`                     | Konto        | Offen  |
| `mfa.recovery_codes`              | Konto        | Offen  |
| `mfa.recovery_used`               | Konto        | Offen  |
| `mfa.reset_requested`             | Konto        | Offen  |
| `mfa.reset`                       | Konto        | Offen  |
| `identity.linked`                 | Konto        | Offen  |
| `identity.unlinked`               | Konto        | Offen  |
| `role.assigned`                   | Konto        | Offen  |
| `role.revoked`                    | Konto        | Offen  |
| `role.permissions`                | Rolle        | Offen  |
| `role.created`                    | Rolle        | Offen  |
| `role.requested`                  | Konto        | Offen  |
| `role.request_withdrawn`          | Konto        | Offen  |
| `role.request_accepted`           | Konto        | Offen  |
| `role.request_rejected`           | Konto        | Offen  |
| `organization.admin_granted`      | Konto        | Offen  |
| `organization.admin_revoked`      | Konto        | Offen  |
| `organization.member_blocked`     | Konto        | Offen  |
| `organization.member_unblocked`   | Konto        | Offen  |
| `organization.member_removed`     | Konto        | Offen  |
| `organization.domain`             | Organisation | Offen  |
| `organization.domain_cleared`     | Organisation | Offen  |
| `organization.domain_auto_join`   | Organisation | Offen  |
| `organization.tenant`             | Organisation | Offen  |
| `organization.deleted`            | Organisation | Offen  |
| `organization.restored`           | Organisation | Offen  |
| `system.dump`                     | –            | Offen  |
| `system.restore`                  | –            | Offen  |
| `system.backup`                   | –            | Offen  |
| `system.backup.deleted`           | –            | Offen  |
| `system.update.requested`         | –            | Offen  |
| `audit.cleaned`                   | –            | Offen  |
| `sync.peer.created`               | –            | Offen  |
| `sync.peer.deleted`               | –            | Offen  |
| `sync.pulled`                     | –            | Offen  |
| `sync.synchronized`               | –            | Offen  |

### 12.2 Nicht ins Sicherheitsprotokoll

| Schlüssel                         | Nachweis bleibt                                | Status |
| --------------------------------- | ---------------------------------------------- | ------ |
| `account.registered`              | Konto: Zeitpunkt der Registrierung             | Offen  |
| `account.verified`                | Konto: Zeitpunkt der Bestätigung der Adresse   | Offen  |
| `account.notices_reset`           | Konto: Hinweise (nur Anzeige)                  | Offen  |
| `news.answered`                   | Konto: Einwilligung Neuigkeiten                | Offen  |
| `privacy.acknowledged`            | Konto: Version und Zeitpunkt der Kenntnisnahme | Offen  |
| `organization.created`            | Änderungsverlauf (data_changes)                | Offen  |
| `organization.renamed`            | Änderungsverlauf (data_changes)                | Offen  |
| `organization.display`            | Änderungsverlauf (data_changes)                | Offen  |
| `organization.invited`            | Einladung (organization_invitations)           | Offen  |
| `organization.invitations`        | Einladung (organization_invitations)           | Offen  |
| `organization.invitation_revoked` | Einladung (organization_invitations)           | Offen  |
| `organization.invited_by_tenant`  | Einladung (organization_invitations)           | Offen  |
| `organization.joined`             | Mitgliedschaft (organization_members)          | Offen  |
| `organization.declined`           | Einladung (organization_invitations)           | Offen  |
| `organization.left`               | Änderungsverlauf (data_changes)                | Offen  |
| `organization.proposal_confirmed` | Vorschlag (proposal_events)                    | Offen  |
| `organization.proposal_rejected`  | Vorschlag (proposal_events)                    | Offen  |
| `organization.personal_approved`  | Änderungsverlauf (data_changes)                | Offen  |
| `organization.personal_rejected`  | Änderungsverlauf (data_changes)                | Offen  |
| `settings.changed`                | Änderungsverlauf (data_changes)                | Offen  |
| `system.testmail`                 | Mail-Protokoll (mail_log)                      | Offen  |
| `system.mail_retry`               | Mail-Protokoll (mail_log)                      | Offen  |
| `system.mail_forget`              | Mail-Protokoll (mail_log)                      | Offen  |
| `abgleich.run`                    | Ablaufprotokoll des Abgleichs                  | Offen  |

## 13. Schritt 6 – Befunde

| Nr. | Befund                                                                                                                                                                                                                                                                                                          | Status  |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| S1  | Neue Einträge erscheinen seit EduKSX-Core #329 im Verlauf des Kontos (eigene Seite und Administration) über die Auskunft des Core, ohne Gegenseite; die Datenauskunft liest `security_events` direkt (Auflage 36) (Lesen ohne Organisation); bis dahin zeigen diese Seiten nur den Altbestand aus `user_audit`. | Im Test |
| S2  | Löschkette: `account.deleted` behält in `user_audit` die Konto-ID (`Audit::KEEP_TARGET`). Im Sicherheitsprotokoll des Core leert `SecurityLog::forget()` auch dieses Ziel. Der Nachweis gelöschter Konten nach einer Wiederherstellung kommt mit #741 aus dem Löschregister des Core.                           | Offen   |
| S3  | Serverbefehl: Bezeichnung «Serverbefehl: <Grund>» wird zu Auslöser `console` in den Angaben und Grund als Begründung (`reason`, vom Core maskiert).                                                                                                                                                             | Im Test |
| S4  | Einstellungen (`settings.changed`) stehen nicht mehr im Protokoll; die Seite der Einstellungen zeigt den Änderungsverlauf (`data_changes`) und den Altbestand.                                                                                                                                                  | Im Test |
