import { Link } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    FileCodeCorner,
    FileSpreadsheet,
    FileText,
    Sheet,
} from '@eduksx/ui/lucide';
import { useState } from 'react';
import { DropdownMenu, type MenuItem } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
type Format = 'xlsx' | 'csv' | 'md';

/** Icon-Farben angelehnt an die Produkte (#247): Excel/CSV grün, PDF rot, Markdown neutral; dunkel heller. */
const FARBE: Record<Format | 'pdf', string> = {
    xlsx: 'text-[#1d6f42] dark:text-[#4cc38a]',
    csv: 'text-[#107c41] dark:text-[#5fd39a]',
    pdf: 'text-[#d93025] dark:text-[#f2786f]',
    md: 'text-foreground',
};
type Umfang = 'sichtbar' | 'vollstaendig';

/** XSRF-Token aus dem Cookie (Laravel prüft den Header X-XSRF-TOKEN). */
function xsrf(): string {
    const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return m ? decodeURIComponent(m[1]) : '';
}

/**
 * Export-Menü (#131, wie im Intranet): sichtbare Zeilen als Excel (sichtbare Spalten), CSV, Excel vollständig,
 * PDF (Dialog) und Markdown, je mit Icon (#234). Der Server prüft das Recht; ohne Recht ist der Knopf ausgegraut mit Hinweis.
 */
export default function ExportMenu({
    endpoint,
    keys,
    allowed,
    hint,
    onPdf,
    compact = false,
}: {
    /** `/export` (veröffentlicht) bzw. `/admin/export` (Arbeitsstand) */
    endpoint: string;
    /** IDs oder Slugs der sichtbaren Zeilen in angezeigter Reihenfolge; ohne Angabe alle */
    keys?: string[];
    allowed: boolean;
    /** Hinweis ohne Recht, z. B. «Zum Exportieren anmelden» */
    hint?: { text: string; href?: string; link?: string };
    onPdf?: () => void;
    /** Handy-Leiste (#245): Hinweis ohne Recht nur als Tooltip */
    compact?: boolean;
}) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const n = keys?.length ?? null;

    const download = async (format: Format, umfang: Umfang) => {
        setBusy(true);
        setError(null);
        try {
            const res = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/octet-stream, application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrf(),
                },
                body: JSON.stringify(
                    keys ? { format, umfang, keys } : { format, umfang },
                ),
            });
            if (!res.ok) {
                throw new Error(String(res.status));
            }
            const name =
                /filename="([^"]+)"/.exec(
                    res.headers.get('Content-Disposition') ?? '',
                )?.[1] ?? `glossary.${format}`;
            const url = URL.createObjectURL(await res.blob());
            const a = document.createElement('a');
            a.href = url;
            a.download = name;
            document.body.append(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch {
            setError(
                'Der Export ist fehlgeschlagen. Bitte neu laden und nochmals versuchen.',
            );
        } finally {
            setBusy(false);
        }
    };

    if (!allowed) {
        return (
            <span className="inline-flex flex-wrap items-center gap-2">
                <Button
                    variant="outline"
                    disabled
                    aria-describedby={compact ? undefined : 'export-hinweis'}
                    aria-label={
                        compact && hint ? `Export – ${hint.text}` : undefined
                    }
                    title={hint?.text}
                >
                    <Download aria-hidden /> Export
                    <ChevronDown aria-hidden />
                </Button>
                {hint && !compact ? (
                    <span
                        id="export-hinweis"
                        className="text-sm text-muted-foreground"
                    >
                        {hint.text}
                        {hint.href ? (
                            <>
                                {' – '}
                                <Link
                                    href={hint.href}
                                    className="inline-flex min-h-[24px] items-center text-link underline underline-offset-4"
                                >
                                    {hint.link ?? 'Anmelden'}
                                </Link>
                            </>
                        ) : null}
                    </span>
                ) : null}
            </span>
        );
    }

    const zeilen = n === null ? 'alle Begriffe' : `sichtbare Zeilen (${n})`;
    const leer = n === 0;
    const eintraege: MenuItem[] = [
        {
            id: 'xlsx',
            label: `Excel, sichtbare Spalten – ${zeilen}`,
            icon: <FileSpreadsheet className={FARBE.xlsx} />,
            disabled: leer,
            onSelect: () => void download('xlsx', 'sichtbar'),
        },
        {
            id: 'csv',
            label: `CSV, sichtbare Spalten – ${zeilen}`,
            icon: <Sheet className={FARBE.csv} />,
            disabled: leer,
            onSelect: () => void download('csv', 'sichtbar'),
        },
        {
            id: 'vollstaendig',
            label: `Excel vollständig (alle Daten) – ${zeilen}`,
            icon: <FileSpreadsheet className={FARBE.xlsx} />,
            disabled: leer,
            separatorBefore: true,
            onSelect: () => void download('xlsx', 'vollstaendig'),
        },
        ...(onPdf
            ? [
                  {
                      id: 'pdf',
                      label: `PDF … – ${zeilen}`,
                      icon: <FileText className={FARBE.pdf} />,
                      disabled: leer,
                      onSelect: onPdf,
                  },
              ]
            : []),
        {
            id: 'md',
            label: `Markdown – ${zeilen}`,
            icon: <FileCodeCorner className={FARBE.md} />,
            disabled: leer,
            onSelect: () => void download('md', 'sichtbar'),
        },
    ];

    return (
        // Menü so breit wie sein Inhalt, sonst brechen die Einträge um
        <span className="inline-flex flex-wrap items-center gap-2 [&_[role=menu]]:w-max">
            <DropdownMenu
                label="Export"
                trigger={null}
                items={eintraege}
                renderTrigger={(p) => (
                    <Button variant="outline" disabled={busy} {...p}>
                        <Download aria-hidden />
                        {busy ? 'Export läuft …' : 'Export'}
                        <ChevronDown aria-hidden />
                    </Button>
                )}
            />
            {error ? (
                <span className="text-sm text-destructive" role="alert">
                    {error}
                </span>
            ) : null}
        </span>
    );
}
