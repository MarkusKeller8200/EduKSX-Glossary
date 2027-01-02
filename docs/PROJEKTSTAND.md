# EduKSX-Glossary – Projektstand

> Stand 2027-01-02: Umstieg auf eduksx/core 0.21.0 in Arbeit (#961), wartet auf EduKSX-Core #702.
>
> Stand 2026-12-28: 0.25.0 veröffentlicht, auf eduksx/core ^0.13.0 und `@eduksx/ui` ^0.18.0. dev, test und prod laufen darauf (docs/UEBERGABE.md). Was auf andere wartet, steht in 0.26.0.
>
> Stand 2026-12-26: Punkte des Meilensteins 0.25.0 umgesetzt, soweit sie nicht auf andere warten (im Test, docs/UEBERGABE.md «Punkte aus 0.25.0»), zuletzt die Benutzerverwaltung nach den Regeln des Core (#894).
>
> Stand 2026-12-25: 0.24.0 veröffentlicht; auf prod nie angekommen (Digest). Auf eduksx/core ^0.13.0-beta.1 (0.25.0; in 0.24.0 noch 0.12.0) und `@eduksx/ui`
> ^0.18.0. Rollenmodell aus Core und Rollen aus Ident sind ab Werk aus und auf test eingeschaltet. In Arbeit:
> #836, #188 und #852 (Pull Requests offen). Die eigenen Bausteine der Oberfläche löst #866 ab.
>
> Stand 2026-12-20: Glossary 0.23.0 (beta.3 auf test) auf eduksx/core ^0.9.0. Bausteine aus Core übernommen
> (TOTP, Logformat, Mail-Protokoll, Passwortregeln, Datenklassen, Servicekonten, Metriken, Drosselung,
> Sicherheitsprotokoll, Datensicherung und Löschregister, Excel/CSV, Spam-Schutz, Systemseite). Rechte nach dem
> Rollenmodell aus Core gebaut, Schalter `GLOSSARY_ACCESS_CORE` ab Werk aus. Offen: Einschalten auf test (Auflage 79),
> Release 0.23.0 nach Freigabe. Einzelheiten in docs/UEBERGABE.md «0.23.0 – Meilenstein 29».
>
> 2026-12-22: Anmeldung mit EduKSX-Ident für bestehende Konten und Abmelden über Ident gebaut (#185, #202, #342), ab Werk
> aus, im Test. Zugriffstoken folgen mit Etappe 4, siehe docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md.
>
> 2026-12-23: Rollen und zweiter Faktor aus EduKSX-Ident gebaut (#185, #186, Etappe 2 Pakete A bis D), ab Werk aus, im Test.
> Siehe docs/plan/PLAN-185-ETAPPE-2-2026-12.md.
>
> Davor: siehe docs/UEBERGABE.md (neueste Einträge oben; ältere gelegentlich nach PROJEKTSTAND-ARCHIV.md verschieben)

## Umgesetzt

| Bereich                                                  | Stand                                       | Seit Version | Konzept bzw. Plan                               |
| -------------------------------------------------------- | ------------------------------------------- | ------------ | ----------------------------------------------- |
| Bausteine aus Core statt eigener Kopien (#681)           | fertig, Rechte (#682) im Test               | 0.23.0       | `docs/plan/PLAN-681-CORE-UEBERNAHME-2026-12.md` |
| Anmeldung mit EduKSX-Ident, Etappen 1 bis 3 (#185, #342) | im Test, ab Werk aus                        | 0.24.0       | `docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md` |
| Oberfläche aus `@eduksx/ui`                              | teilweise: Tokens, Icons, Umschalter, Marke | 0.18.0       | `docs/KONZEPT-DESIGN.md`                        |
| Paket lokal in Docker testen (#864)                      | im Test                                     | 0.24.0       | `DEPLOY.md` Abschnitt 1                         |

Ältere Bereiche stehen im `CHANGELOG.md`.

## Offen bzw. geplant

- Meilenstein «0.24.0 – Anmeldeschutz und Notfall-Sitzungen»: Issues im Test abhaken, offene `triage`-Issues entscheiden
- Meilenstein «0.25.0»: Zugang nach dem Lösen (#836, #858), Zugriffe der Dienste (#852), UI-Bausteine (#866), DSFA (#770),
  Knöpfe ohne Eintrag im Sicherheitsprotokoll (#804)
- Sammlungen Fehler / Verbesserungen / Funktionen: nur nach Freigabe

## Technik

- PHP 8.5, Laravel 13, Inertia mit React und TypeScript, `eduksx/core`, `@eduksx/ui`; Datenbank SQLite oder PostgreSQL.
- Öffentliche API unter `/api/v1` (`openapi/glossary-v1.json`), MCP-Server, Browser-Erweiterung in `extension/`.
- Umgebungen: dev, test und prod, siehe `docs/KONZEPT-DEPLOYMENT.md`; lokal mit `docker-lokal.bat` (`DEPLOY.md`).
- Prüfen: `composer ci:check`
