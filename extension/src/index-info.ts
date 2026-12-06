/** Stand des Index für das Menü (#634): erkannte Begriffe mit den Einstellungen, alle Begriffe, letzter Abruf. */
export type IndexInfo =
    | { ok: true; recognized: number; total: number; at: number }
    | { ok: false };

/** «812 von 1’024 Begriffen erkannt · Stand 06.12.2026, 20:45» */
export function indexText(info: IndexInfo): string {
    if (!info.ok) {
        return 'Index noch nicht geladen.';
    }
    const zahl = (n: number): string => n.toLocaleString('de-CH');
    const stand = new Date(info.at).toLocaleString('de-CH', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

    return `${zahl(info.recognized)} von ${zahl(info.total)} Begriffen erkannt · Stand ${stand}`;
}
