import { afterEach, describe, expect, it, vi } from 'vitest';

afterEach(() => {
    vi.unstubAllGlobals();
    vi.resetModules();
    document.head.innerHTML = '';
});

describe('Trusted Types für Inertia (#761)', () => {
    it('lässt den Titel und den Ladebalken von Inertia zu', async () => {
        const { inertiaHtmlZulassen, INERTIA_PROGRESS } =
            await import('./trusted-types');
        for (const html of [
            '<title data-inertia>Hilfe – EduKSX-Glossary</title>',
            '<title data-inertia="">EduKSX-Glossary</title>',
            '<title data-inertia="server-head-0">EduKSX-Glossary</title>',
            '<title data-inertia>A &amp; B &lt;i&gt; – EduKSX-Glossary</title>',
            '<title data-inertia>«Zitat» &quot;x&quot; &#39;y&#39;\nzwei Zeilen</title>',
            INERTIA_PROGRESS,
        ]) {
            expect(inertiaHtmlZulassen(html)).toBe(html);
        }
    });

    it('weist anderes HTML ab', async () => {
        const { inertiaHtmlZulassen } = await import('./trusted-types');
        for (const html of [
            '<img src=x onerror=alert(1)>',
            '<title data-inertia>x</title><img src=x onerror=alert(1)>',
            '<title data-inertia onload="x">x</title>',
            '<script data-inertia>alert(1)</script>',
            '<meta data-inertia name="x" content="y">',
            '',
        ]) {
            expect(inertiaHtmlZulassen(html)).toBeNull();
        }
    });

    it('legt die Regel «default» einmal an, nur mit Trusted Types', async () => {
        const createPolicy = vi.fn();
        vi.stubGlobal('trustedTypes', { createPolicy });
        const { trustedTypesVorbereiten, mitGereinigtemHtml } =
            await import('./trusted-types');
        trustedTypesVorbereiten();
        trustedTypesVorbereiten();
        expect(createPolicy).toHaveBeenCalledOnce();
        const [name, regel] = createPolicy.mock.calls[0];
        expect(name).toBe('default');
        expect(regel.createHTML('<title data-inertia>x</title>')).toBe(
            '<title data-inertia>x</title>',
        );
        expect(regel.createHTML('<b>x</b>')).toBeNull();
        // nur während Mermaid zeichnet, und nur gereinigt; auch nach einem Fehler gilt wieder die enge Regel
        await mitGereinigtemHtml(
            (html) => `rein:${html}`,
            async () => {
                expect(regel.createHTML('<b>x</b>')).toBe('rein:<b>x</b>');
            },
        );
        expect(regel.createHTML('<b>x</b>')).toBeNull();
        await expect(
            mitGereinigtemHtml(String, () => Promise.reject(new Error('x'))),
        ).rejects.toThrow('x');
        expect(regel.createHTML('<b>x</b>')).toBeNull();
    });

    it('tut ohne Trusted Types nichts', async () => {
        const { trustedTypesVorbereiten } = await import('./trusted-types');
        expect(() => trustedTypesVorbereiten()).not.toThrow();
    });

    it('gibt den Stilen des Diagramms die Nonce der Seite', async () => {
        const { mitGereinigtemHtml, stileMitNonce } =
            await import('./trusted-types');
        expect(stileMitNonce('<svg><style>a{}</style></svg>')).toBe(
            '<svg><style>a{}</style></svg>',
        );
        const script = document.createElement('script');
        script.setAttribute('nonce', 'abc123');
        document.head.appendChild(script);
        const stil = await mitGereinigtemHtml(String, () =>
            Promise.resolve(document.createElement('style')),
        );
        expect(stil.nonce).toBe('abc123');
        expect(Object.hasOwn(document, 'createElement')).toBe(false);
        expect(stileMitNonce('<svg><style nonce="">a{}</style></svg>')).toBe(
            '<svg><style nonce="abc123">a{}</style></svg>',
        );
    });

    it('liest die Nonce der Seite', async () => {
        const { cspNonce } = await import('./trusted-types');
        expect(cspNonce()).toBeUndefined();
        const script = document.createElement('script');
        script.setAttribute('nonce', 'abc123');
        document.head.appendChild(script);
        expect(cspNonce()).toBe('abc123');
    });
});
