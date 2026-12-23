# EduKSX-Glossary – Projektstand

> Stand 2026-12-20: Glossary 0.23.0 (beta.3 auf test) auf eduksx/core ^0.9.0. Bausteine aus Core übernommen
> (TOTP, Logformat, Mail-Protokoll, Passwortregeln, Datenklassen, Servicekonten, Metriken, Drosselung,
> Sicherheitsprotokoll, Datensicherung und Löschregister, Excel/CSV, Spam-Schutz, Systemseite). Rechte nach dem
> Rollenmodell aus Core gebaut, Schalter `GLOSSARY_ACCESS_CORE` ab Werk aus. Offen: Einschalten auf test (Auflage 79),
> Release 0.23.0 nach Freigabe. Einzelheiten in docs/UEBERGABE.md «0.23.0 – Meilenstein 29».
>
> 2026-12-22: Anmeldung mit EduKSX-Ident für bestehende Konten und Abmelden über Ident gebaut (#185, #202, #342), ab Werk
> aus, im Test. Zugriffstoken folgen mit Etappe 4, siehe docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md.
>
> 2026-12-23: Rollen und zweiter Faktor aus EduKSX-Ident gebaut (#185, #186, Etappe 2 Pakete A und D), ab Werk aus, im Test.
> Neue Konten (C) und Organisationen (B) folgen, siehe docs/plan/PLAN-185-ETAPPE-2-2026-12.md.
>
> Davor: siehe docs/UEBERGABE.md (neueste Einträge oben; ältere gelegentlich nach PROJEKTSTAND-ARCHIV.md verschieben)

## Umgesetzt

| Bereich  | Stand                            | Seit Version | Konzept                    |
| -------- | -------------------------------- | ------------ | -------------------------- |
| Beispiel | fertig / im Beta-Test / Prototyp | 0.1.0        | `docs/KONZEPT-BEISPIEL.md` |

## Offen bzw. geplant

- Meilenstein «0.2.0 – Thema»: #… (Status)
- Sammlungen Fehler / Verbesserungen / Funktionen: nur nach Freigabe

## Technik

- Aufbau, wichtige Module, Datenablage, Schnittstellen – so knapp, dass ein neuer Chat sich zurechtfindet.
- Prüfen: `composer ci:check`
