import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { originOf } from '../src/settings';

const manifest = JSON.parse(
    readFileSync(resolve(import.meta.dirname, '../manifest.json'), 'utf8'),
) as {
    manifest_version: number;
    version: string;
    permissions: string[];
    host_permissions: string[];
    optional_host_permissions: string[];
    content_scripts?: unknown;
    icons: Record<string, string>;
    background: { service_worker?: string; scripts?: string[] };
    browser_specific_settings: {
        gecko: {
            id: string;
            strict_min_version: string;
            data_collection_permissions?: {
                required: string[];
                optional?: string[];
            };
        };
        gecko_android?: { strict_min_version: string };
    };
};

describe('Manifest der Browser-Erweiterung (#153)', () => {
    it('hat eine eigene Version X.Y.Z (#568)', () => {
        expect(manifest.version).toMatch(/^\d+\.\d+\.\d+$/);
        expect(manifest.version).not.toBe('0.0.0');
    });

    it('zeigt die Version im Menü (#567)', () => {
        const popup = readFileSync(
            resolve(import.meta.dirname, '../popup.html'),
            'utf8',
        );
        expect(popup).toContain('id="version"');
    });

    it('ist Manifest V3 mit minimalen Berechtigungen', () => {
        expect(manifest.manifest_version).toBe(3);
        // contextMenus (#480): «An EduKSX-Glossary senden» für markierten Text
        expect(manifest.permissions.sort()).toEqual([
            'activeTab',
            'contextMenus',
            'scripting',
            'storage',
        ]);
        // dauernd nur das Glossary; Websites nur auf Wunsch einzeln
        expect(manifest.host_permissions).toEqual([
            'https://glossary.eduksx.ch/*',
        ]);
        expect(manifest.permissions).not.toContain('<all_urls>');
        expect(manifest.content_scripts).toBeUndefined();
    });

    it('erklärt für Firefox: nichts Pflicht, Melden nur mit Zustimmung (#386, #400)', () => {
        const gecko = manifest.browser_specific_settings.gecko;
        expect(gecko.id).toBe('glossary@eduksx.ch');
        // Pflicht für neue Add-ons auf addons.mozilla.org, wirkt ab Firefox 140
        // Melden (#480) überträgt markierten Text und Adresse der Seite: nur nach Zustimmung beim ersten Senden
        expect(gecko.data_collection_permissions).toEqual({
            required: ['none'],
            optional: ['websiteContent', 'browsingActivity'],
        });
        expect(gecko.strict_min_version).toBe('140.0');
        // Firefox für Android kennt data_collection_permissions erst ab 142 (Warnung bei AMO, #632)
        expect(
            manifest.browser_specific_settings.gecko_android
                ?.strict_min_version,
        ).toBe('142.0');
    });

    it('nennt Icons nur in ihrer echten Grösse aus @eduksx/ui (#632)', () => {
        for (const [groesse, datei] of Object.entries(manifest.icons)) {
            expect(['32', '64', '192']).toContain(groesse);
            expect(datei).toBe(`icons/icon-${groesse}.png`);
        }
    });

    it('hat Service Worker für Chrome und Skripte für Firefox', () => {
        expect(manifest.background.service_worker).toBe('background.js');
        expect(manifest.background.scripts).toEqual(['background.js']);
    });

    it('nimmt nur http(s)-Ursprünge', () => {
        expect(originOf('https://www.schule.ch/seite?x=1')).toBe(
            'https://www.schule.ch',
        );
        expect(originOf('chrome://extensions')).toBeNull();
        expect(originOf('file:///C:/x.html')).toBeNull();
        expect(originOf(undefined)).toBeNull();
    });
});
