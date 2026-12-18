// Endtest (#683, KONZEPT-QUALITAET §4a, Prüfstufe 2): Hauptabläufe im Browser, je Rolle ein Durchlauf, und
// Barrierefreiheit mit axe-core (WCAG 2.1 AA) auf jeder geöffneten Seite, je Desktop und Mobil. Läuft nur gegen die
// Testinstanz mit erfundenen Daten und den Testkonten (Anmeldung wie scripts/doku-bilder.mjs über POST /doku/anmelden
// mit DOKU_LOGIN_TOKEN), nie gegen eine Instanz mit echten Personendaten. Die Abläufe lesen nur; sie senden kein
// Formular ab.
//
// Aufruf: node scripts/endtest.mjs [--ziel https://…] [--nur ablauf1,ablauf2] [--axe-bekannt] [--bericht datei.json]
//   --axe-bekannt  schreibt die heutigen Funde nach tests/endtest/axe-bekannt.json (bekannte Funde scheitern nicht)
// Ende mit 1 bei einem Fehler im Ablauf, bei einem neuen axe-Fund (serious, critical) oder wenn ein Ablauf mit
// Anmeldung ohne DOKU_LOGIN_TOKEN nicht laufen konnte (ausser mit --ohne-anmeldung).
// Braucht Playwright mit Chromium und axe-core (im Workflow endtest.yml installiert, nicht Teil der Anwendung).
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const axeQuelle = readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const config = JSON.parse(
    readFileSync(join(root, 'tests/endtest/ablaeufe.json'), 'utf8'),
);
const bekanntDatei = join(root, 'tests/endtest/axe-bekannt.json');
const bekannt = JSON.parse(readFileSync(bekanntDatei, 'utf8'));
const arg = (name) => {
    const i = process.argv.indexOf(`--${name}`);
    return i > 0 ? process.argv[i + 1] : undefined;
};
const schalter = (name) => process.argv.includes(`--${name}`);
const ziel = (arg('ziel') ?? process.env.ENDTEST_ZIEL ?? config.ziel).replace(
    /\/$/,
    '',
);
const token = process.env.DOKU_LOGIN_TOKEN ?? '';
const nur = arg('nur')?.split(',');
const groessen = {
    desktop: { viewport: { width: 1280, height: 800 } },
    mobil: {
        viewport: { width: 390, height: 844 },
        isMobile: true,
        hasTouch: true,
    },
};

const ohneHinweise = () => {
    localStorage.setItem('cookie-notice', '1');
    localStorage.setItem('glossary.app-hinweis', 'aus');
};

// Öffnet eine Seite und meldet den HTTP-Status; Seiten mit dauernden Verbindungen werden nie «ruhig»
const laden = async (page, url) => {
    let antwort;
    try {
        antwort = await page.goto(url, {
            waitUntil: 'networkidle',
            timeout: 15000,
        });
    } catch {
        antwort = await page.goto(url, { waitUntil: 'load' });
        await page.waitForTimeout(2000);
    }
    return antwort?.status() ?? 0;
};

const begriffLink = 'main a[href^="/begriffe/"]';
const ersterBegriff = async (page) => {
    const link = page.locator(begriffLink).first();
    try {
        await link.waitFor({ state: 'visible', timeout: 5000 });
    } catch {
        throw new Error(
            'kein Begriff auf der Startseite (Testdaten vorhanden?)',
        );
    }
    return link;
};

// axe-core auf der geladenen Seite: Funde mit Schwere serious oder critical, Regel-ID → betroffene Elemente
const axeFunde = async (page) => {
    if (!(await page.evaluate(() => 'axe' in window))) {
        await page.addScriptTag({ content: axeQuelle });
    }
    const ergebnis = await page.evaluate(async () => {
        const res = await window.axe.run(document, {
            runOnly: {
                type: 'tag',
                values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'],
            },
        });
        // Selektoren der Funde innerhalb der Wortmarke (im Browser auflösen, ausserhalb gibt es kein DOM)
        const logo = res.violations
            .flatMap((v) => v.nodes)
            .map((n) => n.target)
            .filter(
                (t) =>
                    t.every((s) => typeof s === 'string') &&
                    document
                        .querySelector(t.join(' '))
                        ?.closest('[data-wortmarke]'),
            )
            .map((t) => t.join(' '));

        return { violations: res.violations, logo };
    });
    // Wortmarke = Logo: keine Kontrastanforderung (WCAG 1.4.3; EduKSX-UI KONZEPT-MARKE 5.1, `data-wortmarke`, #708)
    const logo = new Set(ergebnis.logo);
    // je Regel bis zu drei betroffene Elemente (CSS-Selektor), damit der Fund auffindbar ist
    return Object.fromEntries(
        ergebnis.violations
            .map((v) => ({
                ...v,
                nodes:
                    v.id === 'color-contrast'
                        ? v.nodes.filter((n) => !logo.has(n.target.join(' ')))
                        : v.nodes,
            }))
            .filter((v) => v.nodes.length > 0)
            .filter((v) => ['serious', 'critical'].includes(v.impact))
            .map((v) => [
                v.id,
                v.nodes.slice(0, 3).map((n) => n.target.join(' ')),
            ])
            .toSorted(([a], [b]) => a.localeCompare(b)),
    );
};

const ablaeufe = config.ablaeufe.filter((a) => !nur || nur.includes(a.name));
const fehler = [];
const uebersprungen = [];
const ausgelassen = [];
const funde = {};
const elemente = {};
const geprueft = [];

const browser = await chromium.launch();
try {
    for (const [groesse, optionen] of Object.entries(groessen)) {
        for (const ablauf of ablaeufe) {
            const rolle = ablauf.rolle ?? '';
            if (rolle !== '' && !token) {
                uebersprungen.push(`${ablauf.name} (${groesse})`);
                continue;
            }
            const context = await browser.newContext({
                ...optionen,
                locale: 'de-CH',
                colorScheme: 'light',
            });
            await context.addInitScript(ohneHinweise);
            if (rolle !== '') {
                const anmelden = () =>
                    context.request.post(`${ziel}/doku/anmelden`, {
                        headers: { 'X-Doku-Token': token },
                        form: { rolle },
                    });
                let antwort = await anmelden();
                if (antwort.status() === 429) {
                    // Drosselung der Anmeldung: einmal warten und wiederholen
                    const warten = Math.min(
                        Number(antwort.headers()['retry-after'] ?? 60) || 60,
                        65,
                    );
                    await new Promise((r) => setTimeout(r, warten * 1000));
                    antwort = await anmelden();
                }
                if (antwort.status() !== 204) {
                    fehler.push(
                        `${ablauf.name} (${groesse}): Anmeldung als ${rolle} fehlgeschlagen (${antwort.status()})`,
                    );
                    await context.close();
                    continue;
                }
            }
            const page = await context.newPage();
            const seitenfehler = [];
            page.on('pageerror', (e) =>
                seitenfehler.push(
                    `${new URL(page.url()).pathname}: ${e.message}`,
                ),
            );
            for (const schritt of ablauf.schritte) {
                const ort = `${ablauf.name} (${groesse})`;
                try {
                    if (schritt.suche) {
                        // das erste Wort des ersten Begriffs eintippen: er muss in der Liste bleiben
                        const erster = await ersterBegriff(page);
                        const href = await erster.getAttribute('href');
                        // gesucht wird über die Bezeichnung (letztes Element mit translate="no" im Link); in den
                        // Kacheln (Handy) trägt der Link selbst translate="no" und hat kein solches Kind (#728)
                        const kinder = erster.locator('[translate="no"]');
                        const bezeichnung =
                            (await kinder.count()) > 0
                                ? await kinder.last().innerText()
                                : await erster.innerText();
                        const text = bezeichnung.trim().split(/\s+/)[0];
                        await page.fill(schritt.suche, text);
                        await page
                            .locator(`main a[href="${href}"]`)
                            .first()
                            .waitFor({ state: 'visible', timeout: 5000 });
                        continue;
                    }
                    let pfad = schritt.oeffne;
                    if (pfad === '{erster-begriff}') {
                        if (new URL(page.url()).pathname !== '/') {
                            await laden(page, `${ziel}/`);
                        }
                        pfad = await (
                            await ersterBegriff(page)
                        ).getAttribute('href');
                    }
                    const status = await laden(page, `${ziel}${pfad}`);
                    if (status === 404 && schritt.optional) {
                        ausgelassen.push(`${ort}: ${pfad}`);
                        console.log(
                            `--  ${ort}  ${pfad}  auf dieser Instanz ausgeschaltet`,
                        );
                        continue;
                    }
                    if (status >= 400 || status === 0) {
                        throw new Error(`HTTP ${status}`);
                    }
                    const gelandet = new URL(page.url()).pathname;
                    if (gelandet === '/anmelden' && pfad !== '/anmelden') {
                        throw new Error('zur Anmeldung umgeleitet');
                    }
                    await page
                        .locator(schritt.erwarte ?? 'main h1')
                        .first()
                        .waitFor({ state: 'visible', timeout: 5000 });
                    const schluessel = `${groesse}${schritt.oeffne === '{erster-begriff}' ? '/begriffe/{begriff}' : pfad}${rolle ? ` [${rolle}]` : ''}`;
                    geprueft.push(schluessel);
                    const gefunden = await axeFunde(page);
                    const regeln = Object.keys(gefunden);
                    if (regeln.length > 0) {
                        funde[schluessel] = regeln;
                        elemente[schluessel] = gefunden;
                    }
                    console.log(
                        `ok  ${ort}  ${pfad}${regeln.length ? `  axe: ${regeln.join(', ')}` : ''}`,
                    );
                } catch (e) {
                    fehler.push(
                        `${ort}: ${schritt.oeffne ?? 'Suche'}: ${e.message.split('\n')[0]}`,
                    );
                }
            }
            for (const meldung of seitenfehler) {
                fehler.push(
                    `${ablauf.name} (${groesse}): Fehler im Browser: ${meldung}`,
                );
            }
            await context.close();
        }
    }
} finally {
    await browser.close();
}

// Abgleich mit den bekannten Funden: neue scheitern, erledigte Einträge werden nur gemeldet
const neu = [];
const erledigt = [];
for (const [ort, regeln] of Object.entries(funde)) {
    for (const regel of regeln) {
        if (!(bekannt[ort] ?? []).includes(regel)) {
            neu.push(`${ort}: ${regel}`);
        }
    }
}
for (const [ort, regeln] of Object.entries(bekannt)) {
    if (!geprueft.includes(ort)) {
        continue;
    }
    for (const regel of regeln) {
        if (!(funde[ort] ?? []).includes(regel)) {
            erledigt.push(`${ort}: ${regel}`);
        }
    }
}

if (schalter('axe-bekannt')) {
    const sortiert = Object.fromEntries(
        Object.entries({ ...bekannt, ...funde })
            .filter(([ort]) => !geprueft.includes(ort) || funde[ort])
            .sort(([a], [b]) => a.localeCompare(b)),
    );
    writeFileSync(bekanntDatei, `${JSON.stringify(sortiert, null, 4)}\n`);
    console.log(
        `Bekannte Funde geschrieben (${Object.values(sortiert).flat().length} Einträge): ${bekanntDatei}`,
    );
}
const bericht = {
    ziel,
    geprueft,
    fehler,
    uebersprungen,
    ausgelassen,
    funde,
    elemente,
    neu,
    erledigt,
};
if (arg('bericht')) {
    writeFileSync(arg('bericht'), `${JSON.stringify(bericht, null, 2)}\n`);
}
for (const zeile of erledigt) {
    console.log(
        `Hinweis: bekannter Fund ist behoben, Eintrag entfernen: ${zeile}`,
    );
}
for (const zeile of neu) {
    console.error(`Neuer axe-Fund: ${zeile}`);
}
for (const zeile of fehler) {
    console.error(`Fehler: ${zeile}`);
}
if (uebersprungen.length > 0) {
    console.error(
        `DOKU_LOGIN_TOKEN fehlt, nicht gelaufen: ${uebersprungen.join(', ')}`,
    );
}
console.log(
    `${geprueft.length} Seiten geprüft, ${fehler.length} Fehler, ${neu.length} neue axe-Funde.`,
);
const unvollstaendig = uebersprungen.length > 0 && !schalter('ohne-anmeldung');
const axeRot = neu.length > 0 && !schalter('axe-bekannt');
process.exit(fehler.length > 0 || axeRot || unvollstaendig ? 1 : 0);
