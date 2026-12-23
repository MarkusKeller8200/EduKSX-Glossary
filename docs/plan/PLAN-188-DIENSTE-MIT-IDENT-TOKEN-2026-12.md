# Plan #188: Dienste mit Zugriffstoken von EduKSX-Ident

Etappe 4 aus [PLAN-185-IDENT-ANBINDUNG-2026-12.md](PLAN-185-IDENT-ANBINDUNG-2026-12.md). Grundlage: EduKSX-Architektur, KONZEPT-ROLLEN
§8i RO26 (DT1 bis DT8); Bausteine aus EduKSX-Core 0.12.0-beta.12 (#417, #445, #446, #454). Freigegeben am 22.12.2026 (`_1 bereit`).
Ab Werk aus. Status je Punkt: Offen, In Arbeit, Im Test, 🟢 Erledigt.

| Nr. | Punkt                    | Festlegung                                                                                                                                                                                                       | Status  |
| --- | ------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------- |
| D1  | Endpunkte                | Nur `GET /api/v1/org/terms` und `GET /api/v1/org/terms/{id_or_slug}`, eine Liste im Code (`AuthenticateServiceToken::IDENT_ROUTES`). Überall sonst bleibt ein Token von Ident ungültig (401), auch am MCP-Server | Im Test |
| D2  | Prüfung                  | Macht der Core: Signatur, Zielgruppe, Laufzeit, Art `service`, Scope, Abruflimit, Sperrstand. Das Glossary prüft nichts doppelt                                                                                  | Im Test |
| D3  | Organisation             | Nur eine zugeordnete (`organizations.platform_id`), nicht gesperrte und nicht gelöschte. Welche es ist, sagt allein das Token                                                                                    | Im Test |
| D4  | Recht                    | `terms.read`, nur für Dienste, normal geschützt, im Kontext der Organisation (DT2). Keine Rolle enthält es, und Personen erhalten es nie                                                                         | Im Test |
| D5  | Steckbrief und Manifest  | Scope und Recht stehen darin nur mit eingeschaltetem Schalter. So ändert sich ohne ihn nichts, und EduKSX-Ident muss das Manifest erst beim Einschalten neu freigeben                                            | Im Test |
| D6  | Protokoll                | Jeder Zugriff steht einzeln in `service_account_audit`: Dienst, Organisation, Scope, Zeit. Nie Token, Adresse oder Inhalt. Frist 12 Monate (Core)                                                                | Im Test |
| D7  | Fehlender Scope          | 403 `insufficient_scope` statt 401 wie im Issue, gleich wie bei Servicekonten (#613, RFC 6750)                                                                                                                   | Im Test |
| D8  | Vorschläge durch Dienste | Nicht enthalten: Vorschlag und Idempotenz hängen am Servicekonto, und `proposals.create` ist ein Plattformrecht. Eigenes Issue                                                                                   | Offen   |

## Einschalten auf test

1. Rollen aus EduKSX-Ident sind eingeschaltet, eine erfundene Schule ist zugeordnet (Stand heute erfüllt).
2. `EDUKSX_IDENT_SERVICE_TOKENS=true` und `EDUKSX_IDENT_SERVICE_AUDIENCE` setzen, Manifest auf dem Server und in EduKSX-Ident neu freigeben.
3. In EduKSX-Ident einen Dienst anlegen und ihm `glossary:terms.read` für die Schule geben (zweite Person).
4. `php artisan glossary:pruefen`, danach die Testliste im Issue.

Status aller vier Schritte: Offen. Vor echten Schulen gelten zusätzlich die Auflagen 213 und 214
([DATENSCHUTZ-AUFLAGEN.md](../DATENSCHUTZ-AUFLAGEN.md)); auf test nur erfundene Daten.
