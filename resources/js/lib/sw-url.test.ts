import { afterEach, describe, expect, it, vi } from 'vitest';

afterEach(() => {
    vi.unstubAllGlobals();
    vi.resetModules();
});

describe('serviceWorkerUrl (#512)', () => {
    it('gibt ohne Trusted Types die Adresse zurück', async () => {
        const { serviceWorkerUrl } = await import('./sw-url');
        expect(serviceWorkerUrl()).toBe('/sw.js');
    });

    it('nutzt die Regel glossary-sw und lässt nur /sw.js zu', async () => {
        const createPolicy = vi.fn(
            (
                _name: string,
                rules: { createScriptURL: (url: string) => string },
            ) => ({
                createScriptURL: (url: string) => ({
                    trusted: rules.createScriptURL(url),
                }),
                rules,
            }),
        );
        vi.stubGlobal('trustedTypes', { createPolicy });
        const { serviceWorkerUrl } = await import('./sw-url');
        expect(serviceWorkerUrl()).toEqual({ trusted: '/sw.js' });
        expect(createPolicy).toHaveBeenCalledOnce();
        expect(createPolicy.mock.calls[0][0]).toBe('glossary-sw');
        const rules = createPolicy.mock.calls[0][1];
        expect(() =>
            rules.createScriptURL('https://boese.example/x.js'),
        ).toThrow();
    });
});
