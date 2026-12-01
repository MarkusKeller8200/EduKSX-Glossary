#!/usr/bin/env node
/**
 * Version der Browser-Erweiterung gegenüber einem früheren Stand (#568). Eine neue Version der Erweiterung gibt es nur,
 * wenn sich an ihr etwas ändert (neue Funktion oder Fehlerbehebung); nur dann lädt der Workflow «extension» in die
 * Stores. Bis 0.18.x war die Version der Erweiterung die App-Version (Platzhalter 0.0.0 im Manifest).
 *
 *   node scripts/extension-version.mjs <ref>            → JSON {version, vorher, geaendert, neu}
 *   node scripts/extension-version.mjs <ref> --pruefen  → Hinweis (::warning) bei Änderung ohne neue Version
 *
 * <ref> ist der Vergleichsstand, z. B. das vorherige Release (v0.18.1). Ohne <ref>: nur die aktuelle Version.
 */
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

/** Dateien, die in das Paket der Erweiterung eingehen (Code, Manifest, Menü, gemeinsamer Kern). */
export const PFADE = [
    'extension/src',
    'extension/manifest.json',
    'extension/edge-manifest.mjs',
    'extension/popup.html',
    'extension/popup.css',
    'packages/highlighter/src',
    'scripts/build-extension.mjs',
];

const git = (...args) =>
    execFileSync('git', args, { cwd: root, encoding: 'utf8' }).trim();

/** Version der Erweiterung in einem Stand; früher (0.0.0) die App-Version. */
export function versionAt(ref) {
    const manifest = JSON.parse(git('show', `${ref}:extension/manifest.json`));
    if (manifest.version !== '0.0.0') {
        return manifest.version;
    }
    return /^(\d+\.\d+\.\d+)/.exec(git('show', `${ref}:VERSION`))?.[1] ?? null;
}

/** Vergleich «a > b» für X.Y.Z. */
export function newer(a, b) {
    const pa = a.split('.').map(Number);
    const pb = b.split('.').map(Number);
    for (let i = 0; i < 3; i++) {
        if (pa[i] !== pb[i]) {
            return pa[i] > pb[i];
        }
    }
    return false;
}

const version = JSON.parse(
    readFileSync(resolve(root, 'extension/manifest.json'), 'utf8'),
).version;
const [ref, flag] = process.argv.slice(2);
if (!ref) {
    console.log(version);
    process.exit(0);
}
const vorher = versionAt(ref);
const geaendert = git('diff', '--name-only', ref, 'HEAD', '--', ...PFADE)
    .split('\n')
    .filter(Boolean);
const neu = vorher === null || newer(version, vorher);
if (flag === '--pruefen') {
    if (geaendert.length > 0 && !neu) {
        console.log(
            `::warning file=extension/manifest.json::Erweiterung seit ${ref} geändert (${geaendert.length} Dateien), Version ${version} aber nicht erhöht. Bei neuer Funktion oder Fehlerbehebung die Version in extension/manifest.json erhöhen (#568).`,
        );
    } else {
        console.log(
            `Erweiterung ${version} (${ref}: ${vorher}), ${geaendert.length} geänderte Dateien.`,
        );
    }
} else {
    console.log(JSON.stringify({ version, vorher, geaendert, neu }));
}
