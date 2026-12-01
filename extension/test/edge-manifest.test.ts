import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { edgeManifest } from '../edge-manifest.mjs';

const manifest = JSON.parse(
    readFileSync(resolve(import.meta.dirname, '../manifest.json'), 'utf8'),
) as Record<string, unknown>;

describe('Manifest für Edge Add-ons (#545)', () => {
    it('hat nur den Service Worker und keine Firefox-Angaben', () => {
        const edge = edgeManifest(manifest);
        // Edge lehnt «background.scripts» bei Manifest V3 ab
        expect(edge.background).toEqual({ service_worker: 'background.js' });
        expect(edge.browser_specific_settings).toBeUndefined();
    });

    it('lässt alles andere gleich und ändert das gemeinsame Manifest nicht', () => {
        const edge = edgeManifest(manifest);
        for (const key of [
            'manifest_version',
            'name',
            'permissions',
            'host_permissions',
            'optional_host_permissions',
            'action',
            'icons',
        ]) {
            expect(edge[key]).toEqual(manifest[key]);
        }
        // Firefox braucht «background.scripts» weiterhin in der gemeinsamen ZIP
        expect(manifest.background).toEqual({
            service_worker: 'background.js',
            scripts: ['background.js'],
        });
        expect(manifest.browser_specific_settings).toBeDefined();
    });

    it('bricht ohne Service Worker ab', () => {
        expect(() =>
            edgeManifest({ background: { scripts: ['background.js'] } }),
        ).toThrow();
    });
});
