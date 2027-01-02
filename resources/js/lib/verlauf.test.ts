import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { clearHistory, on } = vi.hoisted(() => ({
    clearHistory: vi.fn(),
    on: vi.fn(),
}));
vi.mock('@inertiajs/react', () => ({ router: { clearHistory, on } }));

import { verlaufUeberwachen, verlaufVorbereiten } from './verlauf';

const seite = (sitzung: string | null) => ({ props: { auth: { sitzung } } });
const GAST = seite(null);
const KONTO = seite('a');

function laden(inhalt: object): void {
    const script = document.createElement('script');
    script.type = 'application/json';
    script.dataset.page = 'app';
    script.textContent = JSON.stringify(inhalt);
    document.body.replaceChildren(script);
    verlaufVorbereiten();
}

function melden(name: string, detail: object): void {
    on.mock.calls
        .filter(([ereignis]) => ereignis === name)
        .forEach(([, listener]) => listener({ detail }));
}

const antwort = (page: object) => melden('beforeUpdate', { page });
const schluessel = () => sessionStorage.getItem('historyKey');

describe('Verlauf des Browsers nach dem Ende der Sitzung (#973)', () => {
    beforeEach(() => {
        sessionStorage.setItem('historyKey', '[1]');
        verlaufUeberwachen();
    });

    afterEach(() => {
        sessionStorage.clear();
        document.body.replaceChildren();
        vi.clearAllMocks();
    });

    it('behält den Verlauf für Gäste und während der Sitzung', () => {
        laden(GAST);
        antwort(GAST);
        antwort(KONTO);
        laden(KONTO);
        antwort({ props: {} });
        antwort(KONTO);
        expect(schluessel()).toBe('[1]');
        expect(clearHistory).not.toHaveBeenCalled();
    });

    it('verwirft ihn einmal, wenn die nächste Seite ohne Anmeldung kommt', () => {
        antwort(KONTO);
        antwort(GAST);
        antwort(GAST);
        expect(clearHistory).toHaveBeenCalledOnce();
    });

    it('verwirft ihn, wenn inzwischen eine andere Person angemeldet ist', () => {
        antwort(KONTO);
        antwort(seite('b'));
        expect(clearHistory).toHaveBeenCalledOnce();
    });

    it('verwirft ihn vor dem Start, wenn die Sitzung inzwischen endete', () => {
        laden(KONTO);
        laden(GAST);
        expect(schluessel()).toBeNull();
    });

    it('verwirft ihn vor dem Start, wenn der Server es verlangt', () => {
        laden({ ...GAST, clearHistory: true });
        expect(schluessel()).toBeNull();
    });

    it('verwirft ihn beim Wechsel zu EduKSX-Ident, nicht bei einer neuen Version', () => {
        melden('location', { versionChange: true });
        expect(clearHistory).not.toHaveBeenCalled();
        melden('location', { versionChange: false });
        expect(clearHistory).toHaveBeenCalledOnce();
    });
});
