import { afterEach, expect, test } from 'vitest';

import { openReportDialog } from '../src/report';

afterEach(() => document.body.replaceChildren());

test('der Freitext trägt den Hinweis «keine Angaben zu Personen» (#875)', () => {
    openReportDialog(document, {
        word: 'KESB',
        kind: 'fehlt',
        send: async () => ({ ok: true, text: 'Danke!' }),
    });
    const shadow = document.querySelector('[data-glossary-ignore]')?.shadowRoot;
    const feld = shadow?.querySelector('textarea');
    const id = feld?.getAttribute('aria-describedby') ?? '';
    expect(shadow?.querySelector(`#${id}`)?.textContent).toBe(
        'Bitte keine Angaben zu Personen.',
    );
});
