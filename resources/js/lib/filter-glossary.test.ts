import { expect, it } from 'vitest';
import { filterGlossary } from './filter-glossary';
const rows = [
    {
        suche: 'übertritt',
        abkuerzung: '',
        bezeichnung: 'Übertritt',
        kategorien: ['Schule'],
        herkunft: ['ZH'],
        code: 'u',
    },
    {
        suche: '2fa anmeldung',
        abkuerzung: '2FA',
        bezeichnung: 'Anmeldung',
        kategorien: ['ICT'],
        herkunft: ['CH'],
        code: '2',
    },
    {
        suche: 'übergang',
        abkuerzung: 'ÜG',
        bezeichnung: 'Übergang',
        kategorien: ['Schule'],
        herkunft: ['CH'],
        code: 'g',
    },
];
it('kombiniert Suchtext und Index mit Mehrfachauswahl je Filtergruppe', () => {
    expect(
        filterGlossary(rows, ' ÜBER ', 'U', ['Schule', 'ICT'], ['ZH']),
    ).toEqual([rows[0]]);
    expect(filterGlossary(rows, '', '#', [], [])).toEqual([rows[1]]);
    expect(filterGlossary(rows, '', 'U', [], ['CH'])).toEqual([rows[2]]);
    expect(filterGlossary(rows, '2FA', null, ['Schule'], [])).toEqual([]);
});
it('behält Schlüssel und Reihenfolge nach Zurücksetzen bei', () => {
    expect(filterGlossary(rows, '', null, [], []).map((x) => x.code)).toEqual([
        'u',
        '2',
        'g',
    ]);
    expect(filterGlossary([], '', null, [], [])).toEqual([]);
});
