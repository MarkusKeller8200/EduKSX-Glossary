import { describe, expect, it } from 'vitest';
import { indexText } from '../src/index-info';

describe('Stand des Index im Menü (#634)', () => {
    it('zeigt erkannte von allen Begriffen und den Stand', () => {
        const text = indexText({
            ok: true,
            recognized: 812,
            total: 1024,
            at: new Date(2026, 11, 6, 20, 45).getTime(),
        });
        expect(text).toMatch(/^812 von 1.024 Begriffen erkannt · Stand /);
        expect(text).toContain('2026');
        expect(text).toContain('20:45');
    });

    it('meldet einen fehlenden Index', () => {
        expect(indexText({ ok: false })).toBe('Index noch nicht geladen.');
    });
});
