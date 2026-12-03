# Mit KI recherchieren – Begriffe importkompatibel aufbereiten

Diese Anleitung hilft, mit einem KI-Assistenten (z. B. Claude, ChatGPT, Copilot) neue Begriffe für das
EduKSX-Glossary zu recherchieren und so aufzubereiten, dass die Datei **ohne Nacharbeit durch den Excel-Import**
läuft. Sie richtet sich an alle, die Begriffe beitragen – mit oder ohne Recht für den Import.

Die Spalten, Werte und Regeln unten im Abschnitt «Format» werden aus dem Code erzeugt
(`php artisan glossary:ki-anleitung`) und sind deshalb immer aktuell.

## 1. Ablauf in Kürze

1. **Bestand holen:** Die KI (oder du) lädt die bestehenden Begriffe, Kategorien und Herkünfte über die öffentliche
   API (Abschnitt 2). So entstehen keine Doppelungen und keine unbekannten Kategorien.
2. **Recherchieren und aufbereiten:** Mit dem Prompt aus Abschnitt 5. Ergebnis ist eine Tabelle im Format unten
   (Excel `.xlsx` oder CSV).
3. **Vorschau:** In der Administration «Excel-Import» die Datei hochladen und die Vorschau prüfen. Fehler in der Datei
   beheben und erneut hochladen.
4. **Übernehmen:** Importierte Begriffe sind **Entwürfe** mit dem Badge «KI-unterstützt recherchiert».
5. **Prüfen und veröffentlichen:** Eine Moderatorin bzw. ein Moderator prüft Inhalt und Quellen, bestätigt mit
   «Als geprüft bestätigen» und veröffentlicht. Erst dann sind die Begriffe öffentlich.

Ohne Recht für den Import: Begriffe einzeln über «Begriff vorschlagen» einreichen (gleiche Regeln für die Inhalte).

Ohne Excel, direkt aus der KI: neue Begriffe und Ergänzungen bestehender Begriffe als **Vorschläge über die API**
einreichen (Abschnitt 8). Die Redaktion übernimmt sie einzeln oder gesammelt.

## 2. Vorher prüfen: was es schon gibt

| Was                | Abfrage                                                  | Wozu                                                                 |
| ------------------ | -------------------------------------------------------- | -------------------------------------------------------------------- |
| Bestehende Begriffe | `GET https://glossary.eduksx.ch/api/v1/index`           | Doppelungen erkennen: Abkürzung, Bezeichnung und Aliase vergleichen  |
| Kategorien         | `GET https://glossary.eduksx.ch/api/v1/categories`       | nur vorhandene Labels verwenden (`label`)                            |
| Herkunft           | `GET https://glossary.eduksx.ch/api/v1/sources`          | vorhandene Herkunft verwenden; neue nur bewusst                      |
| Einzelner Begriff  | `GET https://glossary.eduksx.ch/api/v1/terms/<Code>`     | bestehenden Begriff ändern: ID übernehmen                            |

- **Doppelung:** Gibt es die Abkürzung oder die Bezeichnung (ohne Gross-/Kleinschreibung) schon, keinen neuen Begriff
  anlegen. Stattdessen die Zeile mit der **ID** des bestehenden Begriffs füllen (ändern) oder weglassen.
- **Gleiche Abkürzung, andere Bedeutung** (z. B. «SL» für Schulleitung und Schulleiterin): ist erlaubt, die
  Bezeichnung muss sich dann klar unterscheiden.
- **Unbekannte Kategorie oder Herkunft:** Der Import lehnt die Zeile ab, ausser beim Import ist «Listen neu anlegen»
  eingeschaltet. Neue Labels deshalb nur, wenn wirklich keine bestehende passt, und in der Antwort der KI ausdrücklich
  aufführen.

## 3. Regeln für die Inhalte

- **Kurzbeschreibung:** ein Satz, rund 110 Zeichen (höchstens 160).
- **Beschreibung:** ein bis drei Sätze, sachlich und neutral (kein «du», keine Werbung).
- **Schreibweise:** Schweizer Rechtschreibung, **kein ß** (immer «ss»), Anführungszeichen « ».
- **Offizielle Bezeichnung vor Abkürzung:** «Bezeichnung offiziell» ist die amtliche bzw. gebräuchliche Langform.
- **Englische oder amtliche Zweitnamen** in «Aliase offiziell», **Schreibvarianten** in «Alternative Schreibweisen»,
  **Suchwörter** (Tippfehler, frühere Namen) in «Suchbegriffe» – Mehrfachwerte immer mit «;» trennen.
- **Status:** «aktuell» für Begriffe in Gebrauch, «historisch» für abgelöste (mit «Gültig bis»), «zu prüfen», wenn die
  Recherche unsicher ist.
- **Recherche:** immer «KI-unterstützt». Nie «geprüft» – das setzt nur ein Mensch nach der Prüfung im Glossary.
- **Keine Personendaten:** keine Namen von Personen, keine E-Mail-Adressen, nur öffentliche Quellen.

## 4. Quellen und Urheberrecht

- Jede Zeile mit **Herkunft** (herausgebende Stelle) und, wenn vorhanden, **URL** der amtlichen Seite.
- Texte **selbst formulieren**, nie aus der Quelle kopieren. Kurze Fachbegriffe und amtliche Bezeichnungen dürfen
  übernommen werden.
- **Nutzungsbedingungen der Quelle prüfen.** Die Daten im Glossary stehen unter **CC BY 4.0**: Was importiert wird,
  muss sich unter dieser Lizenz weitergeben lassen. Bei Unklarheit die Quelle in der «Notiz» festhalten und den
  Begriff mit Status «zu prüfen» liefern.

## 5. Prompt zum Kopieren

Den folgenden Text in den KI-Assistenten kopieren und das Thema am Ende ergänzen. Assistenten mit Webzugriff laden den
Bestand selbst; sonst die Antworten der drei Abfragen aus Abschnitt 2 als Datei mitgeben.

<!-- prompt:anfang -->
```text
Du hilfst, Begriffe für das EduKSX-Glossary (Glossar für Schweizer Volksschulen, Schulgemeinden und Gemeinden) zu
recherchieren und importfertig aufzubereiten.

1. Lade den Bestand: https://glossary.eduksx.ch/api/v1/index (Begriffe), /api/v1/categories (Kategorien) und
   /api/v1/sources (Herkunft). Verwende nur vorhandene Kategorien und Herkünfte (Feld «label»). Schlage neue nur vor,
   wenn keine passt, und liste sie am Ende separat auf.
2. Prüfe jeden Begriff auf Doppelungen (Abkürzung, Bezeichnung, Aliase; ohne Gross-/Kleinschreibung). Doppelte nicht
   neu anlegen, sondern in einer separaten Liste mit dem vorhandenen Code nennen.
3. Erstelle eine Tabelle mit genau diesen Spalten in dieser Reihenfolge (erste Zeile = Spaltennamen):
   ID; Kategorien; Abkürzung offiziell; Aliase offiziell; Alternative Schreibweisen; Bezeichnung offiziell;
   Kurzbeschreibung; Beschreibung; URL; Weitere Links; Notiz; Herkunft; Status; Suchbegriffe; Gültig ab; Gültig bis;
   Aktiv; Recherche
   - ID leer lassen (neuer Begriff).
   - Mehrfachwerte mit «; » trennen. Datum als JJJJ-MM-TT. Aktiv: ja. Status: aktuell, historisch oder zu prüfen.
   - Recherche: immer «KI-unterstützt».
   - Kurzbeschreibung ein Satz (rund 110, höchstens 160 Zeichen), Beschreibung 1–3 Sätze, neutral, kein «du».
   - Schweizer Rechtschreibung, kein ß, Anführungszeichen « ».
   - Offizielle Bezeichnung als «Bezeichnung offiziell», englische Namen als «Aliase offiziell», Schreibvarianten als
     «Alternative Schreibweisen».
   - Herkunft = herausgebende Stelle, URL = amtliche Seite. Texte selbst formulieren, nicht kopieren. In der Notiz die
     Quelle und das Abrufdatum angeben.
   - Keine Personendaten, nur öffentliche Quellen. Bei Unsicherheit Status «zu prüfen».
4. Gib die Tabelle als CSV (Trennzeichen Semikolon, UTF-8) oder als Excel-Datei aus, danach die Listen «Doppelungen»
   und «Neue Kategorien/Herkünfte».

Thema: <hier das Thema bzw. die Quelle eintragen>
```
<!-- prompt:ende -->

## 6. Format

<!-- generiert:anfang -->
Excel-Format Version 2 (`app/Glossary/ExcelFormat.php`). Erste Zeile = Spaltennamen genau wie unten;
Spalten dürfen fehlen (sie bleiben dann unverändert), die Reihenfolge ist frei. Zeilen **ohne ID** sind neue
Begriffe, Zeilen **mit ID** ändern den Begriff mit dieser ID. Gelöscht wird nie.

| Spalte | Format | Beispiel | Pflicht |
| --- | --- | --- | --- |
| ID | UUID | 0195f6a2-7c1e-7a3b-9b2d-3f4e5a6b7c8d | automatisch |
| Kategorien | Liste; Excel: Labels mit Strichpunkt | Personal; Schule | empfohlen |
| Abkürzung offiziell | Text, höchstens 60 Zeichen | VSA | Abkürzung oder Bezeichnung |
| Aliase offiziell | Liste, mit Strichpunkt getrennt | VSA ZH; Volksschulamt Zürich | nein |
| Alternative Schreibweisen | Liste, mit Strichpunkt getrennt | V.S.A. | nein |
| Bezeichnung offiziell | Text, höchstens 255 Zeichen | Volksschulamt | Abkürzung oder Bezeichnung |
| Kurzbeschreibung | Text, höchstens 160 Zeichen | Kantonale Fachstelle für die Volksschule | empfohlen |
| Beschreibung | Text, mehrzeilig | Das Volksschulamt ist zuständig für … | nein |
| URL | Adresse mit http:// oder https:// | https://www.zh.ch/vsa | nein |
| Weitere Links | Liste «Titel \| Adresse» mit Strichpunkt getrennt, Titel optional | Verordnung \| https://www.zhlex.zh.ch/; https://www.zh.ch/vsa | nein |
| Notiz | Text, mehrzeilig | Bezeichnung mit VSA klären | nein |
| Herkunft | Liste; Excel: Labels mit Strichpunkt | VSA | empfohlen |
| Status | Excel: aktuell \| historisch \| zu prüfen; API: current \| historical \| under_review | aktuell | ja (Vorgabe aktuell) |
| Suchbegriffe | Text, Wörter mit Strichpunkt getrennt | Schulamt; Volksschulbehörde | nein |
| Gültig ab | Datum JJJJ-MM-TT (Excel auch TT.MM.JJJJ) | 2026-08-01 | nein |
| Gültig bis | Datum JJJJ-MM-TT (Excel auch TT.MM.JJJJ) | 2027-07-31 | nein |
| Aktiv | ja \| nein | ja | ja (Vorgabe ja) |
| Recherche | KI-unterstützt \| geprüft \| leer | KI-unterstützt | nein |

Übersetzungen (freiwillig): «Abkürzung (FR)», «Bezeichnung (FR)», «Kurzbeschreibung (FR)», «Beschreibung (FR)», «Abkürzung (IT)», «Bezeichnung (IT)», «Kurzbeschreibung (IT)», «Beschreibung (IT)», «Abkürzung (EN)», «Bezeichnung (EN)», «Kurzbeschreibung (EN)», «Beschreibung (EN)».

- **Mehrfachwerte** («;»): «Kategorien», «Aliase offiziell», «Alternative Schreibweisen», «Herkunft», dazu «Suchbegriffe».
- **Status:** aktuell | historisch | zu prüfen (leer = «aktuell»).
- **Aktiv:** ja | nein (leer = ja).
- **Recherche:** KI-unterstützt (der Import setzt nur diesen Wert; «geprüft» ändert nichts).
- **Weitere Links:** «Titel | Adresse», mehrere mit «;» getrennt, Titel optional; «URL» bleibt der Hauptlink.
- **Datum:** JJJJ-MM-TT (auch TT.MM.JJJJ).
- **Offizielle Spalten** («Abkürzung offiziell», «Aliase offiziell», «Bezeichnung offiziell») bei bestehenden Begriffen nur mit dem Recht «Offizielle Felder ändern».
- CSV: UTF-8, Trennzeichen Semikolon, gleiche Spaltennamen.
<!-- generiert:ende -->

## 7. Vorlage und weitere Hilfe

- **Leere Vorlage:** https://glossary.eduksx.ch/mit-ki-recherchieren/vorlage.xlsx (alle Spalten, inkl. Übersetzungen).
- **Alle Felder erklärt:** Hilfe › Felder (https://glossary.eduksx.ch/hilfe).
- **API:** https://glossary.eduksx.ch/entwickler.

## 8. Über die API: Vorschläge einreichen (#588)

Für eine KI mit Zugriff auf das Internet (eigener Agent, Skript oder Assistent mit Werkzeugen). Die KI liest den Bestand,
recherchiert und reicht jeden neuen oder verbesserten Begriff als **Vorschlag** ein. Nichts wird direkt sichtbar: Eine
Moderatorin, ein Moderator oder ein Admin übernimmt die Vorschläge unter Administration › Vorschläge › «Gesammelt
prüfen» – auf Wunsch viele auf einmal, Feld für Feld abwählbar – als Entwurf und veröffentlicht nach der Prüfung.

### Voraussetzung

Ein **Servicekonto** mit dem Scope `glossary:proposals.create` (und `glossary:proposals.read` für den Stand), angelegt
unter Administration › Servicekonten. Das Token gehört nur in die Umgebung der KI (z. B. Variable `GLOSSARY_TOKEN`), nie
in den Prompt, in Dateien oder in den Chat.

**Über MCP (#491):** Assistenten mit MCP-Konnektor (z. B. Claude) nutzen statt der API den Server
`https://glossary.eduksx.ch/mcp` mit dem Token als `Authorization: Bearer …`. Mit dem Scope erscheinen die Werkzeuge
`glossary_propose_term`, `glossary_propose_term_change` und `glossary_get_proposal_status`; mit dem Scope
`glossary:terms.drafts` zusätzlich `glossary_get_draft` (Arbeitsstand, auch Entwürfe). Felder und Regeln wie unten.

### Ablauf

1. **Bestand lesen:** `GET /api/v1/index` (alle Begriffe kurz), `GET /api/v1/terms/{slug}` (ein Begriff vollständig),
   `GET /api/v1/categories` und `GET /api/v1/sources` (gültige Schlüssel).
2. **Lücken finden:** Begriffe ohne Kurzbeschreibung, ohne Beschreibung, ohne Hauptlink, ohne Herkunft oder ohne
   Übersetzung; Abkürzungen aus Quellen, die es noch nicht gibt.
3. **Recherchieren:** nur bei offiziellen Quellen (Kanton, Bund, Volksschulamt, Gesetze, Lehrplan). Jede Angabe muss
   belegt sein.
4. **Einreichen:** `POST /api/v1/proposals` – je Begriff ein Vorschlag, mit Header `Idempotency-Key` (neue UUID je
   Vorschlag), damit eine Wiederholung keinen zweiten Vorschlag ergibt.
5. **Stand abfragen:** `GET /api/v1/proposals/{id}` (eingereicht, Rückfrage, angenommen, abgelehnt).

### Anfrage

Neuer Begriff (ohne `term`):

```json
{
  "changes": {
    "official_abbreviation": "SSA",
    "official_name": "Schulsozialarbeit",
    "short_description": "Beratung und Unterstützung von Schülerinnen und Schülern, Eltern und Lehrpersonen an der Schule.",
    "url": "https://www.zh.ch/de/bildung/schulen/volksschule/schulsozialarbeit.html",
    "categories": ["schule"],
    "sources": ["vsa"],
    "research_basis": "ai_assisted"
  },
  "reason": "Quelle: https://www.zh.ch/… (abgerufen 03.12.2026)"
}
```

Bestehenden Begriff vervollständigen (`term` = Slug oder ID; Entwürfe nur über die ID). Nur die Felder angeben, die
sich ändern – gleiche Werte werden ignoriert:

```json
{
  "term": "sl-schulleitung",
  "changes": {
    "url": "https://www.zh.ch/de/bildung/schulen/volksschule/schulleitung.html",
    "description": "…",
    "translations": { "fr": { "name": "Direction d’école" } },
    "research_basis": "ai_assisted"
  },
  "reason": "Hauptlink und Beschreibung ergänzt; Quellen: …"
}
```

### Felder in `changes`

| Feld | Inhalt |
| ---- | ------ |
| `official_abbreviation`, `official_name` | Abkürzung, Bezeichnung (offizielle Felder: Übernahme nur mit Recht «offizielle Felder») |
| `official_aliases`, `alternative_aliases` | Listen (Array oder «a; b») |
| `short_description` | höchstens 160 Zeichen, ein Satz |
| `description` | höchstens 5000 Zeichen |
| `url` | Hauptlink (Referenz-URL), `https://…` |
| `links` | weitere Links: Liste aus `{ "url": "…", "title": "…" }` |
| `categories`, `sources` | Schlüssel aus `/api/v1/categories` bzw. `/api/v1/sources` |
| `search_terms`, `note` | Text (Notiz ist intern, nie öffentlich) |
| `status` | `current`, `historical` oder `under_review` |
| `valid_from`, `valid_until` | Datum `JJJJ-MM-TT` |
| `is_active` | `true` oder `false` |
| `translations` | Sprache → Felder `abbreviation`, `name`, `short_description`, `description` |
| `research_basis` | nur `ai_assisted`: der Begriff trägt danach das Badge «KI-unterstützt recherchiert», bis ein Mensch bestätigt |

### Prompt: neue Begriffe recherchieren

```text
Du recherchierst Begriffe für das EduKSX-Glossary (Volksschule Kanton Zürich).
1. Lies den Bestand: GET https://glossary.eduksx.ch/api/v1/index sowie /api/v1/categories und /api/v1/sources.
2. Suche zum Thema «<THEMA>» Abkürzungen und Fachbegriffe, die im Bestand fehlen (Abkürzung, Bezeichnung und Aliase
   vergleichen – keine Doppelungen).
3. Recherchiere jeden Begriff nur in offiziellen Quellen. Erfinde nichts; wenn du etwas nicht belegen kannst, lass das
   Feld weg.
4. Reiche je Begriff einen Vorschlag ein: POST https://glossary.eduksx.ch/api/v1/proposals mit
   «Authorization: Bearer $GLOSSARY_TOKEN» und «Idempotency-Key: <neue UUID>». Setze "research_basis": "ai_assisted",
   nur vorhandene Kategorie- und Herkunftsschlüssel, die Quelle als "url" und alle Quellen mit Abrufdatum in "reason".
5. Keine Personendaten, keine Texte wörtlich kopieren (eigene Worte, höchstens kurze Zitate).
6. Liste am Ende die eingereichten Vorschläge (ID, Begriff) und was du nicht belegen konntest.
```

### Prompt: bestehende Begriffe vervollständigen

```text
Du vervollständigst Einträge im EduKSX-Glossary.
1. Lies GET https://glossary.eduksx.ch/api/v1/index und wähle Begriffe der Kategorie «<KATEGORIE>», denen Hauptlink,
   Kurzbeschreibung, Beschreibung, Herkunft oder die Übersetzung <SPRACHE> fehlt (Details: GET /api/v1/terms/{slug}).
2. Recherchiere die fehlenden Angaben in offiziellen Quellen; bestehende, korrekte Angaben nicht umformulieren.
3. Reiche je Begriff einen Vorschlag ein: POST https://glossary.eduksx.ch/api/v1/proposals mit "term": "<slug>", nur den
   geänderten Feldern, "research_basis": "ai_assisted" und den Quellen in "reason" (Header wie oben).
4. Melde Widersprüche zwischen Bestand und Quelle in "reason", statt sie still zu ändern.
5. Liste am Ende die Vorschläge und die Begriffe, für die du nichts Belegbares gefunden hast.
```
