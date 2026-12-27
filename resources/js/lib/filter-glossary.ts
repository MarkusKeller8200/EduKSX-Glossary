import { letterOf } from '@eduksx/ui/experimental';

type Entry = {
    suche: string;
    abkuerzung: string;
    bezeichnung: string;
    kategorien: string[];
    herkunft: string[];
};

/** Gleiche Auswahl und Reihenfolge für die drei Ansichten und den Export. */
export function filterGlossary<T extends Entry>(
    entries: T[],
    query: string,
    letter: string | null,
    categories: string[],
    sources: string[],
): T[] {
    const q = query.trim().toLowerCase();
    return entries.filter(
        (b) =>
            (!q || b.suche.includes(q)) &&
            (letter === null ||
                letterOf(b.abkuerzung || b.bezeichnung) === letter) &&
            (!categories.length ||
                b.kategorien.some((k) => categories.includes(k))) &&
            (!sources.length || b.herkunft.some((h) => sources.includes(h))),
    );
}
