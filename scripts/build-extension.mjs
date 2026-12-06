#!/usr/bin/env node
/**
 * Browser-Erweiterung bauen (#153): extension/src → extension/dist (Manifest V3, Chrome, Edge, Firefox) und
 * extension/eduksx-glossary-extension-<Version>.zip zum Hochladen in die Stores, zum Herunterladen am Release (#385)
 * bzw. zur Verteilung über die Geräteverwaltung. Kein Code aus dem Netz (MV3), alles gebündelt.
 * Zusätzlich extension/eduksx-glossary-extension-<Version>-edge.zip für Edge Add-ons (#545, siehe edge-manifest.mjs).
 *
 * Version = eigene Version der Erweiterung in extension/manifest.json (#568). Sie steigt nur, wenn sich an der
 * Erweiterung etwas ändert (neue Funktion oder Fehlerbehebung); nur dann lädt der Workflow «extension» in die Stores.
 *
 *   node scripts/build-extension.mjs
 */
import { execFileSync } from 'node:child_process';
import {
    cpSync,
    mkdirSync,
    readdirSync,
    readFileSync,
    rmSync,
    writeFileSync,
} from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'rolldown';
import { edgeManifest } from '../extension/edge-manifest.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = resolve(root, 'extension');
const dist = resolve(src, 'dist');
const manifest = JSON.parse(
    readFileSync(resolve(src, 'manifest.json'), 'utf8'),
);
if (!/^\d+\.\d+\.\d+$/.test(manifest.version) || manifest.version === '0.0.0') {
    throw new Error(
        `Version «${manifest.version}» in extension/manifest.json hat nicht die Form X.Y.Z`,
    );
}

rmSync(dist, { recursive: true, force: true });
mkdirSync(dist, { recursive: true });

for (const name of ['background', 'content', 'popup', 'report']) {
    const result = await build({
        input: resolve(src, `src/${name}.ts`),
        write: false,
        output: { format: 'iife', minify: true },
    });
    writeFileSync(resolve(dist, `${name}.js`), result.output[0].code);
}
writeFileSync(
    resolve(dist, 'manifest.json'),
    `${JSON.stringify(manifest, null, 4)}\n`,
);
for (const file of ['popup.html', 'popup.css']) {
    cpSync(resolve(src, file), resolve(dist, file));
}
// Icons aus @eduksx/ui (einzige Quelle: Repo EduKSX-UI) in ihrer echten Grösse; das Manifest nennt genau diese
// Grössen, sonst warnt Firefox Add-ons («Expected icon … to be 16 pixels wide but was 32», #632). Kleinere Grössen
// (16, 48, 128) rechnet der Browser selbst herunter.
const eduksxPng = resolve(root, 'node_modules/@eduksx/ui/icons/png');
mkdirSync(resolve(dist, 'icons'), { recursive: true });
for (const n of [32, 64, 192]) {
    cpSync(
        resolve(eduksxPng, String(n), 'eduksx-glossary-tile-dark.png'),
        resolve(dist, 'icons', `icon-${n}.png`),
    );
}
// Erweiterung und Kern «glossary-highlighter» unter MIT (Bibliothek, DEC-040), nicht die AGPL der App
cpSync(resolve(root, 'packages/highlighter/LICENSE'), resolve(dist, 'LICENSE'));

for (const old of readdirSync(src).filter((f) => f.endsWith('.zip'))) {
    rmSync(resolve(src, old), { force: true });
}

/**
 * Packt einen Build-Ordner als ZIP nach extension/<name> – alle Dateien des Ordners, damit nichts fehlt, was die
 * Erweiterung zur Laufzeit lädt (z. B. report.js für «An EduKSX-Glossary senden», #569).
 */
function pack(dir, name) {
    execFileSync(
        'python3',
        ['-m', 'zipfile', '-c', resolve(src, name), ...readdirSync(dir).sort()],
        { cwd: dir },
    );
}

const zip = `eduksx-glossary-extension-${manifest.version}.zip`;
pack(dist, zip);

// Edge (#545): gleicher Code, Manifest ohne «background.scripts» und ohne Firefox-Angaben
const distEdge = resolve(src, 'dist-edge');
rmSync(distEdge, { recursive: true, force: true });
cpSync(dist, distEdge, { recursive: true });
writeFileSync(
    resolve(distEdge, 'manifest.json'),
    `${JSON.stringify(edgeManifest(manifest), null, 4)}\n`,
);
const zipEdge = `eduksx-glossary-extension-${manifest.version}-edge.zip`;
pack(distEdge, zipEdge);

console.log(
    `✓ extension/dist, extension/${zip} und extension/${zipEdge} (Version ${manifest.version})`,
);
