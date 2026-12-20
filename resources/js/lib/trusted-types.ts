/**
 * Trusted Types für Inertia (#761). Inertia setzt bei jedem Seitenaufruf HTML als Zeichenkette: den Seitentitel
 * (`<Head title>`, über `template.innerHTML`) und die Vorlage des Ladebalkens. Ohne Regel meldet jeder Aufruf
 * mehrere Verstösse an /csp-bericht. Die Regel «default» lässt genau diese beiden Formen zu; alles andere gibt
 * `null` zurück und bleibt ein Verstoss (gemeldet bzw. später blockiert).
 */
type HtmlPolicy = { createHTML: (html: string) => unknown };
type TrustedTypesFactory = {
    createPolicy: (
        name: string,
        rules: { createHTML: (html: string) => string | null },
    ) => HtmlPolicy;
    defaultPolicy?: unknown;
};

/** Vorlage des Ladebalkens aus @inertiajs/core (Einstellung `progress.template`, unverändert); bei Updates prüfen. */
export const INERTIA_PROGRESS =
    '<div class="bar"><div class="peg"></div></div><div class="spinner"><div class="spinner-icon"></div></div>';

/**
 * Titel aus `<Head title>` bzw. der Vorlage `<x-inertia::head>`: Inertia maskiert den Text (kein `<` oder `>`), das
 * Attribut `data-inertia` ist leer, `""` oder `"server-head-n"`.
 */
const INERTIA_TITLE =
    /^<title data-inertia(?:="(?:server-head-\d+)?")?>[^<>]*<\/title>$/;

export function inertiaHtmlZulassen(html: string): string | null {
    return html === INERTIA_PROGRESS || INERTIA_TITLE.test(html) ? html : null;
}

let vorbereitet = false;

/** Einmal vor `createInertiaApp` aufrufen; ohne Trusted Types im Browser geschieht nichts. */
export function trustedTypesVorbereiten(): void {
    if (vorbereitet) {
        return;
    }
    vorbereitet = true;
    const tt = (globalThis as { trustedTypes?: TrustedTypesFactory })
        .trustedTypes;
    if (!tt || tt.defaultPolicy) {
        return;
    }
    tt.createPolicy('default', { createHTML: inertiaHtmlZulassen });
}

/**
 * Nonce der Seite für Stile, die Inertia selbst einfügt (Ladebalken). Das Attribut `nonce` blendet der Browser aus,
 * die Eigenschaft bleibt lesbar.
 */
export function cspNonce(): string | undefined {
    if (typeof document === 'undefined') {
        return undefined;
    }
    const element = document.querySelector<HTMLElement>(
        'script[nonce], style[nonce]',
    );

    return element?.nonce || element?.getAttribute('nonce') || undefined;
}
