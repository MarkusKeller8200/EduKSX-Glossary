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

«Organisation gründen» ist kein Grundrecht. Die gründende Person wird erste Admin der leeren Organisation; die Regeln
SG2 bis SG7 setzt #682 um.
