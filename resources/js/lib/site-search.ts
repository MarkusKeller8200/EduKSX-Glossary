import { buildSitemap } from '@/lib/sitemap';
import type { SitemapNode } from '@/lib/sitemap';
import type { SharedData } from '@/types';

/** Ziele der Suche in der Kopfzeile (#866), ohne Symbole und Navigation (die ergänzt `components/site-search.tsx`). */
export type SuchZiel = {
    id: string;
    group: string;
    label: string;
    /** weitere Suchwörter, nicht sichtbar */
    keywords?: string;
    /** ohne Eingabe zeigen */
    suggested?: boolean;
    href: string;
    /** Adresse der Seite für das Symbol; fehlt bei Begriffen */
    pfad?: string;
};

/** Eintrag aus `/api/v1/index`: nur veröffentlichte Begriffe */
export type IndexEintrag = {
    code: string;
    abbreviation: string | null;
    name: string;
    aliases: string[];
};

/** Seiten aus der Sitemap: nur, was die Person mit ihren Rechten öffnen darf. Ohne Eingabe stehen die Menüpunkte da. */
export function seitenZiele(auth: SharedData['auth']): SuchZiel[] {
    const flach = (node: SitemapNode, group: string): SuchZiel[] => [
        ...(node.href
            ? [
                  {
                      id: `seite:${node.id}`,
                      group,
                      label: node.label,
                      suggested: node.reach === 'menu',
                      href: node.href,
                      pfad: node.path,
                  },
              ]
            : []),
        ...node.children.flatMap((kind) => flach(kind, group)),
    ];

    return buildSitemap(auth).flatMap((abschnitt) =>
        abschnitt.nodes.flatMap((node) => flach(node, abschnitt.label)),
    );
}

/** Rang eines Begriffs: genaue Abkürzung, Anfang der Abkürzung, Anfang der Bezeichnung, übrige */
function rang(b: IndexEintrag, eingabe: string): number {
    const abkuerzung = b.abbreviation?.toLowerCase() ?? '';
    if (abkuerzung === eingabe) {
        return 0;
    }
    if (abkuerzung.startsWith(eingabe)) {
        return 1;
    }

    return b.name.toLowerCase().startsWith(eingabe) ? 2 : 3;
}

/**
 * Begriffe als Ziele, passende zuerst: Die Suche aus dem Paket filtert, ordnet aber nicht und zeigt höchstens 50 Treffer.
 * Ohne das ginge «IT» zwischen allen Wörtern mit «it» unter.
 */
export function begriffZiele(
    eintraege: IndexEintrag[],
    eingabe = '',
): SuchZiel[] {
    const text = eingabe.trim().toLowerCase();
    const sortiert = text
        ? eintraege.toSorted((a, b) => rang(a, text) - rang(b, text))
        : eintraege;

    return sortiert.map((b) => ({
        id: `begriff:${b.code}`,
        group: 'Begriffe',
        label:
            b.abbreviation && b.abbreviation !== b.name
                ? `${b.abbreviation} – ${b.name}`
                : b.name,
        keywords: b.aliases.join(' '),
        href: `/g/${b.code}`,
    }));
}
