# Rollen und Rechte – EduKSX-Glossary

Stand: 18.12.2026 · Grundlage: EduKSX-Architektur `docs/KONZEPT-ROLLEN.md` §8b (RO12–RO14), Plan
[PLAN-RECHTE-MATRIX-2026-12.md](PLAN-RECHTE-MATRIX-2026-12.md). Die vollständige Matrix erzeugt `php artisan
eduksx:rollen-rechte`, sobald das Glossary auf das Rollenmodell umgestellt ist (#682).

## Grundrechte des Kontos (RO12)

Jedes aktive Personenkonto (bestätigt, nicht gesperrt) hat diese Rechte ohne Zuweisung. Gäste und Servicekonten haben
sie nie. Die Liste ist abschliessend; ein Test hält sie fest (`RollenmodellVorbauTest`).

| Grundrecht            | Betroffene Daten                                                                  | Status  |
| --------------------- | --------------------------------------------------------------------------------- | ------- |
| Vorschläge einreichen | eigene Vorschläge zu öffentlichen Begriffen, Anzeigename der einreichenden Person | Im Test |
| Exportieren           | veröffentlichte Begriffe, ohne Angaben über Autorinnen und Autoren                | Im Test |
| Eigene Darstellung    | eigene Darstellung der Begriffe, nur für die eigene Person                        | Im Test |

Abschalten je Grundrecht für alle Konten (GK8) und Mengengrenzen (GK9) folgen mit #682.

## Selbst gegründete Organisation (RO14)

«Organisation gründen» ist kein Grundrecht. Die gründende Person wird erste Admin der leeren Organisation. Umsetzung
im `OrganizationService`, Tests in `SelbstgruendungTest`.

### Selbstgründung (RO14)

| Punkt | Umsetzung im Glossary                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                | Status  |
| ----- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------- |
| SG2   | Höchstens eine gegründete, nicht gelöschte Organisation je Konto (`created_by_id`), auch nach dem Austreten. Nach dem Löschen Sperrfrist `organizations.refound_days` (Vorgabe 90 Tage, 0–365, Gruppe «Organisationen»). Die Gründung gibt nur die Rolle «Organisations-Admin», keine Fach- oder Kontrollrechte.                                                                                                                                                                                                                     | Im Test |
| SG3   | Gründung (`organization.created`) und erste Zuweisung der Rolle im Sicherheitsprotokoll; danach gelten die Regeln für Admins unverändert.                                                                                                                                                                                                                                                                                                                                                                                            | Im Test |
| SG4   | Beitritt nur durch Annehmen einer Einladung oder eines Vorschlags; die Person sieht vorher die einladende Organisation. Höchstens 50 offene Einladungen je Organisation (weitere Adressen werden als «nicht eingeladen» gemeldet), gültig 14 Tage. ZU PRÜFEN: Wer mit einer eingeladenen Adresse ein Konto anlegt und sie bestätigt, wird heute ohne weiteren Klick Mitglied (#461).                                                                                                                                                 | Im Test |
| SG5   | Keine automatische Aufnahme über die E-Mail-Domain (Entscheid 18.12.2026 «Aus, Einladung mit Vorschlag»); bestehende Schalter per Migration aus, Einschalten abgewiesen. Konten mit bestätigter Adresse der Domain und ohne Organisation sehen die Organisation als Vorschlag und treten selbst bei (`organization.joined`, via «Vorschlag»); die Admins erhalten eine Mail.                                                                                                                                                         | Im Test |
| SG6   | Kennzeichen «nicht verifiziert» (`verified_at` leer) auf «Meine Organisation», bei Einladungen (Seite und Mail) und in der Administration. «Organisation melden» mit Grund zur Auswahl (5 je Stunde und Konto, Mail an die Konten mit «Benutzer und Rollen verwalten», ohne Namen der meldenden Person). Die Verwaltung kann umbenennen, sperren und als verifiziert markieren (Recht «Benutzer und Rollen verwalten», zweiter Faktor); gesperrt: keine Einladungen, kein Beitritt, keine Verwaltung durch die Organisations-Admins. | Im Test |
| SG7   | Bei der Löschung eines Kontos wird `created_by_id` seiner gegründeten Organisationen geleert, auch im Papierkorb.                                                                                                                                                                                                                                                                                                                                                                                                                    | Im Test |

Protokoll (nur Kennungen und feste Werte): `organization.reported`, `organization.renamed_by_platform`,
`organization.locked`, `organization.unlocked`, `organization.verified`.

## Abschalten und Mengengrenzen (GK8, GK9)

| Grundrecht            | Einstellung (Administration › Einstellungen › Grundrechte) | Mengengrenze je Konto           | Status  |
| --------------------- | ---------------------------------------------------------- | ------------------------------- | ------- |
| Vorschläge einreichen | `rights.propose` (gilt auch für Servicekonten)             | `limits.proposals_per_day` (20) | Im Test |
| Exportieren           | `rights.export`                                            | `limits.exports_per_day` (100)  | Im Test |
| Eigene Darstellung    | `rights.personal-display`                                  | –                               | Im Test |

Ändern nur mit dem Recht «settings»; jede Änderung steht im Änderungsverlauf. Abgeschaltet fehlt das Recht allen
Konten bei jedem Aufruf, auch in laufenden Sitzungen. Abweisungen beim Einreichen und die erste Überschreitung einer
Grenze je Tag stehen im Sicherheitsprotokoll (`rights.refused`, `rights.limit_exceeded`), die gewöhnliche Nutzung nicht.
