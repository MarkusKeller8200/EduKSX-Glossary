import DOMPurify from 'dompurify';

/** Gleicher Text, gleiches Ergebnis: React setzt den Inhalt sonst bei jedem Zeichnen neu (Trusted Types sind Objekte). */
const cache = new Map<string, string>();

/**
 * HTML vom eigenen Server (Anleitung, Versionen, Datenschutz, «Mit KI recherchieren») bzw. das SVG von Mermaid für die Anzeige (#961):
 * DOMPurify entfernt Skripte und gibt den Text über seine Regel «dompurify» für Trusted Types weiter. Ohne Trusted Types im Browser
 * kommt eine gewöhnliche Zeichenkette zurück, darum der Typ.
 */
export function safeHtml(html: string): string {
    let clean = cache.get(html);
    if (clean === undefined) {
        clean = DOMPurify.sanitize(html, {
            ADD_ATTR: ['target'],
            RETURN_TRUSTED_TYPE: true,
        }) as unknown as string;
        cache.set(html, clean);
    }

    return clean;
}

/** Wie {@link safeHtml}, mit den HTML-Beschriftungen, die Mermaid in `foreignObject` setzt. */
export function safeSvg(svg: string): string {
    return DOMPurify.sanitize(svg, {
        ADD_TAGS: ['foreignobject'],
        HTML_INTEGRATION_POINTS: { foreignobject: true },
        RETURN_TRUSTED_TYPE: true,
    }) as unknown as string;
}
