import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HIGHLIGHT_NAME, highlightApi, LIST_SHORTCUT, Marker } from '../src';
import type { IndexEntry } from '../src';

// Darstellung «schonend» (#620): markiert ohne Umbau des Texts; sicher für React, Vue, Inertia

const ORIGIN = 'https://glossary.eduksx.ch';

const entry = (
    code: string,
    abbreviation: string,
    name: string,
): IndexEntry => ({
    code,
    abbreviation,
    name,
    aliases: [],
    short_description: `Kurztext ${name}`,
    is_ambiguous: false,
    categories: [],
    permalink: `${ORIGIN}/g/${code}`,
});

const ENTRIES = [
    entry('7KQ2MX', 'SL', 'Schulleitung'),
    entry('8ABCDE', 'SHP', 'Schulische Heilpädagogik'),
];

/** CSS Custom Highlight API nachbilden (happy-dom kennt sie nicht). */
class FakeHighlight {
    ranges = new Set<AbstractRange>();

    add(r: AbstractRange): void {
        this.ranges.add(r);
    }

    clear(): void {
        this.ranges.clear();
    }
}

const registry = new Map<string, FakeHighlight>();

function installHighlightApi(): void {
    (window as unknown as { Highlight: unknown }).Highlight = FakeHighlight;
    // happy-dom liefert CSS über einen Getter (jedes Mal neu): ganz ersetzen
    Object.defineProperty(window, 'CSS', {
        value: { highlights: registry },
        configurable: true,
        writable: true,
    });
}

function removeHighlightApi(): void {
    delete (window as unknown as { Highlight?: unknown }).Highlight;
    Object.defineProperty(window, 'CSS', {
        value: {},
        configurable: true,
        writable: true,
    });
}

const marked = (): string[] =>
    Array.from(registry.get(HIGHLIGHT_NAME)?.ranges ?? []).map((r) =>
        (r as Range).toString(),
    );

const listHost = (): HTMLElement | null => document.getElementById('gls-list');

const toggle = (): HTMLButtonElement =>
    listHost()?.shadowRoot?.querySelector('.toggle') as HTMLButtonElement;

const panel = (): HTMLElement =>
    listHost()?.shadowRoot?.querySelector('.panel') as HTMLElement;

describe('Marker (Darstellung «schonend»)', () => {
    let marker: Marker | null = null;

    beforeEach(() => {
        registry.clear();
        installHighlightApi();
        document.body.innerHTML = '';
    });

    afterEach(() => {
        marker?.destroy();
        marker = null;
        vi.useRealTimers();
        removeHighlightApi();
    });

    it('markiert, ohne das HTML der Seite zu verändern', () => {
        document.body.innerHTML =
            '<main><p id="t">Die SL und die SHP planen.</p></main>';
        const main = document.querySelector('main') as HTMLElement;
        const before = main.innerHTML;
        const textNode = document.getElementById('t')?.firstChild;

        marker = new Marker(ENTRIES, { origin: ORIGIN });
        expect(marker.scan(main)).toBe(2);

        expect(main.innerHTML).toBe(before);
        expect(document.getElementById('t')?.firstChild).toBe(textNode);
        expect(marked()).toEqual(['SL', 'SHP']);
    });

    it('überspringt Formulare, Code und data-glossary-ignore', () => {
        document.body.innerHTML =
            '<main><input value="SL"><code>SL</code><p data-glossary-ignore>SL</p><p>SHP</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(document.querySelector('main') as HTMLElement);

        expect(marked()).toEqual(['SHP']);
    });

    it('folgt Textänderungen wie in React, ohne Fehler', async () => {
        vi.useFakeTimers();
        document.body.innerHTML = '<main><p id="t">Status: offen</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(document.querySelector('main') as HTMLElement);
        expect(marked()).toEqual([]);

        // React setzt nodeValue des bestehenden Textknotens
        const text = document.getElementById('t')?.firstChild as Text;
        text.nodeValue = 'Status: bestätigt durch SL';
        await Promise.resolve();
        vi.advanceTimersByTime(300);
        expect(marked()).toEqual(['SL']);

        // React entfernt den Text wieder: kein Fehler, Markierung weg
        text.remove();
        await Promise.resolve();
        vi.advanceTimersByTime(300);
        expect(marked()).toEqual([]);
    });

    it('erfasst nachgeladene Elemente', async () => {
        vi.useFakeTimers();
        document.body.innerHTML = '<main></main>';
        const main = document.querySelector('main') as HTMLElement;
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(main);
        const p = document.createElement('p');
        p.textContent = 'Frag die SHP.';
        main.append(p);
        await Promise.resolve();
        vi.advanceTimersByTime(300);

        expect(marked()).toEqual(['SHP']);
    });

    it('nur erste Fundstelle je Begriff, wenn gewünscht', () => {
        document.body.innerHTML = '<main><p>SL, SL und SHP</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN, firstOnly: true });
        marker.scan(document.querySelector('main') as HTMLElement);

        expect(marked()).toEqual(['SL', 'SHP']);
    });

    it('Knopf «Begriffe auf dieser Seite» nur mit Treffern, per Tastatur bedienbar', () => {
        document.body.innerHTML = '<main><p>Keine Kürzel.</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(document.querySelector('main') as HTMLElement);
        expect(listHost()).toBeNull();
        marker.destroy();

        document.body.innerHTML =
            '<main><p>Die SL, die SL und die SHP.</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(document.querySelector('main') as HTMLElement);

        expect(listHost()?.hidden).toBe(false);
        expect(toggle().textContent).toBe('Begriffe auf dieser Seite (2)');
        expect(toggle().getAttribute('aria-keyshortcuts')).toBe(LIST_SHORTCUT);
        expect(panel().hidden).toBe(true);

        toggle().click();
        expect(panel().hidden).toBe(false);
        expect(toggle().getAttribute('aria-expanded')).toBe('true');
        const links = Array.from(panel().querySelectorAll('a')).map((a) =>
            a.getAttribute('href'),
        );
        expect(links).toEqual([`${ORIGIN}/g/7KQ2MX`, `${ORIGIN}/g/8ABCDE`]);
        expect(panel().textContent).toContain('Schulleitung');

        document.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
        expect(panel().hidden).toBe(true);

        document.dispatchEvent(
            new KeyboardEvent('keydown', {
                key: 'G',
                code: 'KeyG',
                altKey: true,
                shiftKey: true,
                bubbles: true,
            }),
        );
        expect(panel().hidden).toBe(false);
    });

    it('Knopf und Liste liegen ausserhalb des durchsuchten Bereichs', () => {
        document.body.innerHTML = '<main><p>SL</p></main>';
        const main = document.querySelector('main') as HTMLElement;
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(main);

        expect(main.contains(listHost())).toBe(false);
        expect(listHost()?.hasAttribute('data-glossary-ignore')).toBe(true);
    });

    it('ältere Browser ohne Highlight API: keine Markierung, Liste funktioniert', () => {
        removeHighlightApi();
        expect(highlightApi()).toBeNull();
        document.body.innerHTML = '<main><p>Die SL.</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN });

        expect(() =>
            marker?.scan(document.querySelector('main') as HTMLElement),
        ).not.toThrow();
        expect(marker.found()).toHaveLength(1);
        expect(toggle().textContent).toBe('Begriffe auf dieser Seite (1)');
    });

    it('destroy entfernt Hervorhebung und Knopf', () => {
        document.body.innerHTML = '<main><p>SL</p></main>';
        marker = new Marker(ENTRIES, { origin: ORIGIN });
        marker.scan(document.querySelector('main') as HTMLElement);
        marker.destroy();
        marker = null;

        expect(registry.has(HIGHLIGHT_NAME)).toBe(false);
        expect(listHost()).toBeNull();
    });
});
