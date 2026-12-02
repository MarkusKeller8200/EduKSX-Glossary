/** Teil eines Wortvergleichs (#529). */
export type DiffTeil = { art: 'gleich' | 'entfernt' | 'neu'; text: string };

/**
 * Wortunterschiede zwischen zwei Texten (längste gemeinsame Teilfolge über Wörter und Leerraum). Für sehr lange Texte
 * (über 4000 Teile je Seite) wird nur ganz ersetzt, damit die Seite schnell bleibt.
 */
export function diffWords(a: string, b: string): DiffTeil[] {
    const x = a.split(/(\s+)/).filter((t) => t !== '');
    const y = b.split(/(\s+)/).filter((t) => t !== '');
    if (x.length > 4000 || y.length > 4000) {
        return [
            { art: 'entfernt', text: a },
            { art: 'neu', text: b },
        ];
    }
    const n = x.length;
    const m = y.length;
    // Tabelle der Längen von hinten
    const lcs: Uint32Array[] = Array.from(
        { length: n + 1 },
        () => new Uint32Array(m + 1),
    );
    for (let i = n - 1; i >= 0; i--) {
        for (let j = m - 1; j >= 0; j--) {
            lcs[i][j] =
                x[i] === y[j]
                    ? lcs[i + 1][j + 1] + 1
                    : Math.max(lcs[i + 1][j], lcs[i][j + 1]);
        }
    }
    const out: DiffTeil[] = [];
    const push = (art: DiffTeil['art'], text: string) => {
        const last = out[out.length - 1];
        if (last && last.art === art) {
            last.text += text;
        } else {
            out.push({ art, text });
        }
    };
    let i = 0;
    let j = 0;
    while (i < n && j < m) {
        if (x[i] === y[j]) {
            push('gleich', x[i]);
            i++;
            j++;
        } else if (lcs[i + 1][j] >= lcs[i][j + 1]) {
            push('entfernt', x[i++]);
        } else {
            push('neu', y[j++]);
        }
    }
    while (i < n) {
        push('entfernt', x[i++]);
    }
    while (j < m) {
        push('neu', y[j++]);
    }
    return out;
}
