# Plan: Rechte über die Rechte-Matrix aus Core (#682)

**Stand:** 18.12.2026 (Abschnitt 6 zu #716 ergänzt). Schritt 1 aus #682: die heutigen Rechte (Gates) des Glossary dem Berechtigungsmanifest aus
`eduksx/core` zuordnen. Nichts ist umgestellt. Die Zuordnung ist ein Vorschlag und wird vor der Umsetzung geprüft.
Grundlage: EduKSX-Core `docs/KONZEPT-ROLLEN.md` Version 1.6 (Abschnitt 6: Version 1.14) und `src/Access` auf Stand 0.8.0. Gehört zu
[PLAN-681-CORE-UEBERNAHME-2026-12.md](plan/PLAN-681-CORE-UEBERNAHME-2026-12.md), Baustein 12.

**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

## 1. Ausgangslage

| Punkt                | Befund                                                                                                                                                                                                                                         | Status      |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| Bezug von Core       | `eduksx/core` `^0.8.0` von Packagist (#709). Am Inhalt ändert das nichts: 0.8.0 ist weiterhin die letzte Version                                                                                                                               | 🟢 Erledigt |
| Rechte im Glossary   | 14 Rechte in `App\Access\Permission`, je Recht ein Gate, dazu das abgeleitete Gate `administration.access` (bis 0.22 `administer`, #723) (`AppServiceProvider`)                                                                                | 🟢 Erledigt |
| Rollen im Glossary   | sechs Rollen in der Datenbank (`roles`, `role_permissions`, `user_roles`), in der Administration anpassbar; Änderungen nur über `RoleManager`                                                                                                  | 🟢 Erledigt |
| Matrix in Core 0.8.0 | `Access\Abilities` und `AbilityMatrix` (`@experimental`): Rollen fest in `config/eduksx.php`, Pflichtrollen `reader`, `editor`, `admin`, keine Zuweisungen, keine anpassbare Zuordnung                                                         | 🟢 Erledigt |
| Zielmodell           | Manifest Version 2 (`access.schema`, `access.mode`, Rechte mit Eigenschaften, freie Modulrollen). Kommt mit EduKSX-Core #148 (Etappe 2a); lokale Zuweisungen mit #156 (2b), anpassbare Zuordnung und Audit mit #157 (2c). Alle drei sind offen | 🟢 Erledigt |
| Folgerung            | Eine Umstellung auf die Matrix von 0.8.0 würde die anpassbaren Rollen verlieren und müsste nach Etappe 2a erneut angefasst werden. #682 wartet deshalb auf die Etappen 2a bis 2c                                                               | 🟢 Erledigt |

## 2. Rechte zuordnen

Neue Schlüssel nach dem Schema `<ressource>.<aktion>` (Kleinbuchstaben, Ziffern, `_`). `scope_action` ist der
OAuth-Scope nach API C2. Schutzklasse wie heute. «2. Faktor» zeigt, ob das Recht heute den zweiten Faktor verlangt;
im Manifest wird daraus `step_up`. Kategorie nach E34.

| Nr. | Heute                                | Bezeichnung                                      | Schlüssel neu (Vorschlag)                                               | `scope_action` | Schutzklasse | 2. Faktor | Kategorie  | Status  |
| --- | ------------------------------------ | ------------------------------------------------ | ----------------------------------------------------------------------- | -------------- | ------------ | --------- | ---------- | ------- |
| 1   | `propose`                            | Vorschläge einreichen                            | `proposals.create`                                                      | write          | normal       | nein      | functional | Im Test |
| 2   | `export`                             | Exportieren (Excel, CSV, PDF)                    | `terms.export`                                                          | read           | normal       | nein      | functional | Im Test |
| 3   | `personal-display`                   | Persönliche Darstellung                          | `display.update`                                                        | write          | normal       | nein      | functional | Im Test |
| 4   | `create-organization`                | Organisation gründen                             | `organizations.create`                                                  | write          | normal       | nein      | functional | Im Test |
| 5   | `moderate`                           | Vorschläge prüfen                                | `proposals.review`                                                      | write          | normal       | ja        | functional | Im Test |
| 6   | `edit-terms`                         | Begriffe bearbeiten (Entwurf)                    | `terms.update`                                                          | write          | normal       | ja        | functional | Im Test |
| 7   | `publish`                            | Veröffentlichen und zurückziehen                 | `terms.publish`                                                         | write          | privileged   | ja        | functional | Im Test |
| 8   | `edit-official`                      | Offizielle Felder ändern                         | `terms.update_official`                                                 | write          | privileged   | ja        | functional | Im Test |
| 9   | `manage-users`                       | Benutzer und Rollen verwalten                    | `users.manage`, für Rollen die Rechte `access.*` des Core               | admin          | privileged   | ja        | access     | Im Test |
| 10  | `import`                             | Excel-Import                                     | `terms.import`                                                          | write          | privileged   | ja        | functional | Im Test |
| 11  | `lists`                              | Listen (Kategorien, Herkunft) pflegen            | `lists.update`                                                          | write          | privileged   | ja        | functional | Im Test |
| 12  | `service-tokens`                     | Servicekonten und Token verwalten                | `service_accounts.manage`                                               | admin          | privileged   | ja        | technical  | Im Test |
| 13  | `settings`                           | Allgemeine Einstellungen                         | `settings.update`                                                       | admin          | system       | ja        | technical  | Im Test |
| 14  | `system`                             | System und Sicherheit                            | `system.manage`                                                         | admin          | system       | ja        | technical  | Im Test |
| 15  | `administration.access` (abgeleitet) | Zugang zum Bereich `/admin`                      | kein eigenes Recht: gilt, sobald die Person ein Recht mit `step_up` hat | –              | –            | –         | –          | Im Test |
| 16  | `system.develop`                     | Entwicklermodus (nur dev und test)               | `system.develop`                                                        | read           | system       | ja        | technical  | Im Test |
| 17  | `logs.read_persons`                  | Personen in Protokollen der Administration sehen | `logs.read_persons`                                                     | read           | system       | ja        | technical  | Im Test |

Recht 15 gilt nicht mit Recht 16 oder 17 allein. Recht 17 (#766) hat die eigene Modulrolle `log_reader`, im Manifest wie Recht 16 `privileged`.
Seit #961 enthält sie dazu `mail_recipients.read` aus dem Core (Status: Im Test).

Recht 16 (#884) heisst wie in EduKSX-Architektur KONZEPT-ROLLEN §4. Im Rollenmodell des Core hat es seit #901 die eigene
Modulrolle `developer` («Entwicklung»), ohne Betriebsrolle (entschieden am 25.12.2026, Status: Im Test). Die Rolle enthält nur
dieses Recht und öffnet die Administration nicht. Im Manifest steht es als `privileged`, weil der Core Rechte der Schutzklasse
`system` in keiner Modulrolle zulässt. EduKSX-Ident muss das neue Manifest genehmigen, bevor es die Rolle vergeben kann. Ausnahme bei der Bestätigung: Der Entwicklermodus verlangt den zweiten Faktor, aber keine frische
Bestätigung vor dem Einschalten, weil er keine Daten zeigt und nichts sendet.

## 3. Rollen zuordnen

Stand der Rechte je Rolle nach der Anfangsmigration. Instanzen können die Rollen seither angepasst haben; die Umstellung
liest deshalb den Stand der Datenbank, nicht diese Tabelle.

| Rolle heute                     | Rechte heute (Nr. aus Abschnitt 2) | Im Zielmodell (Vorschlag)                                                                                 | Status  |
| ------------------------------- | ---------------------------------- | --------------------------------------------------------------------------------------------------------- | ------- |
| `guest` Gast                    | keine                              | Konto ohne Modulrolle. Nicht verwechseln mit dem Akteurstyp `guest` des Core (Zugang ohne Konto)          | Im Test |
| `user` Benutzer                 | 1 bis 4                            | Modulrolle `user`, Rolle neuer Konten                                                                     | Im Test |
| `org-admin` Organisations-Admin | 1 bis 4, 12                        | `user` und eine Modulrolle für Servicekonten, zugewiesen je Organisation (Geltungsbereich `organization`) | Im Test |
| `moderator` Moderator           | 1 bis 6                            | Modulrolle `moderator`                                                                                    | Im Test |
| `admin` Admin                   | 1 bis 12                           | aufgeteilt: Fachrechte (1 bis 8, 10, 11), Rechteverwaltung (9) und Technik (12) als getrennte Modulrollen | Im Test |
| `developer` Developer           | alle, fest im Code                 | Super-Admin des Moduls (dritter Parameter von `registerGates`) bzw. Plattformrolle nach E41               | Im Test |

## 4. Lücken und Unterschiede

| Nr. | Punkt                                                                                                                                              | Bedeutung für die Umstellung                                                                                                                                                 | Status      |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| L1  | Rollen sind im Glossary in der Datenbank anpassbar, in Core 0.8.0 fest in der Konfiguration                                                        | braucht EduKSX-Core #156 und #157                                                                                                                                            | 🟢 Erledigt |
| L2  | Das Konzept weist Modulrollen ab, die Rechteverwaltung oder Technik mit Fachrechten mischen                                                        | `admin` und `org-admin` müssen aufgeteilt werden. Das Testkriterium «jede Rolle hat dieselben Rechte wie vorher» gilt dann je Person (effektive Rechte), nicht je Rollenname | Im Test     |
| L3  | Zweiter Faktor: heute für alle Rechte ausser den vier Grundrechten, auch für `moderate` und `edit-terms` (Schutzklasse normal)                     | `step_up` je Recht setzen wie in Abschnitt 2, sonst verlieren Moderator:innen den zweiten Faktor                                                                             | Im Test     |
| L4  | Jedes Gate prüft heute zusätzlich, ob das Konto aktiv ist                                                                                          | bleibt im Glossary oder geht in die Sperren der Etappe 2b; darf nicht wegfallen                                                                                              | Im Test     |
| L5  | Neue Schlüssel ersetzen die 14 alten                                                                                                               | Migration von `role_permissions.permission`, rund 180 Fundstellen in PHP, Routen und Oberfläche (grob gezählt), Zuordnung der Scopes der Servicekonten (`ServiceScopes`)     | Offen       |
| L6  | Regeln des `RoleManager` (niemand erhöht eigene Rechte, Vergabe nur innerhalb der eigenen Grenze, letzter Developer und letzte Verwaltung bleiben) | Entsprechung in Core erst mit Etappe 2b; bis dahin gelten sie nur im Glossary. Vor der Umstellung je Regel ein Test                                                          | Im Test     |
| L7  | Der `RoleManager` schreibt jeden Versuch in `user_audit`                                                                                           | hängt an #700 und EduKSX-Core #188                                                                                                                                           | 🟢 Erledigt |
| L8  | Modus des Moduls: globale Redaktion (Plattform) und Organisations-Admin (Organisation)                                                             | voraussichtlich `hybrid`; Entscheid vor der Umsetzung                                                                                                                        | Im Test     |
| L9  | Tabelle `role_requests` gibt es in Core mit anderem Aufbau                                                                                         | Core-Migration dazu im Glossary nie veröffentlichen (siehe Plan zur Übernahme, Abschnitt 3)                                                                                  | 🟢 Erledigt |
| L10 | Das Rollenkonzept nennt für das Glossary keine eigene Etappe (Etappe 6 betrifft nur Registry)                                                      | #682 ist das Issue der Umstellung nach E32; die Reihenfolge gegenüber Registry ist offen                                                                                     | Im Test     |

## 5. Reihenfolge

| Schritt | Inhalt                                                                                 | Voraussetzung                                   | Status  |
| ------- | -------------------------------------------------------------------------------------- | ----------------------------------------------- | ------- |
| 1       | Rechte und Rollen zuordnen (dieses Dokument)                                           | –                                               | Im Test |
| 2       | Test, der die Rechte jeder Rolle vollständig festhält (`AccessTest`)                   | –                                               | Im Test |
| 3       | Zuordnung, Modus und Aufteilung von `admin` prüfen und entscheiden; `privacy-reviewer` | Manifest Version 2 liegt vor (EduKSX-Core #148) | Im Test |
| 4       | Manifest in `config/eduksx.php`, Gates aus Core, alte und neue Schlüssel nebeneinander | Core-Release mit #148                           | Im Test |
| 5       | Rollen und Zuweisungen aus der Datenbank übernehmen, Rollenverwaltung umstellen        | Core-Release mit #156 und #157                  | Im Test |
| 6       | Protokoll der Rechteänderungen umstellen                                               | #700, EduKSX-Core #188                          | Im Test |
| 7       | Alte Schlüssel und `App\Access\Permission` entfernen                                   | Schritte 4 bis 6 im Betrieb geprüft             | Offen   |

## 6. Schnitt der Rollen «Admin» und «Organisations-Admin» (#716)

**Entschieden am 18.12.2026 (Projektverantwortliche:r, Kachel zu #716):** drei getrennte Rollen wie in 6.2, Anzeige in
drei Gruppen (D1), keine Ausnahme vom Rollenkonzept. Umgesetzt wird mit #682. Grundlage: Rollenkonzept Version 1.14, Abschnitte
«Berechtigungsmanifest» (E21, E34) und «Administration» (E41, E47), Etappe 6b (Modus `hybrid`).

### 6.1 Was das Konzept vorgibt

| Nr. | Vorgabe                                                                                                                                                                 | Bedeutung für das Glossary                                                                                       | Status      |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- | ----------- |
| V1  | Keine Modulrolle mischt Fachrechte mit Rechten der Rechteverwaltung oder der Technik (E21). Core weist ein solches Manifest ab                                          | `admin` und `org-admin` können nicht bleiben, wie sie sind                                                       | Im Test     |
| V2  | Das Konzept kennt keinen Weg für eine Ausnahme. Vorgesehen ist: Wer zusätzlich fachlich arbeitet, erhält dafür eine eigene fachliche Rolle                              | Punkt 2 aus #716 (Ausnahme) wäre eine Änderung des Rollenkonzepts über EduKSX-Architektur. Nicht empfohlen       | 🟢 Erledigt |
| V3  | Eine Person darf mehrere Rollen tragen. Fest verboten ist nur Kontrolle zusammen mit Verwaltung (E47)                                                                   | Dieselbe Person kann Redaktion, Benutzerverwaltung und Servicekonten zugleich haben                              | Im Test     |
| V4  | Eine Modulrolle mischt nie Rechte der Plattform und einer Organisation (R45). Etappe 6b: globale Redaktion als Plattformrollen, Organisations-Admin in der Organisation | Die globalen Rollen und die Rolle der Organisation sind getrennte Rollen, auch wenn sie dasselbe Recht enthalten | Im Test     |
| V5  | Core prüft heute nur «fachlich gegen Technik oder Rechteverwaltung». Ob eine Rolle Technik und Rechteverwaltung bündeln darf, lässt das Konzept offen                   | Der Vorschlag trennt beides. Er gilt damit bei jeder Lesart                                                      | 🟢 Erledigt |

### 6.2 Vorschlag für den Schnitt

| Modulrolle neu                 | Schlüssel (Vorschlag) | Rechte (Nr. aus Abschnitt 2) | Kategorie  | Ebene        | Entsteht aus             | Im Test |
| ------------------------------ | --------------------- | ---------------------------- | ---------- | ------------ | ------------------------ | ------- |
| Benutzer                       | `user`                | 1 bis 4                      | functional | Plattform    | `user`, unverändert      | Im Test |
| Moderation                     | `moderator`           | 1 bis 6                      | functional | Plattform    | `moderator`, unverändert | Im Test |
| Redaktion                      | `editor`              | 1 bis 8, 10, 11              | functional | Plattform    | Fachrechte von `admin`   | Im Test |
| Benutzerverwaltung             | `user_manager`        | 9                            | access     | Plattform    | Recht 9 von `admin`      | Im Test |
| Servicekonten                  | `service_manager`     | 12                           | technical  | Plattform    | Recht 12 von `admin`     | Im Test |
| Servicekonten der Organisation | `org_service_manager` | 12, nur in der Organisation  | technical  | Organisation | Recht 12 von `org-admin` | Im Test |
| Entwicklung                    | `developer`           | 16                           | technical  | Plattform    | neu (#901)               | Im Test |
| Personen in Protokollen        | `log_reader`          | 17                           | technical  | Plattform    | neu (#766)               | Im Test |

Die bisherige Rolle `developer` bleibt ausserhalb der Modulrollen (Abschnitt 3) und wird nicht übernommen; die Modulrolle mit
demselben Schlüssel gibt nur den Entwicklermodus frei. Die Rechte 13 und 14 haben die Schutzklasse `system` und
stehen in keiner Modulrolle.

### 6.3 Übernahme der bestehenden Konten

| Nr. | Regel                                                                                                                                                                                                                                     | Status  |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| U1  | Die Übernahme liest den Stand der Datenbank, nicht die Tabelle in 6.2. Jede Rolle wird nach Kategorie zerlegt: Die Fachrechte bleiben in der Rolle, Rechteverwaltung und Technik gehen in je eine eigene Rolle                            | Im Test |
| U2  | Wer heute `admin` trägt, erhält `editor`, `user_manager` und `service_manager`                                                                                                                                                            | Im Test |
| U3  | Wer heute `org-admin` trägt, erhält `user` und `org_service_manager` in der eigenen Organisation. Die Aufgaben in der Organisation selbst (Mitglieder, Einladungen) hängen wie heute an der Mitgliedschaft                                | Im Test |
| U4  | Hat eine Instanz eine Rolle angepasst oder eine eigene angelegt, gilt U1 sinngemäss. Eine eigene Rolle mit gemischten Rechten wird in bis zu drei Rollen mit demselben Namen und einem Zusatz zerlegt                                     | Im Test |
| U5  | Test vor und nach der Übernahme: Für jedes Konto sind die wirksamen Rechte gleich (Menge der Rechte je Konto, bei Recht 12 zusätzlich je Organisation)                                                                                    | Im Test |
| U7  | Übernommene Plattformrollen erhalten ein Ablaufdatum bzw. den Termin der ersten Überprüfung (E41). Vor der Übernahme gibt es eine Vorschau ohne Änderung, danach einen Hinweis, welche Rollen zerlegt wurden                              | Im Test |
| U8  | Das Merkmal «Admin der Organisation» bleibt protokolliert und in der Übersicht der Rechte sichtbar. Welche Rolle das Leserecht auf das Protokoll erhält, ist offen; der Test U5 prüft, dass kein Konto Vergabe und Leserecht zugleich hat | Offen   |
| U6  | Die Übernahme wird protokolliert: je Konto ein Eintrag «Rollen umgestellt» ohne Inhalte, nur mit Rollenschlüsseln                                                                                                                         | Im Test |

### 6.4 Folgen für die Regeln der Vergabe

| Nr. | Punkt                                                                                                                                                          | Folge                                                                                                                                                                                                                                                      | Status  |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| F1  | Heute vergibt jemand nur Rollen, deren Rechte er selbst hat. Eine reine Benutzerverwaltung hätte keine Fachrechte und könnte die Redaktion nicht mehr vergeben | Die Regel wechselt auf das Modell von Core: Vergeben darf, wer das Recht dazu hat, nie an sich selbst, bei privilegierten Rollen mit zweiter Person. Erst wirksam, wenn die zweite Person umgesetzt ist (Etappe 2b); bis dahin gilt die heutige Begrenzung | Im Test |
| F2  | «Das letzte Konto mit Benutzerverwaltung bleibt»                                                                                                               | gilt neu für die Rolle `user_manager`                                                                                                                                                                                                                      | Im Test |
| F3  | Die globalen Rollen sind Plattformrollen (E41): Vergabe durch den Plattformbetrieb mit zweiter Person, höchstens 12 Monate, halbjährliche Überprüfung          | Für die Redaktion des Glossary ist das strenger als heute. Zu klären, ob E41 für die Redaktion ohne Abstriche gilt (Entscheid in EduKSX-Architektur). Für `user_manager` und `service_manager` gilt E41 ohne Abstriche                                     | Im Test |
| F4  | Zweiter Faktor                                                                                                                                                 | bleibt je Recht (`step_up`, L3); der Schnitt ändert daran nichts                                                                                                                                                                                           | Im Test |

### 6.5 Darstellung in der Rollenverwaltung

| Variante | Inhalt                                                                                                                    | Bewertung                                                                                                                      | Status      |
| -------- | ------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | ----------- |
| D1       | Die heutige Seite bleibt (ein Häkchen je Rolle), die Rollen stehen in drei Gruppen: Fachliches, Rechteverwaltung, Technik | **Entschieden.** Kleinster Umbau, zeigt die Trennung. Die gemeinsame Oberfläche aus Core und UI (Etappe 10) löst sie später ab | 🟢 Erledigt |
| D2       | Zusätzlich ein Knopf «Alle Verwaltungsrollen», der die drei Rollen zusammen setzt                                         | Bequem, lädt aber dazu ein, die Trennung zu übergehen. Nicht empfohlen                                                         | 🟢 Erledigt |
| D3       | Keine Anpassung bis zur gemeinsamen Oberfläche                                                                            | Die neuen Rollen stünden ohne Erklärung nebeneinander                                                                          | 🟢 Erledigt |

### 6.6 Datenschutzprüfung

Urteil vom 18.12.2026: unbedenklich mit Auflagen (Nr. 11 bis 16). Urteil und Auflagen des `privacy-reviewer` stehen im Register [DATENSCHUTZ-AUFLAGEN.md](DATENSCHUTZ-AUFLAGEN.md).

## 7. Vorbau ohne Umschalten (#682, 18.12.2026)

**Entschieden am 18.12.2026 (Projektverantwortliche:r, Kachel zu #682):** Zwei Lücken im Rollenkonzept gehen als
[EduKSX-Architektur #262](https://github.com/MarkusKeller8200/EduKSX-Architektur/issues/262) an die Architektur. Bis zum
Entscheid baut das Glossary nur vor; das bisherige Modell gilt unverändert (E32). **Entschieden am 18.12.2026**
(Architektur PR 264, KONZEPT-ROLLEN §8b): RO12 Grundrechte als Recht des Moduls (G1), RO13 leichte Stufe nur für die
Moderation (R2), RO14 Selbstgründung als geregelte Ausnahme (O1).

| Nr. | Punkt                                                                                                                                                                                                                                                                                           | Status      |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| K1  | Grundrechte (RO12): «Vorschläge einreichen», «Exportieren», «Eigene Darstellung» stehen ausserhalb des Manifests (`Manifest::BASIC_RIGHTS`, Test GK7). Servicekonten reichen über `proposals.create` ein (GK5)                                                                                  | 🟢 Erledigt |
| K2  | Moderation ist fachliche Plattformrolle nach RO13 (`Manifest::PROFESSIONAL_PLATFORM_ROLES`); die leichte Stufe wirkt erst mit EduKSX-Core #326, bis dahin E41. Redaktion, Benutzerverwaltung und Servicekonten nach E41                                                                         | 🟢 Erledigt |
| K3  | Manifest-Entwurf `App\Access\Schema2\Manifest` (Schema 2, `hybrid`), bewusst nicht unter `eduksx.access`; Test: `AccessManifest::problems()` leer                                                                                                                                               | Im Test     |
| K4  | Recht 12 der Organisation als eigenes Recht `org_service_accounts.manage`, über die Funktionsrolle `org_admin` des Katalogs (R45)                                                                                                                                                               | Im Test     |
| K5  | Zerlegung je Rolle nach Kategorie (U1, U2, U3); ein Teil ohne Modulrolle mit genau denselben Rechten wird nicht übernommen und in der Vorschau genannt (U4, U5). Rechte der Schutzklasse `system` nie (R8)                                                                                      | Im Test     |
| K6  | Quelle `App\Access\Schema2\PreviousRoles` für `eduksx:rollen-uebernehmen`: nur aktive Konten, Referenz = Konto-ID, Organisation aus der aktiven Mitgliedschaft; nicht im Container gebunden. Zuordnung über `map()`                                                                             | Im Test     |
| K7  | Test «niemand erhält mehr Rechte als vorher» je Rolle (`RollenmodellVorbauTest`)                                                                                                                                                                                                                | Im Test     |
| K8  | Offen bis zum Umschalten: Betriebsrolle `eduksx.access_platform.operator_role` (die Rechte 13 und 14 stehen in keiner Modulrolle), Gates aus Core, Sicherheitsprotokoll, Rollenverwaltung (D1), täglicher Befehl, Auftrag; Auflagen 11, 13, 14, 15 (Datenschutzprüfung P7)                      | Im Test     |
| K9  | GK8: jedes Grundrecht für alle Konten abschaltbar (privilegierte, protokollierte Einstellung), Sperre wirkt bei jedem Aufruf, auch für Sitzungen und Token                                                                                                                                      | Im Test     |
| K10 | GK9: Mengengrenzen für Vorschläge und Exporte je Zeitraum; Überschreitung und Abweisung ins Sicherheitsprotokoll, nicht die gewöhnliche Nutzung                                                                                                                                                 | Im Test     |
| K11 | RO14: «Organisation gründen» nach SG2–SG7 (höchstens eine je Konto, Sperrfrist nach Löschung, Kennzeichen «nicht verifiziert», Meldemöglichkeit, keine Aufnahme über die Domain ohne Prüfung, Gründer anonymisiert bei Kontolöschung)                                                           | Im Test     |
| K12 | Grundrechte in `docs/ROLLEN-RECHTE.md` ausgewiesen (GK7)                                                                                                                                                                                                                                        | Im Test     |
| K13 | Auflage 11 an RO13 angepasst                                                                                                                                                                                                                                                                    | Im Test     |
| K14 | RO13 mit Core #326: Moderation als `functional_platform_roles`, `GRANT_ABILITY` = `users.manage`, Meldung `PlatformGrantNotice` (Mail an die Betriebsrolle, ohne Namen)                                                                                                                         | Im Test     |
| K15 | Domain-Vorschlag mit Bestätigung (Datenschutzprüfung P9, Auflage 43, Variante «Opt-in, Admin bestätigt»; entschieden 18.12.2026 (Kachel)): Schalter `is_domain_suggestion` je Organisation, Beitrittsanfrage statt Beitritt, Bestätigung durch einen Organisations-Admin, Verfall nach 14 Tagen | Im Test     |
| K16 | Einladung selbst annehmen (P9, Auflage 44, Variante «selbst annehmen»; entschieden 18.12.2026 (Kachel)): kein automatischer Beitritt nach der Registrierung mit der eingeladenen Adresse, die Einladung erscheint unter «Meine Organisation»                                                    | Im Test     |

## 8. Umschalten mit Schalter (#682, 19.12.2026)

**Entschieden am 19.12.2026 (Projektverantwortliche:r, Kachel zu #682):** Das Umschalten wird jetzt gebaut, der Schalter
ist ab Werk aus. 0.23.0 kann damit erscheinen; eingeschaltet wird je Instanz erst nach dem Test auf test. Grundlage:
eduksx/core 0.9.0 (Manifest Schema 2, `AccessGates`, `LocalClaim`, Zuweisungen, `eduksx:rollen-uebernehmen`).

| Nr. | Punkt                                                                                                                                                                                                                                                                                                  | Status  |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------- |
| S1  | Schalter `GLOSSARY_ACCESS_CORE` (`glossary.access_core`, Vorgabe `false`). Aus: alles wie bisher (Rollen und Rechte des Glossary). Die Migrationen der Zuweisungen aus Core laufen immer mit (nur neue Tabellen, abwärtskompatibel)                                                                    | Im Test |
| S2  | Ein: `eduksx.access` = `Manifest::definition()`, `access_mappings.enabled`, `access_platform.operator_role` = Plattformrolle `operator` (Rechte 13 und 14, nur von Hand vergeben, nie übernommen, R8), `grant_ability` = `users.manage` (RO13), `access_takeover.map` = `PreviousRoles::map()`         | Im Test |
| S3  | Gates aus Core (`AccessGates::register`) mit `LocalClaim::forAccount` (Konto-ID, aktive Organisation, Zeitpunkt des zweiten Faktors). Die bisherigen Namen (`edit-terms`, `moderate` …) bleiben als Gates, die auf die Rechte des Manifests zeigen (`Manifest::PERMISSIONS`); Routen ändern sich nicht | Im Test |
| S4  | Grundrechte (RO12, `Manifest::BASIC_RIGHTS`) und Servicekonten prüft weiter das Glossary (`BasicRights`, Token-Scopes); `LocalClaim` gibt Servicekonten keine Rechte                                                                                                                                   | Im Test |
| S5  | Vergabe auf den Seiten «Rechte» aus Core (`/rechte`, hinter Anmeldung, aktivem Konto und zweitem Faktor; `AccessAdmin::using`). Die Rollenseite des Glossary zeigt dann nur an und verweist dorthin (Kachel 19.12.2026)                                                                                | Im Test |
| S6  | Übernahme: `RoleTakeoverSource` → `PreviousRoles` nur bei eingeschaltetem Schalter. Ablauf: `eduksx:rollen-uebernehmen --auftrag=… --probe` (nur Zählungen), dann ohne `--probe`; es entstehen Vorschläge, die auf den Seiten «Rechte» mit Ablaufdatum bestätigt werden (Auflage 14)                   | Im Test |
| S7  | Auflage 11 (F1, FP3, FP5): Vergabe nach Core (nie an sich selbst, privilegierte Rollen mit zweiter Person, Plattformrollen höchstens 12 Monate)                                                                                                                                                        | Im Test |
| S8  | Auflage 13: Test, dass keine Modulrolle `users.manage` mit Leserecht auf das Protokoll verbindet und die Übernahme nie eine Rolle mit Leserecht vorschlägt                                                                                                                                             | Im Test |
| S9  | Auflage 15: Übernahme gibt nur Zählungen und Kennungen aus; Einträge mit System als Akteur; Tests nur mit erfundenen Daten                                                                                                                                                                             | Im Test |
| S10 | Test «ein/aus»: dieselben Konten haben nach Übernahme und Bestätigung dieselben wirksamen Rechte (U5); bei ausgeschaltetem Schalter unverändertes Verhalten                                                                                                                                            | Im Test |

Umsetzung (19.12.2026, Branch zu #682): `App\Access\CoreAccess` ist die einzige Stelle der Entscheidung. Abweichungen
von der Beschreibung oben, aus dem Code des Core 0.9.0:

| Nr. | Abweichung                                                                                                                                                                                                                                                                         | Status  |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| A1  | Die Betriebsrolle `operator` enthält nicht `settings.update` und `system.manage`: Rechte der Schutzklasse `system` lässt der Core in keiner Modulrolle zu und verweigert sie immer (R8). Sie erhält das privilegierte Recht `platform.operate`; darauf zeigen die Rechte 13 und 14 | Im Test |
| A2  | Rechte gelten nur mit frischer Bestätigung des zweiten Faktors (Step-up, höchstens 10 Minuten im Core, Claim 15 Minuten). Die Administration führt nach Ablauf zur Bestätigungsseite des Core; Anzeige und Menüs bleiben                                                           | Im Test |
| A3  | Auflage 72 ohne Haken im Core: Das Glossary weist die Bestätigung ohne Ablaufdatum vor dem Core ab (Middleware)                                                                                                                                                                    | Im Test |
| A4  | Auflage 76: Der tägliche Lauf kommt aus dem Zeitplan des Core (`eduksx:zuweisungen-pruefen`, nur bei eingeschaltetem Modell); kein eigener Eintrag in `routes/console.php`                                                                                                         | Im Test |
| A5  | Eingeschaltet tritt die Betriebsrolle an die Stelle von «Developer»; die alte Rolle «Organisations-Admin» vergibt die Organisation nicht mehr, ihre Rechte kommen aus der Zuweisung `org_admin`                                                                                    | Im Test |
