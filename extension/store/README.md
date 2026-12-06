# Browsererweiterung in den Stores (#386)

Texte, Bilder und Angaben für Chrome Web Store, Microsoft Edge Add-ons und Firefox Add-ons (AMO). Den Upload bei einem
neuen Release übernimmt `.github/workflows/extension.yml` (Job «stores», Skript `scripts/extension-stores.sh`). Einen
Store bedient der Workflow erst, wenn dessen Secrets eingetragen sind. Fehlen sie, überspringt er den Store mit einem
Hinweis.

## Einmalig durch Projektverantwortliche:n

| Store   | Konto                                                                                | Erste Version                                                                                                      |
| ------- | ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------ |
| Chrome  | [Developer Dashboard](https://chrome.google.com/webstore/devconsole), einmalig 5 USD | ZIP von Hand hochladen, Angaben unten ausfüllen, zur Prüfung einreichen. Die API kann keine neuen Einträge anlegen |
| Edge    | [Partner Center](https://partner.microsoft.com/dashboard/microsoftedge), gratis      | ZIP von Hand hochladen, Angaben ausfüllen, einreichen                                                              |
| Firefox | [AMO Developer Hub](https://addons.mozilla.org/developers/), gratis                  | geht über den Workflow (Metadaten aus `amo-metadata.json`) oder von Hand                                           |

Danach Secrets bzw. Variablen im Repository eintragen (Settings › Secrets and variables › Actions). Am besten in der
Umgebung **`browser-stores`**: Dort lässt sich zusätzlich eine Freigabe vor jedem Upload verlangen.

| Store   | Secrets                                                            | Variablen (nicht geheim)                                                                 | Woher                                                                                                                                            |
| ------- | ------------------------------------------------------------------ | ---------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Chrome  | `CHROME_CLIENT_ID`, `CHROME_CLIENT_SECRET`, `CHROME_REFRESH_TOKEN` | im Workflow eingetragen (übersteuerbar mit `CHROME_PUBLISHER_ID`, `CHROME_EXTENSION_ID`) | Google Cloud: «Chrome Web Store API» aktivieren, OAuth-Client, Refresh-Token über den OAuth Playground; Publisher-ID im Dashboard unter Settings |
| Edge    | `EDGE_CLIENT_ID`, `EDGE_API_KEY`                                   | `EDGE_PRODUCT_ID`                                                                        | Partner Center › Microsoft Edge › Publish API › «Create API credentials»                                                                         |
| Firefox | `AMO_JWT_ISSUER`, `AMO_JWT_SECRET`                                 | `AMO_LICENSE` = `MIT`                                                                    | [API-Schlüssel](https://addons.mozilla.org/developers/addon/api/key/)                                                                            |

**Lizenz für AMO:** Die Erweiterung steht wie der Kern `glossary-highlighter` unter **MIT** (Bibliothek nach DEC-040,
`LICENSE` in der ZIP). Variable `AMO_LICENSE` = `MIT`.

**Zuerst nur ein Store (#636):** Die Variable `EXTENSION_STORES` (z. B. `chrome`) bzw. beim Start von Hand die Eingabe
«stores» wählt die Stores; ohne Angabe alle drei. Beispiel: `EXTENSION_STORES` = `chrome` setzen, Release erstellen,
im Chrome Web Store testen; danach den Workflow `extension` von Hand starten mit Tag, «erneut» und «stores» =
`edge firefox`, zum Schluss die Variable wieder löschen.

Ablauf bei jedem Release: Der Workflow hängt die ZIP an das Release (#385). In jeden eingerichteten Store lädt er sie nur,
wenn die Version der Erweiterung neuer ist als beim vorherigen Release (#568), also bei neuer Funktion oder
Fehlerbehebung an der Erweiterung. Edge erhält eine eigene ZIP ohne `background.scripts` (#545), die Edge sonst ablehnt. Chrome und Edge reichen
sie zur Prüfung ein und veröffentlichen sie danach. Firefox erhält zusätzlich den
Quellcode des Tags, weil der Code gebündelt und verkleinert ist. Betas erreichen die Stores nicht: Der Workflow nimmt
nur das neueste Release, und Betas sind Vorabversionen. Von Hand: Actions › extension › «Run workflow».

Chrome Web Store: Item `pglomjiinimdmmdfefchcghjahhkokmf`, öffentlich nach der ersten Prüfung unter
`https://chromewebstore.google.com/detail/pglomjiinimdmmdfefchcghjahhkokmf`.

## Angaben für die Store-Einträge (de)

**Name:** EduKSX-Glossary

**Kurzbeschreibung** (Chrome höchstens 132 Zeichen, AMO 250):

> Erklärt Abkürzungen und Begriffe aus Schule und Verwaltung direkt auf Webseiten. Die Suche läuft nur im Browser.

**Beschreibung:**

> Elternbrief, Lehrplan oder Verordnung voller Abkürzungen? EduKSX-Glossary erklärt Begriffe aus Schule, Bildung und
> Verwaltung direkt dort, wo sie stehen. Erkannte Abkürzungen werden fein gepunktet unterstrichen. Fährt man mit der Maus
> darüber oder springt mit der Tabulatortaste hin, erscheint eine kurze Erklärung mit Bezeichnung, Kurztext und Link ins
> Glossary.
>
> So funktioniert es:
> • Symbol der Erweiterung anklicken und «Auf dieser Seite hervorheben» wählen. Nochmals klicken schaltet aus.
> • Für Websites, die Sie oft besuchen, «Auf dieser Website immer» wählen.
> • In den Einstellungen lassen sich die erste Fundstelle, ausgeschriebene Bezeichnungen und Kategorien wählen.
>
> • Fehlt ein Begriff oder ist eine Erklärung falsch: Wort markieren, Rechtsklick «An EduKSX-Glossary senden». Die
> Redaktion prüft jede Meldung.
>
> Datenschutz: Inhalte der besuchten Seiten verlassen den Browser nicht. Die Erweiterung lädt höchstens einmal täglich
> den öffentlichen Index von glossary.eduksx.ch und sucht lokal. Nur wenn Sie selbst einen Begriff melden und im Dialog
> bestätigen, gehen das markierte Wort, Ihr freiwilliger Kommentar und die Adresse der Seite an glossary.eduksx.ch.
> Die Erweiterung setzt keine Cookies, zeichnet nichts auf und braucht kein Konto.
>
> Die Begriffe stammen aus dem EduKSX-Glossary (glossary.eduksx.ch, Daten unter CC BY 4.0).

**Kategorie:** Chrome «Tools» bzw. «Bildung», Edge «Productivity», Firefox «Language Support» (AMO erlaubt «Other»
nicht zusammen mit einer anderen Kategorie, #551).

**Sprache:** Deutsch (Schweiz). **Website:** `https://glossary.eduksx.ch/entwickler`. **Support:**
`https://glossary.eduksx.ch/hilfe`. **Datenschutzerklärung:** `https://glossary.eduksx.ch/datenschutz`.

**Bilder:** Store-Icon 128×128 aus `extension/icons/icon-128.png`. Screenshot 1280×800 in `screenshots/`. Er zeigt eine
Beispielseite mit Erklärbox; das Hervorheben sieht gleich aus wie in der Erweiterung. Neu aufnehmen: `beispielseite.html`
mit `public/embed/v1/glossary.js` und dem Index lokal ausliefern, dann `node screenshots/aufnahme.mjs <ziel.png>`
(braucht `puppeteer-core` und Chrome).

### Datenschutzangaben

**Einziger Zweck** (Chrome «Single purpose»): Begriffe und Abkürzungen auf Webseiten erkennen und erklären; fehlende
bzw. falsch erklärte Begriffe dem Glossary melden.

**Begründung der Berechtigungen:**

| Berechtigung                         | Begründung                                                                                                  |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------- |
| `storage`                            | Einstellungen und den zwischengespeicherten Index der Begriffe speichern                                    |
| `activeTab`                          | Nur nach einem Klick im Menü die aktuelle Seite durchsuchen, ohne dauernde Berechtigung                     |
| `scripting`                          | Das Script zum Hervorheben in die Seite laden, die der Nutzer gewählt hat                                   |
| `contextMenus`                       | Eintrag «An EduKSX-Glossary senden» für markierten Text (Begriff melden, #480)                              |
| Host `https://glossary.eduksx.ch/*`  | Öffentlichen Index der Begriffe laden (`/api/v1/index`)                                                     |
| optional `https://*/*`, `http://*/*` | Nur wenn der Nutzer «Auf dieser Website immer» wählt, und dann nur für diese Website; jederzeit widerrufbar |

**Remote Code:** nein, alles ist im Paket gebündelt (Manifest V3).

**Datennutzung** (Chrome «Data usage», Edge sinngemäss): Beim Hervorheben werden **keine** Daten erhoben. Nur wenn der
Nutzer ausdrücklich «An EduKSX-Glossary senden» bzw. «Erklärung falsch?» wählt und im Dialog bestätigt, gehen das
markierte Wort, ein freiwilliger Kommentar und die Adresse der Seite an glossary.eduksx.ch (#480). Ist der Nutzer im
Glossary angemeldet, wird die Meldung seinem Konto zugeordnet. Die Zählung der Aufrufe (#495) hängt nur «via=erweiterung»
an Links ins Glossary, ohne Kennung.

- **Chrome** (Datenschutzpraktiken): ankreuzen **«Website-Inhalte»** (markierter Text, Kommentar) und **«Webprotokoll»**
  (Adresse der Seite beim Melden); alle übrigen Kategorien nein. Die drei Bestätigungen (kein Verkauf an Dritte, keine
  Nutzung ausserhalb des einzigen Zwecks, nicht für Kreditwürdigkeit) bestätigen.
- **Edge:** dieselben Angaben; Datenschutzerklärung `https://glossary.eduksx.ch/datenschutz`.
- **Firefox:** `data_collection_permissions` mit `required: ["none"]` und `optional: ["websiteContent",
  "browsingActivity"]`. Beim ersten «An EduKSX-Glossary senden» fragt Firefox nach der Zustimmung; ohne Zustimmung
  sendet die Erweiterung nichts (#400).

**Firefox:** Die Datenzustimmung gilt ab Firefox 140 (`strict_min_version`). Für die
Prüfung gilt: Quellcode im Repository, Build mit `npm ci && node scripts/build-extension.mjs` (Node 22). Dieser Hinweis
steht auch in `amo-metadata.json`.
