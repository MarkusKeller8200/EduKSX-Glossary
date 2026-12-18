import { useEffect } from 'react';
import type { RefObject } from 'react';

/**
 * Scrollbare Tabellen und Codeblöcke in gerendertem Markdown mit der Tastatur erreichbar machen (#708, WCAG 2.1.1,
 * axe `scrollable-region-focusable`). Nur Elemente, die tatsächlich seitlich scrollen, bekommen `tabindex="0"` – so
 * entstehen keine überflüssigen Tabstopps. Prüft erneut, wenn sich die Breite ändert (Handy drehen, Ansichtsbreite).
 */
export function useScrollFocus(
    ref: RefObject<HTMLElement | null>,
    inhalt: unknown,
): void {
    useEffect(() => {
        const wurzel = ref.current;
        if (!wurzel) {
            return;
        }

        const pruefen = () => {
            wurzel.querySelectorAll<HTMLElement>('table, pre').forEach((el) => {
                if (el.scrollWidth > el.clientWidth) {
                    el.tabIndex = 0;
                } else {
                    el.removeAttribute('tabindex');
                }
            });
        };

        pruefen();

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const beobachter = new ResizeObserver(pruefen);
        beobachter.observe(wurzel);

        return () => beobachter.disconnect();
    }, [ref, inhalt]);
}
