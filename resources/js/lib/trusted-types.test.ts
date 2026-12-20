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
        const { trustedTypesVorbereiten, inertiaHtmlZulassen } =
            await import('./trusted-types');
        trustedTypesVorbereiten();
        trustedTypesVorbereiten();
        expect(createPolicy).toHaveBeenCalledOnce();
        expect(createPolicy).toHaveBeenCalledWith('default', {
            createHTML: inertiaHtmlZulassen,
        });
    });

    it('tut ohne Trusted Types nichts', async () => {
        const { trustedTypesVorbereiten } = await import('./trusted-types');
        expect(() => trustedTypesVorbereiten()).not.toThrow();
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
