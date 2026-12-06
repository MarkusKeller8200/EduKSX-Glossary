/** Diese Elemente werden nie durchsucht (Code, Formulare, eigene Markierungen, Glossary-Links). */
export const SKIP = new Set([
    'SCRIPT',
    'STYLE',
    'NOSCRIPT',
    'TEMPLATE',
    'CODE',
    'PRE',
    'KBD',
    'SAMP',
    'TEXTAREA',
    'INPUT',
    'SELECT',
    'OPTION',
    'BUTTON',
    'SVG',
    'MATH',
    'IFRAME',
    'CANVAS',
    'GLOSSARY-TERM',
    'ABBR',
]);

/**
 * Textknoten überspringen? Gemeinsam für beide Darstellungen (#620): zu kurz, in einem ausgeschlossenen Element,
 * bearbeitbar, mit `data-glossary-ignore`, in einer eigenen Markierung oder in einem Link auf das Glossary.
 */
export function skipNode(
    node: Node,
    origin: string,
    markClass: string,
): boolean {
    if (!node.nodeValue || node.nodeValue.trim().length < 2) {
        return true;
    }
    for (let el = node.parentElement; el !== null; el = el.parentElement) {
        if (
            SKIP.has(el.tagName.toUpperCase()) ||
            el.isContentEditable ||
            el.classList.contains(markClass) ||
            el.hasAttribute('data-glossary-ignore')
        ) {
            return true;
        }
        if (
            el.tagName === 'A' &&
            (el as HTMLAnchorElement).href.startsWith(origin)
        ) {
            return true;
        }
    }

    return false;
}
