# Plan: Rechte über die Rechte-Matrix aus Core (#682)

**Stand:** 17.12.2026. Schritt 1 aus #682: die heutigen Rechte (Gates) des Glossary dem Berechtigungsmanifest aus
`eduksx/core` zuordnen. Nichts ist umgestellt. Die Zuordnung ist ein Vorschlag und wird vor der Umsetzung geprüft.
Grundlage: EduKSX-Core `docs/KONZEPT-ROLLEN.md` Version 1.6 und `src/Access` auf Stand 0.8.0. Gehört zu
[PLAN-CORE-UEBERNAHME-2026-12.md](PLAN-CORE-UEBERNAHME-2026-12.md), Baustein 12.

**Status je Punkt:** Offen, In Arbeit, Im Test, 🟢 Erledigt.

## 1. Ausgangslage

| Punkt                | Befund                                                                                                                                                                                                                                         | Status      |
| -------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| Bezug von Core       | `eduksx/core` `^0.8.0` von Packagist (#709). Am Inhalt ändert das nichts: 0.8.0 ist weiterhin die letzte Version                                                                                                                               | 🟢 Erledigt |
| Rechte im Glossary   | 14 Rechte in `App\Access\Permission`, je Recht ein Gate, dazu das abgeleitete Gate `administration.access` (bis 0.22 `administer`, #723) (`AppServiceProvider`)                                                                                | 🟢 Erledigt |
| Rollen im Glossary   | sechs Rollen in der Datenbank (`roles`, `role_permissions`, `user_roles`), in der Administration anpassbar; Änderungen nur über `RoleManager`                                                                                                  | 🟢 Erledigt |
| Matrix in Core 0.8.0 | `Access\Abilities` und `AbilityMatrix` (`@experimental`): Rollen fest in `config/eduksx.php`, Pflichtrollen `reader`, `editor`, `admin`, keine Zuweisungen, keine anpassbare Zuordnung                                                         | 🟢 Erledigt |
| Zielmodell           | Manifest Version 2 (`access.schema`, `access.mode`, Rechte mit Eigenschaften, freie Modulrollen). Kommt mit EduKSX-Core #148 (Etappe 2a); lokale Zuweisungen mit #156 (2b), anpassbare Zuordnung und Audit mit #157 (2c). Alle drei sind offen | Offen       |
| Folgerung            | Eine Umstellung auf die Matrix von 0.8.0 würde die anpassbaren Rollen verlieren und müsste nach Etappe 2a erneut angefasst werden. #682 wartet deshalb auf die Etappen 2a bis 2c                                                               | Offen       |

## 2. Rechte zuordnen

Neue Schlüssel nach dem Schema `<ressource>.<aktion>` (Kleinbuchstaben, Ziffern, `_`). `scope_action` ist der
OAuth-Scope nach API C2. Schutzklasse wie heute. «2. Faktor» zeigt, ob das Recht heute den zweiten Faktor verlangt;
im Manifest wird daraus `step_up`. Kategorie nach E34.

| Nr. | Heute                                | Bezeichnung                           | Schlüssel neu (Vorschlag)                                               | `scope_action` | Schutzklasse | 2. Faktor | Kategorie  | Status |
| --- | ------------------------------------ | ------------------------------------- | ----------------------------------------------------------------------- | -------------- | ------------ | --------- | ---------- | ------ |
| 1   | `propose`                            | Vorschläge einreichen                 | `proposals.create`                                                      | write          | normal       | nein      | functional | Offen  |
| 2   | `export`                             | Exportieren (Excel, CSV, PDF)         | `terms.export`                                                          | read           | normal       | nein      | functional | Offen  |
| 3   | `personal-display`                   | Persönliche Darstellung               | `display.update`                                                        | write          | normal       | nein      | functional | Offen  |
| 4   | `create-organization`                | Organisation gründen                  | `organizations.create`                                                  | write          | normal       | nein      | functional | Offen  |
| 5   | `moderate`                           | Vorschläge prüfen                     | `proposals.review`                                                      | write          | normal       | ja        | functional | Offen  |
| 6   | `edit-terms`                         | Begriffe bearbeiten (Entwurf)         | `terms.update`                                                          | write          | normal       | ja        | functional | Offen  |
| 7   | `publish`                            | Veröffentlichen und zurückziehen      | `terms.publish`                                                         | write          | privileged   | ja        | functional | Offen  |
| 8   | `edit-official`                      | Offizielle Felder ändern              | `terms.update_official`                                                 | write          | privileged   | ja        | functional | Offen  |
| 9   | `manage-users`                       | Benutzer und Rollen verwalten         | `users.manage`, für Rollen die Rechte `access.*` des Core               | admin          | privileged   | ja        | access     | Offen  |
| 10  | `import`                             | Excel-Import                          | `terms.import`                                                          | write          | privileged   | ja        | functional | Offen  |
| 11  | `lists`                              | Listen (Kategorien, Herkunft) pflegen | `lists.update`                                                          | write          | privileged   | ja        | functional | Offen  |
| 12  | `service-tokens`                     | Servicekonten und Token verwalten     | `service_accounts.manage`                                               | admin          | privileged   | ja        | technical  | Offen  |
| 13  | `settings`                           | Allgemeine Einstellungen              | `settings.update`                                                       | admin          | system       | ja        | technical  | Offen  |
| 14  | `system`                             | System und Sicherheit                 | `system.manage`                                                         | admin          | system       | ja        | technical  | Offen  |
| 15  | `administration.access` (abgeleitet) | Zugang zum Bereich `/admin`           | kein eigenes Recht: gilt, sobald die Person ein Recht mit `step_up` hat | –              | –            | –         | –          | Offen  |

## 3. Rollen zuordnen

Stand der Rechte je Rolle nach der Anfangsmigration. Instanzen können die Rollen seither angepasst haben; die Umstellung
liest deshalb den Stand der Datenbank, nicht diese Tabelle.

| Rolle heute                     | Rechte heute (Nr. aus Abschnitt 2) | Im Zielmodell (Vorschlag)                                                                                 | Status |
| ------------------------------- | ---------------------------------- | --------------------------------------------------------------------------------------------------------- | ------ |
| `guest` Gast                    | keine                              | Konto ohne Modulrolle. Nicht verwechseln mit dem Akteurstyp `guest` des Core (Zugang ohne Konto)          | Offen  |
| `user` Benutzer                 | 1 bis 4                            | Modulrolle `user`, Rolle neuer Konten                                                                     | Offen  |
| `org-admin` Organisations-Admin | 1 bis 4, 12                        | `user` und eine Modulrolle für Servicekonten, zugewiesen je Organisation (Geltungsbereich `organization`) | Offen  |
| `moderator` Moderator           | 1 bis 6                            | Modulrolle `moderator`                                                                                    | Offen  |
| `admin` Admin                   | 1 bis 12                           | aufgeteilt: Fachrechte (1 bis 8, 10, 11), Rechteverwaltung (9) und Technik (12) als getrennte Modulrollen | Offen  |
| `developer` Developer           | alle, fest im Code                 | Super-Admin des Moduls (dritter Parameter von `registerGates`) bzw. Plattformrolle nach E41               | Offen  |

## 4. Lücken und Unterschiede

| Nr. | Punkt                                                                                                                                              | Bedeutung für die Umstellung                                                                                                                                                 | Status |
| --- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| L1  | Rollen sind im Glossary in der Datenbank anpassbar, in Core 0.8.0 fest in der Konfiguration                                                        | braucht EduKSX-Core #156 und #157                                                                                                                                            | Offen  |
| L2  | Das Konzept weist Modulrollen ab, die Rechteverwaltung oder Technik mit Fachrechten mischen                                                        | `admin` und `org-admin` müssen aufgeteilt werden. Das Testkriterium «jede Rolle hat dieselben Rechte wie vorher» gilt dann je Person (effektive Rechte), nicht je Rollenname | Offen  |
| L3  | Zweiter Faktor: heute für alle Rechte ausser den vier Grundrechten, auch für `moderate` und `edit-terms` (Schutzklasse normal)                     | `step_up` je Recht setzen wie in Abschnitt 2, sonst verlieren Moderator:innen den zweiten Faktor                                                                             | Offen  |
| L4  | Jedes Gate prüft heute zusätzlich, ob das Konto aktiv ist                                                                                          | bleibt im Glossary oder geht in die Sperren der Etappe 2b; darf nicht wegfallen                                                                                              | Offen  |
| L5  | Neue Schlüssel ersetzen die 14 alten                                                                                                               | Migration von `role_permissions.permission`, rund 180 Fundstellen in PHP, Routen und Oberfläche (grob gezählt), Zuordnung der Scopes der Servicekonten (`ServiceScopes`)     | Offen  |
| L6  | Regeln des `RoleManager` (niemand erhöht eigene Rechte, Vergabe nur innerhalb der eigenen Grenze, letzter Developer und letzte Verwaltung bleiben) | Entsprechung in Core erst mit Etappe 2b; bis dahin gelten sie nur im Glossary. Vor der Umstellung je Regel ein Test                                                          | Offen  |
| L7  | Der `RoleManager` schreibt jeden Versuch in `user_audit`                                                                                           | hängt an #700 und EduKSX-Core #188                                                                                                                                           | Offen  |
| L8  | Modus des Moduls: globale Redaktion (Plattform) und Organisations-Admin (Organisation)                                                             | voraussichtlich `hybrid`; Entscheid vor der Umsetzung                                                                                                                        | Offen  |
| L9  | Tabelle `role_requests` gibt es in Core mit anderem Aufbau                                                                                         | Core-Migration dazu im Glossary nie veröffentlichen (siehe Plan zur Übernahme, Abschnitt 3)                                                                                  | Offen  |
| L10 | Das Rollenkonzept nennt für das Glossary keine eigene Etappe (Etappe 6 betrifft nur Registry)                                                      | #682 ist das Issue der Umstellung nach E32; die Reihenfolge gegenüber Registry ist offen                                                                                     | Offen  |

## 5. Reihenfolge

| Schritt | Inhalt                                                                                 | Voraussetzung                                   | Status  |
| ------- | -------------------------------------------------------------------------------------- | ----------------------------------------------- | ------- |
| 1       | Rechte und Rollen zuordnen (dieses Dokument)                                           | –                                               | Im Test |
| 2       | Test, der die Rechte jeder Rolle vollständig festhält (`AccessTest`)                   | –                                               | Im Test |
| 3       | Zuordnung, Modus und Aufteilung von `admin` prüfen und entscheiden; `privacy-reviewer` | Manifest Version 2 liegt vor (EduKSX-Core #148) | Offen   |
| 4       | Manifest in `config/eduksx.php`, Gates aus Core, alte und neue Schlüssel nebeneinander | Core-Release mit #148                           | Offen   |
| 5       | Rollen und Zuweisungen aus der Datenbank übernehmen, Rollenverwaltung umstellen        | Core-Release mit #156 und #157                  | Offen   |
| 6       | Protokoll der Rechteänderungen umstellen                                               | #700, EduKSX-Core #188                          | Offen   |
| 7       | Alte Schlüssel und `App\Access\Permission` entfernen                                   | Schritte 4 bis 6 im Betrieb geprüft             | Offen   |
