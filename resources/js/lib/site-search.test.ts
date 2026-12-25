import { describe, expect, it } from 'vitest';
import type { SharedData } from '@/types';
import { begriffZiele, seitenZiele } from './site-search';

type Auth = SharedData['auth'];

const konto = (...rechte: string[]): Auth =>
    ({
        user: { id: '1', name: 'Test', email: 'test@schule.example' },
        can: Object.fromEntries(rechte.map((r) => [r, true])),
        roles: [],
        newsFrage: false,
    }) as unknown as Auth;
const gast = { ...konto(), user: null } as Auth;

describe('Suche in der Kopfzeile (#866)', () => {
    it('bietet Gästen und Konten ohne Rechte keine Administration an', () => {
        for (const auth of [gast, konto(), konto('propose')]) {
            expect(
                seitenZiele(auth).some((z) => z.href.startsWith('/admin')),
            ).toBe(false);
        }
    });

    it('bietet Seiten der Administration nur mit dem Recht an', () => {
        const ziele = seitenZiele(konto('edit-terms')).map((z) => z.href);
        expect(ziele).toContain('/admin/begriffe/neu');
        expect(ziele).not.toContain('/admin/benutzer');
        expect(ziele).not.toContain('/admin/system');
    });

    it('führt nur zu Seiten, die sich direkt öffnen lassen', () => {
        const ziele = seitenZiele(gast);
        expect(ziele.some((z) => z.href.includes('{'))).toBe(false);
        // nur aus einem Ablauf bzw. einer Mail erreichbar
        expect(ziele.map((z) => z.href)).not.toContain('/anmelden/code');
        expect(new Set(ziele.map((z) => z.id)).size).toBe(ziele.length);
    });

    it('zeigt Begriffe mit Abkürzung und findet Schreibweisen', () => {
        const eintrag = {
            code: 'ABC123',
            abbreviation: 'SL',
            name: 'Schulleitung',
            aliases: ['Schulleiterin', 'Schulleiter'],
        };
        expect(begriffZiele([eintrag])[0]).toMatchObject({
            label: 'SL – Schulleitung',
            keywords: 'Schulleiterin Schulleiter',
            href: '/g/ABC123',
        });
        expect(
            begriffZiele([{ ...eintrag, abbreviation: null }])[0].label,
        ).toBe('Schulleitung');
    });

    it('stellt die genaue Abkürzung voran', () => {
        const begriff = (abbreviation: string, name: string) => ({
            code: abbreviation,
            abbreviation,
            name,
            aliases: [],
        });
        const ziele = begriffZiele(
            [
                begriff('AG', 'Arbeitsgruppe mit Auftrag'),
                begriff('ITS', 'IT-Sicherheit'),
                begriff('IT', 'Informationstechnik'),
            ],
            ' it',
        );
        expect(ziele.map((z) => z.id)).toEqual([
            'begriff:IT',
            'begriff:ITS',
            'begriff:AG',
        ]);
    });
});
