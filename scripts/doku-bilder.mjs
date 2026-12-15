// Bildschirmfotos für die Anleitung (#671, docs/KONZEPT-DOKU.md): fotografiert die Seiten aus hilfe/bilder.json
// je Desktop und Mobil, nach hilfe/bilder/<name>-desktop.png und <name>-mobil.png. Öffentliche Seiten kommen von prod
// (nur veröffentlichte Begriffe), Seiten mit «rolle» von test mit den Testkonten (E6, E7): Anmeldung über
// POST /doku/anmelden mit DOKU_LOGIN_TOKEN (Secret, gleich wie GLOSSARY_DOKU_LOGIN_TOKEN auf test). Ohne Token werden
// diese Bilder übersprungen.
//
// Aufruf: node scripts/doku-bilder.mjs [--basis https://…] [--angemeldet https://…] [--nur name1,name2]
// Braucht Playwright mit Chromium (im Workflow doku-bilder.yml installiert, nicht Teil der Anwendung).
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

// über require, damit auch eine global installierte Playwright-Version gefunden wird
const { chromium } = createRequire(import.meta.url)('playwright');

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const config = JSON.parse(
    readFileSync(join(root, 'hilfe/bilder.json'), 'utf8'),
);
const arg = (name) => {
    const i = process.argv.indexOf(`--${name}`);
    return i > 0 ? process.argv[i + 1] : undefined;
};
const basis = (
    arg('basis') ??
    process.env.DOKU_BASIS ??
    config.oeffentlich
).replace(/\/$/, '');
const angemeldet = (
    arg('angemeldet') ??
    process.env.DOKU_ANGEMELDET ??
    config.angemeldet
).replace(/\/$/, '');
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

// Hinweise, die sonst auf jedem Bild stehen, als bereits gesehen markieren
const ohneHinweise = () => {
    localStorage.setItem('cookie-notice', '1');
    localStorage.setItem('glossary.app-hinweis', 'aus');
};

// Seiten mit dauernden Verbindungen (z. B. API-Dokumentation) werden nie «ruhig»: dann nach dem Laden kurz warten
const laden = async (page, url) => {
    try {
        await page.goto(url, { waitUntil: 'networkidle', timeout: 15000 });
    } catch {
        await page.goto(url, { waitUntil: 'load' });
        await page.waitForTimeout(2000);
    }
};

// Bilder nach Rolle (leer = ohne Anmeldung), je Rolle ein eigener Browser-Kontext mit eigener Sitzung
const gruppen = new Map();
for (const bild of config.bilder) {
    if (nur && !nur.includes(bild.name)) {
        continue;
    }
    const rolle = bild.rolle ?? '';
    gruppen.set(rolle, [...(gruppen.get(rolle) ?? []), bild]);
}
if (!token && [...gruppen.keys()].some((r) => r !== '')) {
    console.warn(
        'DOKU_LOGIN_TOKEN fehlt: Bilder mit Anmeldung werden übersprungen.',
    );
}

const browser = await chromium.launch();
let fehler = 0;
try {
    for (const [groesse, optionen] of Object.entries(groessen)) {
        for (const [rolle, bilder] of gruppen) {
            if (rolle !== '' && !token) {
                continue;
            }
            const ziel = rolle === '' ? basis : angemeldet;
            const context = await browser.newContext({
                ...optionen,
                locale: 'de-CH',
                colorScheme: 'light',
            });
            await context.addInitScript(ohneHinweise);
            if (rolle !== '') {
                const antwort = await context.request.post(
                    `${ziel}/doku/anmelden`,
                    {
                        headers: { 'X-Doku-Token': token },
                        form: { rolle },
                    },
                );
                if (antwort.status() !== 204) {
                    fehler++;
                    console.error(
                        `Anmeldung als ${rolle} auf ${ziel} fehlgeschlagen (${antwort.status()}) – Testkonten angelegt?`,
                    );
                    await context.close();
                    continue;
                }
            }
            const page = await context.newPage();
            for (const bild of bilder) {
                try {
                    let pfad = bild.pfad;
                    if (pfad === '{erster-begriff}') {
                        await laden(page, `${ziel}/`);
                        pfad = await page
                            .locator('a[href^="/begriffe/"]')
                            .first()
                            .getAttribute('href');
                    }
                    await laden(page, `${ziel}${pfad}`);
                    await page.evaluate(() => document.fonts.ready);
                    const datei = join(
                        root,
                        'hilfe/bilder',
                        `${bild.name}-${groesse}.png`,
                    );
                    await page.screenshot({
                        path: datei,
                        animations: 'disabled',
                    });
                    console.log(`${bild.name}-${groesse}.png  ${ziel}${pfad}`);
                } catch (e) {
                    fehler++;
                    console.error(
                        `Fehler bei ${bild.name} (${groesse}): ${e.message}`,
                    );
                }
            }
            await context.close();
        }
    }
} finally {
    await browser.close();
}
process.exit(fehler > 0 ? 1 : 0);
