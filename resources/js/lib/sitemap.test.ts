import { describe, expect, it } from 'vitest';
import type { SharedData } from '@/types';
import { hasAdminArea } from './access';
import { buildSitemap, type SitemapNode } from './sitemap';

type Auth = SharedData['auth'];

const konto = (...rechte: string[]): Auth =>
    ({
        user: { id: '1', name: 'Test', email: 'test@schule.example' },
        can: Object.fromEntries(rechte.map((r) => [r, true])),
        roles: [],
        newsFrage: false,
    }) as unknown as Auth;
const gast = { ...konto(), user: null } as Auth;

const alle = (nodes: SitemapNode[]): SitemapNode[] =>
    nodes.flatMap((n) => [n, ...alle(n.children)]);
const seiten = (auth: Auth) => alle(buildSitemap(auth).flatMap((s) => s.nodes));
const pfade = (auth: Auth) => seiten(auth).map((n) => n.path);

describe('Sitemap (#771)', () => {
    it('zeigt Gästen nur öffentliche Seiten und die Anmeldung', () => {
        expect(pfade(gast)).toContain('/anmelden');
        expect(
            pfade(gast).filter((p) =>
                // der Link zum neuen zweiten Faktor gilt ohne Anmeldung (#894)
                /^\/(admin|konto(?!\/zweiter-faktor)|vorschlaege|organisation)/.test(
                    p,
                ),
            ),
        ).toEqual([]);
    });

    it('zeigt mit Grundrechten keine Administration', () => {
        const auth = konto('propose', 'export', 'personal-display');
        expect(hasAdminArea(auth)).toBe(false);
        expect(pfade(auth)).toContain('/vorschlaege/neu');
        expect(pfade(auth).some((p) => p.startsWith('/admin'))).toBe(false);
        expect(pfade(konto())).not.toContain('/vorschlaege/neu');
    });

    it('öffnet die Administration mit dem Entwicklermodus allein nicht', () => {
        const auth = konto('propose', 'system.develop');
        expect(hasAdminArea(auth)).toBe(false);
        expect(pfade(auth).some((p) => p.startsWith('/admin'))).toBe(false);
        expect(hasAdminArea(konto('system.develop', 'lists'))).toBe(true);
        expect(hasAdminArea(konto('logs.read_persons'))).toBe(false);
    });

    it('zeigt Unterseiten nur mit dem Recht des Menüpunkts', () => {
        const redaktion = pfade(konto('edit-terms'));
        expect(redaktion).toContain('/admin/begriffe/{term}/bearbeiten');
        expect(redaktion).not.toContain('/admin/rollen');
        expect(redaktion).not.toContain('/admin/system/sync');
        expect(pfade(konto('manage-users'))).toContain('/admin/rollen');
    });

    it('verlinkt keine Adressen mit Platzhalter und nennt keine Seite doppelt', () => {
        const auth = konto('edit-terms', 'moderate', 'manage-users', 'system');
        for (const node of seiten(auth)) {
            expect(node.href ?? '').not.toContain('{');
            if (node.reach !== 'menu') {
                expect(node.via).toBeTruthy();
            }
        }
        expect(new Set(pfade(auth)).size).toBe(pfade(auth).length);
    });
});
