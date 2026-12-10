import { TermList } from './list';
import { Matcher } from './matcher';
import { skipNode } from './skip';
import { Tooltip } from './tooltip';
import type { HighlightOptions, IndexEntry } from './types';

/** Name der Hervorhebung in `CSS.highlights` (#620); Stil der Seite: `::highlight(gls-term) { … }`. */
export const HIGHLIGHT_NAME = 'gls-term';

/** Fundstelle unter der Maus, zusätzlich hinterlegt. */
export const HIGHLIGHT_ACTIVE = 'gls-term-active';

const STYLE = `::highlight(${HIGHLIGHT_NAME}){text-decoration:underline dotted;text-decoration-thickness:1px;text-underline-offset:.18em;text-decoration-color:var(--gls-underline-color,currentColor)}::highlight(${HIGHLIGHT_ACTIVE}){background-color:var(--gls-active-background,rgba(2,114,173,.14))}`;

/** Wartezeit nach Änderungen der Seite, bevor neu gesucht wird (ms). */
const REFRESH_DELAY = 250;

type HighlightLike = { add(range: AbstractRange): unknown; clear(): void };

type HighlightRegistry = {
    set(name: string, highlight: HighlightLike): unknown;
    delete(name: string): unknown;
};

type HighlightApi = {
    registry: HighlightRegistry;
    create: () => HighlightLike;
};

/** Eine Fundstelle: Bereich im Text der Seite und alle passenden Einträge. */
export type Hit = {
    text: Text;
    range: Range;
    entries: IndexEntry[];
    key: string;
};

/** CSS Custom Highlight API, falls der Browser sie kennt (ältere Browser: null, dann nur die Liste). */
export function highlightApi(win: Window = window): HighlightApi | null {
    const css = (win as unknown as { CSS?: { highlights?: HighlightRegistry } })
        .CSS;
    const Ctor = (win as unknown as { Highlight?: new () => HighlightLike })
        .Highlight;
    if (css?.highlights === undefined || typeof Ctor !== 'function') {
        return null;
    }

    return { registry: css.highlights, create: () => new Ctor() };
}

/**
 * Darstellung «schonend» (#620, Vorgabe ab Einbindung 1.2.0): markiert Begriffe mit der CSS Custom Highlight API,
 * ohne den Text der Seite umzubauen. Frameworks wie React, Vue oder Inertia verwalten ihre Textknoten weiter selbst;
 * nichts veraltet, nichts bricht ab. Änderungen der Seite (neue Elemente und geänderte Texte) lösen eine neue Suche
 * aus. Erklärbox beim Darüberfahren bzw. Antippen; per Tastatur über die Liste «Begriffe auf dieser Seite».
 * Die Suche läuft lokal; es verlässt kein Seiteninhalt den Browser (DEC-026, E4).
 */
export class Marker {
    private readonly matcher: Matcher;

    private readonly byCode = new Map<string, IndexEntry>();

    private readonly tooltip: Tooltip;

    private readonly list: TermList;

    private readonly api: HighlightApi | null;

    private readonly highlight: HighlightLike | null;

    private readonly active: HighlightLike | null;

    private readonly roots = new Set<Element>();

    private hits: Hit[] = [];

    private byText = new Map<Text, Hit[]>();

    private hovered: Hit | null = null;

    private observer: MutationObserver | null = null;

    private timer: number | undefined;

    private frame = 0;

    private readonly onMove = (e: PointerEvent): void => {
        if (e.pointerType !== 'mouse' && e.pointerType !== 'pen') {
            return;
        }
        if (this.frame !== 0) {
            return;
        }
        const { clientX, clientY } = e;
        this.frame = window.requestAnimationFrame(() => {
            this.frame = 0;
            this.hover(clientX, clientY);
        });
    };

    private readonly onClick = (e: MouseEvent): void => {
        // Antippen auf Touch-Geräten; Links und Knöpfe der Seite behalten ihre Wirkung
        const hit = this.hitAt(e.clientX, e.clientY);
        if (hit !== null) {
            this.show(hit);
        }
    };

    constructor(
        entries: IndexEntry[],
        private readonly options: HighlightOptions,
        private readonly doc: Document = document,
    ) {
        this.matcher = new Matcher(entries, options);
        for (const e of entries) {
            if (e.code) {
                this.byCode.set(e.code, e);
            }
        }
        this.tooltip = new Tooltip(
            doc,
            options.origin,
            options.onReport,
            options.via,
        );
        this.list = new TermList(doc, this.tooltip);
        this.api = highlightApi(doc.defaultView ?? window);
        this.highlight = this.api?.create() ?? null;
        this.active = this.api?.create() ?? null;
        if (
            this.api !== null &&
            this.highlight !== null &&
            this.active !== null
        ) {
            this.api.registry.set(HIGHLIGHT_NAME, this.highlight);
            this.api.registry.set(HIGHLIGHT_ACTIVE, this.active);
            this.injectStyle();
        }
        doc.addEventListener('pointermove', this.onMove, { passive: true });
        doc.addEventListener('click', this.onClick);
    }

    /** Einträge zu einem Code (für <glossary-term>). */
    entry(code: string): IndexEntry | undefined {
        return this.byCode.get(code.toUpperCase());
    }

    /** Bindet die Erklärbox an ein vorhandenes Element (z. B. <glossary-term>). */
    attach(element: HTMLElement, entries: IndexEntry[]): void {
        this.tooltip.bind(element, entries);
    }

    /**
     * Bereich durchsuchen und künftig beobachten; gibt die Anzahl Fundstellen in diesem Bereich zurück. Mehrfach
     * aufrufbar (kompatibel mit 1.1: `EduksxGlossary.scan(element)`); nötig ist es nicht mehr.
     */
    scan(root: Element): number {
        if (!this.roots.has(root)) {
            this.roots.add(root);
            this.observe(root);
        }
        this.refresh();

        return this.hits.filter((h) => root.contains(h.text)).length;
    }

    /** Wird dieser Bereich schon beobachtet? */
    watches(root: Element): boolean {
        return this.roots.has(root);
    }

    /** Neu suchen (z. B. nach einem Ansichtswechsel); «nur erste Fundstelle» gilt je Durchgang. */
    reset(): void {
        this.refresh();
    }

    /** Alle Fundstellen (für Tests und die Liste). */
    found(): readonly Hit[] {
        return this.hits;
    }

    /** Fundstelle an einer Stelle des Bildschirms oder null. */
    hitAt(x: number, y: number): Hit | null {
        const candidates = this.candidatesAt(x, y);
        for (const hit of candidates) {
            for (const r of Array.from(hit.range.getClientRects())) {
                if (
                    x >= r.left - 1 &&
                    x <= r.right + 1 &&
                    y >= r.top - 1 &&
                    y <= r.bottom + 1
                ) {
                    return hit;
                }
            }
        }

        return null;
    }

    /** Markierungen entfernen, Beobachtung und Knopf beenden. Die Seite selbst war nie verändert. */
    destroy(): void {
        this.observer?.disconnect();
        this.observer = null;
        window.clearTimeout(this.timer);
        this.doc.removeEventListener('pointermove', this.onMove);
        this.doc.removeEventListener('click', this.onClick);
        this.highlight?.clear();
        this.active?.clear();
        this.api?.registry.delete(HIGHLIGHT_NAME);
        this.api?.registry.delete(HIGHLIGHT_ACTIVE);
        this.doc.getElementById('gls-highlight-style')?.remove();
        this.tooltip.destroy();
        this.list.destroy();
        this.roots.clear();
        this.hits = [];
        this.byText.clear();
    }

    private observe(root: Element): void {
        if (this.observer === null) {
            this.observer = new MutationObserver(() => {
                window.clearTimeout(this.timer);
                this.timer = window.setTimeout(
                    () => this.refresh(),
                    REFRESH_DELAY,
                );
            });
        }
        this.observer.observe(root, {
            childList: true,
            subtree: true,
            characterData: true,
        });
    }

    /** Alle Bereiche neu durchsuchen. Liest die Seite nur; die Hervorhebung liegt ausserhalb des DOM. */
    private refresh(): void {
        const max = this.options.maxMatches ?? 300;
        const seen = this.options.firstOnly ? new Set<string>() : null;
        const hits: Hit[] = [];
        const gone = Array.from(this.roots).filter((r) => !r.isConnected);
        if (gone.length > 0) {
            // ersetzte Bereiche (Ansichtswechsel) nicht weiter beobachten
            gone.forEach((r) => this.roots.delete(r));
            this.observer?.disconnect();
            this.roots.forEach((r) =>
                this.observer?.observe(r, {
                    childList: true,
                    subtree: true,
                    characterData: true,
                }),
            );
        }
        for (const root of Array.from(this.roots)) {
            const walker = this.doc.createTreeWalker(
                root,
                NodeFilter.SHOW_TEXT,
                {
                    acceptNode: (node) =>
                        skipNode(node, this.options.origin, 'gls-term')
                            ? NodeFilter.FILTER_REJECT
                            : NodeFilter.FILTER_ACCEPT,
                },
            );
            for (
                let n = walker.nextNode();
                n !== null && hits.length < max;
                n = walker.nextNode()
            ) {
                const text = n as Text;
                for (const m of this.matcher.find(text.nodeValue ?? '')) {
                    if (hits.length >= max) {
                        break;
                    }
                    const key = m.entries.map((e) => e.code).join(',');
                    if (seen !== null) {
                        if (seen.has(key)) {
                            continue;
                        }
                        seen.add(key);
                    }
                    const range = this.doc.createRange();
                    range.setStart(text, m.start);
                    range.setEnd(text, m.end);
                    hits.push({ text, range, entries: m.entries, key });
                }
            }
        }
        this.hits = hits;
        this.byText = new Map();
        for (const hit of hits) {
            const list = this.byText.get(hit.text) ?? [];
            list.push(hit);
            this.byText.set(hit.text, list);
        }
        this.highlight?.clear();
        for (const hit of hits) {
            this.highlight?.add(hit.range);
        }
        if (this.hovered !== null && !hits.includes(this.hovered)) {
            this.hovered = null;
            this.active?.clear();
            this.tooltip.scheduleHide();
        }
        const groups = new Map<string, IndexEntry[]>();
        for (const hit of hits) {
            if (!groups.has(hit.key)) {
                groups.set(hit.key, hit.entries);
            }
        }
        this.list.update(Array.from(groups.values()));
    }

    private candidatesAt(x: number, y: number): Hit[] {
        const doc = this.doc as Document & {
            caretPositionFromPoint?: (
                x: number,
                y: number,
            ) => { offsetNode: Node } | null;
            caretRangeFromPoint?: (x: number, y: number) => Range | null;
        };
        let node: Node | null = null;
        if (typeof doc.caretPositionFromPoint === 'function') {
            node = doc.caretPositionFromPoint(x, y)?.offsetNode ?? null;
        } else if (typeof doc.caretRangeFromPoint === 'function') {
            node = doc.caretRangeFromPoint(x, y)?.startContainer ?? null;
        }
        if (node !== null && node.nodeType === Node.TEXT_NODE) {
            return this.byText.get(node as Text) ?? [];
        }

        return node === null ? this.hits.slice() : [];
    }

    private hover(x: number, y: number): void {
        const hit = this.hitAt(x, y);
        if (hit === this.hovered) {
            return;
        }
        if (hit !== null) {
            this.show(hit);
        } else {
            this.hovered = null;
            this.active?.clear();
            this.tooltip.scheduleHide();
        }
    }

    private show(hit: Hit): void {
        this.hovered = hit;
        this.active?.clear();
        this.active?.add(hit.range);
        this.tooltip.showAt(hit.range.getBoundingClientRect(), hit.entries);
    }

    private injectStyle(): void {
        if (this.doc.getElementById('gls-highlight-style') !== null) {
            return;
        }
        const style = this.doc.createElement('style');
        style.id = 'gls-highlight-style';
        style.textContent = STYLE;
        this.doc.head.append(style);
    }
}
