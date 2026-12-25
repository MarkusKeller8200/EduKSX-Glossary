import { Head, Link, router } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { confirmAction } from '@/components/confirm-dialog';

type Kandidat = {
    id: string;
    wort: string;
    art: 'missing' | 'wrong';
    kanal: string;
    anzahl: number;
    begriff: { id: string; titel: string } | null;
    adresse: string | null;
    kommentare: string[];
    angemeldet: boolean;
    zuletzt: string | null;
    grund: string | null;
    /** Bewertung über alle Kanäle (#604) */
    punkte: number;
    kanaele: string[];
    gesucht: number;
    /** Langform und Fundstellen aus beobachteten Quellen (#603) */
    langform: string | null;
    fundstellen: { url: string; text: string }[];
    recherchiert: string | null;
};

const STATUS: Record<string, string> = {
    new: 'Neu',
    accepted: 'Erledigt',
    rejected: 'Verworfen',
    alias: 'Alias',
};

const KANAL: Record<string, string> = {
    extension: 'Erweiterung',
    embed: 'Einbindung',
    text: 'Text prüfen',
    public: 'Text prüfen (öffentlich)',
    source: 'Beobachtete Quelle',
    search: 'Suche',
};

/** Neuer Entwurf aus dem Kandidaten: Kürzel, Langform (#603) und Herkunft der Meldung als Notiz. */
function entwurfLink(k: Kandidat) {
    const p = new URLSearchParams({
        official_abbreviation: k.wort,
        kandidat: k.id,
    });
    if (k.langform) {
        p.set('official_name', k.langform);
    }
    const quelle = k.fundstellen[0]?.url ?? k.adresse;
    if (quelle) {
        p.set('note', `Gefunden auf ${quelle}`);
    }

    return `/admin/begriffe/neu?${p.toString()}`;
}

/**
 * Kandidaten aus Browser-Erweiterung und Einbindung (#480): fehlende Begriffe als Entwurf anlegen, falsche
 * Erklärungen im Begriff korrigieren, Unpassendes verwerfen (kommt nicht wieder).
 */
export default function Candidates({
    status,
    kandidaten,
    anzahl,
}: {
    status: string;
    kandidaten: Kandidat[];
    anzahl: number;
}) {
    const alsAlias = (k: Kandidat) => {
        // #435: Kürzel bzw. Code des bestehenden Begriffs, zu dem das Wort als Alias gehört
        const begriff = window.prompt(
            `«${k.wort}» ist ein Alias von welchem Begriff? Kürzel oder Code eingeben:`,
        );
        if (begriff === null || begriff.trim() === '') {
            return;
        }
        router.post(
            `/admin/kandidaten/${k.id}/entscheid`,
            { entscheid: 'alias', begriff: begriff.trim() },
            { preserveScroll: true },
        );
    };
    const entscheiden = async (k: Kandidat, entscheid: string) => {
        if (
            entscheid === 'rejected' &&
            !(await confirmAction(
                `«${k.wort}» verwerfen? Weitere Meldungen dieses Worts zählen nur noch hoch.`,
            ))
        ) {
            return;
        }
        router.post(
            `/admin/kandidaten/${k.id}/entscheid`,
            { entscheid },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Kandidaten" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Kandidaten
            </h1>
            <p className="mt-2 max-w-prose text-sm text-muted-foreground">
                Aus Erweiterung, Einbindung, Text prüfen, Suchen ohne Treffer
                und beobachteten Quellen – sortiert nach Punkten: je mehr
                Kanäle, Meldungen und Suchen, desto weiter oben. Langform und
                Fundstelle gibt es nur aus öffentlichen Quellen. Nichts davon
                ist öffentlich.
            </p>
            <nav className="mt-4 flex flex-wrap gap-2 text-sm">
                {Object.entries(STATUS).map(([key, label]) => (
                    <Link
                        key={key}
                        href={`/admin/kandidaten?status=${key}`}
                        className={`rounded-md border px-3 py-1 ${status === key ? 'border-primary-mark font-medium' : 'border-border'}`}
                    >
                        {label}
                        {key === 'new' ? ` (${anzahl})` : ''}
                    </Link>
                ))}
            </nav>

            {kandidaten.length === 0 ? (
                <p className="mt-6 text-sm text-muted-foreground">
                    Keine Kandidaten.
                </p>
            ) : (
                <ul className="mt-6 space-y-3">
                    {kandidaten.map((k) => (
                        <li
                            key={k.id}
                            className="rounded-lg border border-border p-3 text-sm"
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                <span
                                    className="text-base font-medium"
                                    translate="no"
                                >
                                    {k.wort}
                                </span>
                                <Badge variant="outline">
                                    {k.art === 'missing'
                                        ? 'fehlt'
                                        : 'Erklärung falsch'}
                                </Badge>
                                <Badge variant="secondary">{k.anzahl}×</Badge>
                                <Badge
                                    variant="outline"
                                    title="Punkte aus Meldungen, Kanälen, Suchen, Langform und Fundstellen"
                                >
                                    {k.punkte} Punkte
                                </Badge>
                                <span className="text-muted-foreground">
                                    {k.kanaele
                                        .map((c) => KANAL[c] ?? c)
                                        .join(', ')}
                                    {k.gesucht > 0
                                        ? ` · ${k.gesucht}× gesucht`
                                        : ''}
                                    {k.recherchiert ? ' · KI-recherchiert' : ''}
                                    {k.angemeldet ? ' · angemeldet' : ''}
                                    {k.zuletzt
                                        ? ` · ${new Date(k.zuletzt).toLocaleString('de-CH', { dateStyle: 'medium', timeStyle: 'short' })}`
                                        : ''}
                                </span>
                                {status === 'new' ? (
                                    <span className="ml-auto flex flex-wrap gap-2">
                                        {k.art === 'missing' ? (
                                            <Button size="sm" asChild>
                                                <Link href={entwurfLink(k)}>
                                                    Als Entwurf anlegen
                                                </Link>
                                            </Button>
                                        ) : k.begriff ? (
                                            <Button size="sm" asChild>
                                                <Link
                                                    href={`/admin/begriffe/${k.begriff.id}/bearbeiten`}
                                                >
                                                    Begriff bearbeiten
                                                </Link>
                                            </Button>
                                        ) : null}
                                        {k.art === 'wrong' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    entscheiden(k, 'accepted')
                                                }
                                            >
                                                Erledigt
                                            </Button>
                                        ) : null}
                                        {k.art === 'missing' ? (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => alsAlias(k)}
                                            >
                                                Als Alias …
                                            </Button>
                                        ) : null}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                entscheiden(k, 'rejected')
                                            }
                                        >
                                            Verwerfen
                                        </Button>
                                    </span>
                                ) : null}
                            </div>
                            {k.begriff ? (
                                <p className="mt-1">
                                    Begriff:{' '}
                                    <Link
                                        href={`/admin/begriffe/${k.begriff.id}`}
                                        className="text-link underline-offset-4 hover:underline"
                                    >
                                        {k.begriff.titel}
                                    </Link>
                                </p>
                            ) : null}
                            {k.langform ? (
                                <p className="mt-1">
                                    Langform:{' '}
                                    <span
                                        className="font-medium"
                                        translate="no"
                                    >
                                        {k.langform}
                                    </span>
                                </p>
                            ) : null}
                            {k.fundstellen.length > 0 ? (
                                <ul className="mt-1 space-y-1 text-muted-foreground">
                                    {k.fundstellen.map((f, i) => (
                                        <li key={i}>
                                            «{f.text}» –{' '}
                                            <a
                                                href={f.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="break-all text-link underline-offset-4 hover:underline"
                                            >
                                                {f.url}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                            {k.adresse ? (
                                <p className="mt-1 break-all text-muted-foreground">
                                    {k.adresse}
                                </p>
                            ) : null}
                            {k.kommentare.length > 0 ? (
                                <ul className="mt-2 list-disc space-y-1 pl-5">
                                    {k.kommentare.map((c, i) => (
                                        <li key={i}>{c}</li>
                                    ))}
                                </ul>
                            ) : null}
                            {k.grund ? (
                                <p className="mt-1 text-muted-foreground">
                                    Grund: {k.grund}
                                </p>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
