# Konzept: Auftritt (CI) und GUI-Bausteine

**Abgenommen** am 07.11.2026 (#9; DEC-015). Grundsatz des Projektverantwortlichen: Der **Auftritt** kommt anders als
im Intranet aus dem CI von MarKusSXCH; die **GUI-Bausteine** werden aus dem bestehenden Intranet übernommen und
nicht neu entwickelt.

**Nachgeführt am 24.12.2026:** Quelle der Bausteine ist heute `@eduksx/ui`, das die Bausteine des Intranets weiterführt
(EduKSX-Architektur `docs/KONZEPT-DESIGN.md` §2, für alle Module verbindlich). Die Kopien aus dem Intranet, die das
Glossary noch enthält, werden mit #866 abgelöst, ausser den Ausnahmen in der Tabelle unten.

## Zwei Quellen

| Was                                                       | Quelle (verbindlich)                                                                                                                               |
| --------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Wortmarke, Markenfarben, Schrift, Signatur, Schreibweisen | [markussxch/docs](https://github.com/MarkusKeller8200/markussxch/tree/main/docs): CI-Manual v1.0, Markenfortschreibung v1.1, EduKSX-Produktfamilie |
| Bausteine, Verhalten, Barrierefreiheit, Theme-Technik     | `@eduksx/ui` ([EduKSX-UI](https://github.com/MarkusKeller8200/EduKSX-UI), dort `docs/GUIDELINE.md`); aus dem Intranet weitergeführt                |

Das CI bestimmt **wie es aussieht**, `@eduksx/ui` **was es ist und wie es sich bedient**. Bei Widerspruch gilt für
Farben und Marke das CI, für Bedienung und Barrierefreiheit `@eduksx/ui`; Barrierefreiheit geht in beiden vor.

## GUI-Bausteine aus `@eduksx/ui`

| Teil                                                                                                                   | Herkunft heute                                                                                                                        | Status         |
| ---------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | -------------- |
| Tokens, Icons, Lucide-Symbole, Wortmarke, Umschalter (Ansicht, Vollbild, Farbschema, Kontrast), Stempel, Mail          | `@eduksx/ui` 0.16.0                                                                                                                   | 🟢 Erledigt    |
| Knöpfe, Dialoge                                                                                                        | `@eduksx/ui` 0.16.0                                                                                                                   | 🟢 Erledigt    |
| Fusszeile (`AppFooter`, EduKSX-UI #277), Entwicklermodus (`DeveloperMode`, #884)                                       | `@eduksx/ui` 0.16.0                                                                                                                   | Im Test        |
| Kopfzeile mit Handy-Menü (`AppHeader`)                                                                                 | `@eduksx/ui` 0.16.0                                                                                                                   | Im Test        |
| Tabellen Benutzer, Organisationen, Vorschläge, Quellenprüfung, Servicekonten, Zugriffe, Listen (`DataTable`)           | `@eduksx/ui` 0.16.0, ohne Export: Personendaten bzw. eigenes Recht «Exportieren»                                                      | Im Test        |
| Tabellen Begriffe, Startseite und Import-Vorschau (`data-grid`)                                                        | eigener Baustein: Suche und Filter der Seite, mehrere Gruppen je Zeile und die sichtbaren Zeilen für den Export fehlen in `DataTable` | Offen (#866)   |
| Fenster «Erscheinungsbild» mit Stil und Theme (`AppearanceDialog`, #915)                                               | `@eduksx/ui` 0.16.0, Vorgabe Klassisch                                                                                                | Im Test        |
| Hinweise, Karten, Labels ohne eigene Farbe                                                                             | `@eduksx/ui` 0.16.0                                                                                                                   | Im Test        |
| Labels in Palettenfarbe (`ColorBadge`)                                                                                 | eigener Baustein in der Form von `@eduksx/ui`: `ValueBadge` kennt weder CI- noch Statusfarben und kein `title`                        | Eigene bleiben |
| Formularfelder, Tooltip der Symbol-Knöpfe, Seite `/sitemap`                                                            | `@eduksx/ui` 0.16.0; einzelne Radio- und Kontrollfelder in Vorschautabellen bleiben Felder des Browsers                               | Im Test        |
| Export-Menü, Ansichtswahl, Ansichtsmenü der Begriffe, Auswahl im PDF-Dialog (`DropdownMenu`, `ToggleGroup`, `Popover`) | `@eduksx/ui` 0.16.0                                                                                                                   | Im Test        |

Neue Oberflächen nehmen den Baustein aus `@eduksx/ui`, wenn es ihn dort gibt.

## Übernahme aus dem Intranet (Stand 07.11.2026)

Regeln für die Kopien, die es noch gibt:

- Übernommen werden die shadcn/Radix-Bausteine unter `components/ui/` (Button, Formular, Dialog, Tabs, Badge,
  Karte, Tooltip, Hover-Karte, Befehlspalette …), die **Tabelle** `data-grid` (Suche, Filter, Gruppierung,
  Bearbeiten in der Zelle), der Baustein **«Begriff»** (`term.tsx`, `term-text.tsx`), `theme-scope.tsx`, die
  Layouts (Seitenleiste, Kopf) und die Glossar-Seiten (`pages/glossary/*`) als Ausgangspunkt.
- Die Bausteine bleiben **farbneutral**: Farben nur über Farbwerte (`bg-primary`, `text-muted-foreground` …), nie
  fest im Code – so wie im Intranet vorgeschrieben. Darum genügt für das neue Aussehen ein eigener Satz Farbwerte.
- **Übernahme als Kopie mit Herkunft** (abgenommen): Jede übernommene Datei bekommt einen Kopfkommentar
  `Übernommen aus sek-intranet <Pfad> @ <Commit>`; eine Liste in `docs/UEBERNAHME-INTRANET.md` hält Datei,
  Version und Abweichung fest. Verbesserungen fliessen als Issue in beide Projekte. Später, wenn mehrere EduKSX-
  Projekte dieselben Bausteine nutzen (Codex), ein gemeinsames Paket prüfen (eigenes Repository als npm-Paket).
- **Vor der Übernahme:** Rechte- und Lizenzprüfung (Konzept, offener Entscheid 3), weil das Intranet privat ist
  und das Glossar öffentlich. Keine Namen, Texte oder Daten der Schule, kein SekBülach-Branding, keine
  Intranet-spezifischen Pfade oder Rechte in den übernommenen Dateien.

## Auftritt nach CI MarKusSXCH

### Wortmarke

- **EduKSX-Glossary** genau so geschrieben: `E` violett, `du` neutral, `K` orange, `SX` blau, `-Glossary` neutral
  (Markenfortschreibung v1.1).
- Neuer Baustein **`BrandWordmark`** nach dem Komponentenkontrakt des CI-Manuals (Abschnitt 10): Schlüssel
  `education` plus Produktzusatz, Segmente aus der YAML-Spezifikation, `aria-label` mit dem ganzen Namen, Segmente
  dekorativ, Farben nur über Tokens. Der einzige neue Baustein; er gehört in die GUI-Prototypen des Intranets
  zurückgemeldet. Seit #708 (18.12.2026) kommt er aus `@eduksx/ui`; die Wortmarke gilt als Logo (WCAG 1.4.3, keine
  Kontrastanforderung, `data-wortmarke`, EduKSX-UI KONZEPT-MARKE 5.1), der Endtest nimmt sie von `color-contrast` aus.
- Fusszeile: `AppFooter` mit den Pflichtlinks nach EduKSX-UI GUIDELINE §4.1 und «Developed by MarKusSXCH», Link auf
  markussx.ch/eduksx. Kein Arbeitgeber im öffentlichen Auftritt. Ko-fi (W12) ist ein
  einfacher Link nach aussen, ohne eingebundenes Skript; `GLOSSARY_SPONSOR_URL` leer blendet ihn aus (#767).
- Kein selbst erfundenes Favicon/Signet; bis zur Freigabe eines Signets ein neutrales Platzhalter-Favicon.

### Farben

Markenfarben gemäss CI; für Bedienelemente kontrastgeprüfte **funktionale** Töne (CI-Manual Abschnitt 2 und 5:
EduKSX hat Orange als primären UI-Akzent, Blau und Violett ergänzend). Kontraste nach WCAG berechnet.

| Farbwert (wie Intranet)               | Hell                              | Dunkel                            | Prüfung                                                                                   |
| ------------------------------------- | --------------------------------- | --------------------------------- | ----------------------------------------------------------------------------------------- |
| `--brand-violet/-orange/-blue`        | `#7952B3` / `#FF8A00` / `#007EBB` | `#B59AFF` / `#FF8A00` / `#32B8F2` | nur Wortmarke und Akzente                                                                 |
| `--background`, `--card`              | `#FFFFFF`                         | `#151B24`                         |                                                                                           |
| `--foreground`                        | `#222222`                         | `#F2F5F8`                         | 15.9 : 1                                                                                  |
| `--muted-foreground`                  | `#5A6678`                         | `#AAB6C7`                         | 5.37 : 1 auf `--muted` / 6.96 : 1 – CI-Wert `#64748B` erreicht auf `--muted` nur 4.39 : 1 |
| `--primary` (Hauptknopf)              | `#FF8A00`                         | `#FF8A00`                         | Orange als Fläche                                                                         |
| `--primary-mark` (dünne Markierungen) | `#D97400`                         | `#FF8A00`                         | Striche, Rahmen, Auswahl ohne Schrift, mind. 3 : 1 (EduKSX-Architektur DS19)              |
| `--primary-foreground`                | `#222222`                         | `#151B24`                         | 6.73 : 1 / 7.32 : 1 – **dunkle Schrift auf Orange**, nie weiss (2.36 : 1)                 |
| Links (`--link`), `--ring` (Fokus)    | `#0272AD`                         | `#32B8F2`                         | 5.23 : 1 / 7.64 : 1                                                                       |
| `--term-underline`                    | `#7952B3`                         | `#B59AFF`                         | Linie, mind. 3 : 1                                                                        |
| Status (Erfolg, Warnung, Fehler)      | wie Intranet                      | wie Intranet                      | nicht durch Markenfarben ersetzen                                                         |

Befunde aus der Prüfung:

- **Orange `#FF8A00` auf Weiss** hat nur 2.36 : 1 – nie als Schrift oder als einziger Hinweis; als Knopffläche mit
  dunkler Schrift (6.73 : 1).
- **Blau `#007EBB` auf Weiss** liegt mit 4.47 : 1 knapp unter AA (4.5 : 1) für normalen Text. Für Links und
  Fliesstext darum der funktionale Ton `#0272AD` (5.23 : 1, gleicher Ton wie die Hauptfarbe im Intranet); `#007EBB`
  bleibt für die Wortmarke und grosse Schrift.
- **Sekundärtext `#64748B`** (CI: «ggf. prüfen») hat auf Weiss 4.76 : 1, auf der grauen Fläche `--muted` aber nur
  4.39 : 1; darum `#5A6678`.
- Shadcn-Variante «Link» des Buttons nutzt im Intranet `text-primary`; im Glossary `text-link` (Orange als Schrift
  wäre zu schwach).
- Die Warnfarbe des Intranets (`#a35a00`) liegt nahe am Marken-Orange; Warnungen immer mit Symbol und Text.

### Schrift und Formen

- Schrift **Inter** (CI), Fallback `system-ui, sans-serif`; selbst gehostet, kein Google-Fonts-Abruf. Wortmarke
  600–700, Fliesstext 400–500. Das Intranet nutzt Open Sans – nur dieser Farbwert (`--font-sans`) weicht ab.
- **Stile (#915):** Vorgabe Klassisch; wählbar Campus und Bühne mit der Titelschrift **Space Grotesk**, ebenfalls selbst
  gehostet. Den Hintergrund der Seite färbt der Stil am `body`: keine deckende Fläche über der ganzen Seite, stehende
  Leisten nehmen `bg-seite`.
- Radius, Abstände, Schatten und Grössen wie im Intranet (`--radius` usw.).
- Hell/Dunkel wie im Intranet (Klasse `dark`); die Wortmarke wechselt nur zwischen den zwei CI-Varianten.

### Seiten

- Kopf: Wortmarke EduKSX-Glossary, Suche, Hell/Dunkel; öffentlich ohne Seitenleiste, Redaktion mit Seitenleiste
  wie im Intranet.
- Hinweis «In Entwicklung», solange 0.x (Markenfortschreibung v1.1: keine erfundenen Releases oder Versprechen).

## Seitenbreite und Lesebreite (DEC-023, beschlossen 07.11.2026)

Angelehnt an die Container-Breiten von Bootstrap 5 (lg 960 px, xl 1140 px, xxl 1320 px):

| Ansicht (#76)                                             | Breite                    | Verwendung                                    |
| --------------------------------------------------------- | ------------------------- | --------------------------------------------- |
| Mobil                                                     | 384 px (`max-w-sm`)       | Prüfen der mobilen Darstellung                |
| Darstellungsoptimiert (Standard, früher «Desktop schmal») | 1152 px (`max-w-6xl`)     | Website und Administration einheitlich (≈ xl) |
| Breit (#144)                                              | 1536 px (`max-w-[96rem]`) | grössere Bildschirme                          |
| Voll                                                      | volle Fensterbreite       | grosse Tabellen                               |

Darstellungsoptimierte Seiten (Detailseite eines Begriffs, Konto, Anmeldung, Vorschlagsformular, Formulare der
Administration) bleiben bei «Breit» und «Voll» auf 1152 px und zentriert (#144, `isOptimizedPage` in
`hooks/use-view-width.tsx`). Ansicht und Farbschema sind Symbol-Knöpfe mit Tooltip; «Voll» und «System» haben eigene
Symbole (#142). Die Kopfzeile ist auf Website und Administration gleich (#146): Titel, Wechsel Website/Administration,
Ansicht, Farbschema, Person mit Rolle bzw. «Gast», Anmelden/Abmelden.

- **Fliesstext** (Beschreibung auf der Detailseite) auf Lesebreite
  begrenzen: `max-w-prose`, etwa 65 Zeichen pro Zeile (Richtwert 60–75). Versionen, Datenschutz und Rechtliches
  nutzen die ganze Seitenbreite wie die übrigen Seiten (Wunsch 08.11.2026, #127).
- **Listen, Tabellen und kurze Hinweise** unter Seitentiteln nutzen die volle Seitenbreite (#89).
- Vorher hatte die Website 1024 px und die Administration 1152 px, ohne festgehaltenen Grund. Umsetzung: #99.

## Prüfung

- Abnahmecheckliste des CI-Manuals (Abschnitt 13) als Punkte in der PR-Vorlage bzw. als Test: exakte Wortmarke,
  Segmentfarben, hell/dunkel, Kontrast.
- Kontrastprüfung der Farbwerte automatisch in der CI (gleiche Paare wie im Farbkonzept des Intranets).
- **Umgesetzt (#63):** `tests/Unit/ContrastTest.php` prüft die Farbpaare aus `resources/css/app.css` hell und dunkel
  (Text ≥ 4.5 : 1, Linien und Fokus ≥ 3 : 1); die PR-Vorlage enthält die Punkte Wortmarke, Segmentfarben,
  hell/dunkel, Kontrast und Palette.
- **Farbkonzept (#77, #91, #92):** Palette aus dem Intranet (`resources/js/lib/colors.ts`). Abweichung: Der Eintrag
  `brand` nutzt hier `--info` (Blau), weil das Markenorange (`--brand-orange`) als Schrift nur 2.36 : 1 erreicht.
  Status: aktuell grün, zu prüfen orange (Warnung), historisch grau; veröffentlicht «V<Revision>» blau, Entwurf
  orange, zusammengeführt violett.
- **CI-Farben in der Farbwahl (#107):** «Violett (CI)», «Orange (CI)», «Blau (CI)» zusätzlich zur Palette. Violett und
  Blau als zarte Fläche mit Schrift in Violett bzw. Link-Blau, Orange als Fläche mit dunkler Schrift; Kontrast hell und
  dunkel im ContrastTest. Die Farbwahl zeigt alle Farben als Labels (statt Dropdown).

## Offen

- Signet/Favicon (CI: separat zu entwickeln und freizugeben).
