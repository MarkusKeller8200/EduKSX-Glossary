import { STYLE, type Tooltip } from './tooltip';
import type { IndexEntry } from './types';

/** Kurzbefehl für die Liste (#620): Alt+Shift+G. */
export const LIST_SHORTCUT = 'Alt+Shift+G';

const LIST_STYLE = `${STYLE}
:host{position:fixed;right:1rem;bottom:1rem;z-index:2147483646}
:host([hidden]){display:none}
.toggle{all:unset;box-sizing:border-box;padding:.3rem .6rem;border:1px solid #d5dbe3;border-radius:999px;background:#fff;
color:#334155;font:12px/1.3 Inter,system-ui,sans-serif;cursor:pointer;opacity:.85;box-shadow:0 1px 4px rgba(15,23,42,.12)}
.toggle:hover{opacity:1}
.toggle:focus-visible{outline:2px solid #0272ad;outline-offset:2px;opacity:1}
.panel{position:absolute;right:0;bottom:calc(100% + .4rem);width:min(22rem,calc(100vw - 2rem));max-height:60vh;overflow:auto;
padding:.6rem .75rem;border:1px solid #d5dbe3;border-radius:.5rem;background:#fff;color:#1f2933;
box-shadow:0 6px 24px rgba(15,23,42,.18);font:14px/1.4 Inter,system-ui,sans-serif}
.panel[hidden]{display:none}
.panel:focus-visible{outline:2px solid #0272ad;outline-offset:2px}
.head{margin:0 0 .4rem;font-weight:600;font-size:13px}
@media (prefers-color-scheme:dark){.toggle,.panel{background:#1c2128;color:#e6edf3;border-color:#30363d}}
@media print{:host{display:none}}
`;

/**
 * Knopf «Begriffe auf dieser Seite (n)» mit Liste aller Erklärungen (#620, WCAG 2.1, Entscheid E6): In der Darstellung
 * «schonend» sind die Fundstellen keine Elemente und darum nicht per Tab erreichbar; die Liste macht dieselben
 * Erklärungen per Tastatur (Tab, Kurzbefehl Alt+Shift+G, Esc) und für Screenreader zugänglich. Shadow DOM ausserhalb
 * des durchsuchten Bereichs; Inhalte nur über textContent. Lage per CSS der Seite anpassbar: `#gls-list { … }`.
 */
export class TermList {
    private host: HTMLElement | null = null;

    private toggle: HTMLButtonElement | null = null;

    private panel: HTMLElement | null = null;

    private groups: IndexEntry[][] = [];

    private readonly onKey = (e: KeyboardEvent): void => {
        if (this.groups.length === 0) {
            return;
        }
        if (e.altKey && e.shiftKey && e.code === 'KeyG') {
            e.preventDefault();
            this.setOpen(
                this.panel === null || this.panel.hidden !== false,
                true,
            );
        } else if (e.key === 'Escape' && this.panel?.hidden === false) {
            this.setOpen(false);
            this.toggle?.focus();
        }
    };

    private readonly onPointer = (e: PointerEvent): void => {
        if (
            this.panel?.hidden === false &&
            this.host !== null &&
            !e.composedPath().includes(this.host)
        ) {
            this.setOpen(false);
        }
    };

    constructor(
        private readonly doc: Document,
        private readonly tooltip: Tooltip,
    ) {}

    /** Gefundene Begriffe (je Gruppe die Bedeutungen einer Fundstelle, ohne Doppel); leer = Knopf ausblenden. */
    update(groups: IndexEntry[][]): void {
        this.groups = groups;
        if (groups.length === 0) {
            if (this.host !== null) {
                this.host.hidden = true;
                this.setOpen(false);
            }

            return;
        }
        this.ensure();
        if (this.host === null || this.toggle === null) {
            return;
        }
        this.host.hidden = false;
        this.toggle.textContent = `Begriffe auf dieser Seite (${groups.length})`;
        if (this.panel?.hidden === false) {
            this.fill();
        }
    }

    destroy(): void {
        this.doc.removeEventListener('keydown', this.onKey);
        this.doc.removeEventListener('pointerdown', this.onPointer);
        this.host?.remove();
        this.host = null;
        this.toggle = null;
        this.panel = null;
    }

    private ensure(): void {
        if (this.host !== null) {
            return;
        }
        this.host = this.doc.createElement('div');
        this.host.id = 'gls-list';
        this.host.setAttribute('data-glossary-ignore', '');
        const shadow = this.host.attachShadow({ mode: 'open' });
        const style = this.doc.createElement('style');
        style.textContent = LIST_STYLE;
        this.toggle = this.doc.createElement('button');
        this.toggle.type = 'button';
        this.toggle.className = 'toggle';
        this.toggle.setAttribute('aria-expanded', 'false');
        this.toggle.setAttribute('aria-controls', 'gls-list-panel');
        this.toggle.setAttribute('aria-keyshortcuts', LIST_SHORTCUT);
        this.toggle.title = `Erklärungen aus dem EduKSX-Glossary (${LIST_SHORTCUT})`;
        this.toggle.addEventListener('click', () =>
            this.setOpen(
                this.panel === null || this.panel.hidden !== false,
                true,
            ),
        );
        this.panel = this.doc.createElement('div');
        this.panel.id = 'gls-list-panel';
        this.panel.className = 'panel';
        this.panel.setAttribute('role', 'dialog');
        this.panel.setAttribute('aria-modal', 'false');
        this.panel.setAttribute('aria-label', 'Begriffe auf dieser Seite');
        this.panel.tabIndex = -1;
        this.panel.hidden = true;
        shadow.append(style, this.panel, this.toggle);
        this.doc.body.append(this.host);
        this.doc.addEventListener('keydown', this.onKey);
        this.doc.addEventListener('pointerdown', this.onPointer);
    }

    private setOpen(open: boolean, focus = false): void {
        if (this.panel === null || this.toggle === null) {
            return;
        }
        if (open) {
            this.tooltip.hide();
            this.fill();
        }
        this.panel.hidden = !open;
        this.toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open && focus) {
            this.panel.focus();
        }
    }

    private fill(): void {
        if (this.panel === null) {
            return;
        }
        const head = this.doc.createElement('p');
        head.className = 'head';
        head.textContent = 'Begriffe auf dieser Seite';
        const items = this.groups.flatMap((group) =>
            group.map((entry) => this.tooltip.render(entry)),
        );
        this.panel.replaceChildren(head, ...items, this.tooltip.footer());
    }
}
