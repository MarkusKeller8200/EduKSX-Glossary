import { Head, Link, router, usePage } from '@inertiajs/react';
import { Funnel, LayoutGrid, List, Table2 } from '@eduksx/ui/lucide';
import {
    useEffect,
    useMemo,
    useRef,
    useState,
    lazy,
    Suspense,
    type CSSProperties,
} from 'react';
import AlphabetLeiste from '@/components/alphabet-leiste';
import ExportMenu from '@/components/export-menu';
import LabelFilter from '@/components/label-filter';
import TermCard from '@/components/term-card';
import { Button } from '@/components/ui/button';
import {
    DataTable,
    ToggleGroup,
    PageHeader,
    SearchField,
    EmptyState,
    Card,
    CardContent,
} from '@eduksx/ui';
import {
    AlphabetBar,
    FilterChips,
    ModuleSymbol,
    ALPHABET,
    letterOf,
} from '@eduksx/ui/experimental';
import { filterGlossary } from '@/lib/filter-glossary';
import { useHandy } from '@/hooks/use-handy';
import { isCurrentStatus } from '@/lib/colors';
import { meldeSucheOhneTreffer } from '@/lib/search-miss';
import { cn } from '@/lib/utils';
import {
    ListBadge,
    ListBadges,
    ResearchBadge,
    StatusBadge,
    VersionTag,
} from '@/components/tags';

// PDF-Dialog und Druckansicht erst beim Öffnen laden (#137)
const GlossaryPdfDialog = lazy(
    () => import('@/components/glossary-pdf-dialog'),
);

type Begriff = {
    slug: string;
    abkuerzung: string;
    bezeichnung: string;
    kurz: string;
    kategorien: string[];
    herkunft: string[];
    status: string;
    code: string;
    beschreibung: string;
    url: string;
    aliase: string[];
    schreibweisen: string[];
    gueltigAb: string | null;
    gueltigBis: string | null;
    suchbegriffe: string;
    version: number;
    veroeffentlichtAm: string | null;
    recherche?: string | null;
    persoenlich?: boolean;
    organisation?: boolean;
    suche: string;
};

/** Ansicht der Liste (#213): Balken (Vorgabe), Tabelle oder Kacheln; im Browser gemerkt */
type Ansicht = 'balken' | 'tabelle' | 'kacheln';
const ANSICHT_KEY = 'glossary.ansicht';
const DETAILS_KEY = 'glossary.details';

function gespeicherteAnsicht(): Ansicht {
    try {
        const v = window.localStorage.getItem(ANSICHT_KEY);

        return v === 'tabelle' || v === 'kacheln' ? v : 'balken';
    } catch {
        return 'balken';
    }
}

/**
 * Suchfeld nur am Desktop automatisch fokussieren (#235): Auf dem Handy würde sonst sofort die Tastatur aufgehen.
 */
function mitAutofokus(): boolean {
    try {
        return (
            !window.matchMedia('(pointer: coarse)').matches &&
            window.matchMedia('(min-width: 640px)').matches
        );
    } catch {
        return true;
    }
}

function initial(b: Begriff): string {
    return letterOf(b.abkuerzung || b.bezeichnung);
}

/** Startseite: veröffentlichte Begriffe mit Suche, Index A–Z und Kategorien (#24, PUB-01/02). */
export default function Home({ begriffe }: { begriffe: Begriff[] }) {
    const { auth } = usePage().props;
    const [suche, setSuche] = useState('');
    const [autofokus] = useState(mitAutofokus);
    // Handy (#237): Index A–Z und Filter eingeklappt
    const [filterOffen, setFilterOffen] = useState(false);
    const handy = useHandy();
    const suchleiste = useRef<HTMLDivElement>(null);
    const [pdf, setPdf] = useState(false);
    const [buchstabe, setBuchstabe] = useState<string | null>(null);
    // Filter Kategorie und Herkunft, Mehrfachauswahl (#145)
    const [gewaehlt, setGewaehlt] = useState<string[]>([]);
    const [herkunft, setHerkunft] = useState<string[]>([]);
    const [ansicht, setAnsichtState] = useState<Ansicht>(gespeicherteAnsicht);
    // «Mehr Details» in der Balken-Ansicht (#428), im Browser gemerkt
    const [details, setDetailsState] = useState<boolean>(() => {
        try {
            return window.localStorage.getItem(DETAILS_KEY) === '1';
        } catch {
            return false;
        }
    });
    const setDetails = (v: boolean) => {
        setDetailsState(v);
        try {
            window.localStorage.setItem(DETAILS_KEY, v ? '1' : '0');
        } catch {
            // ohne Speicher: gilt bis zum Neuladen
        }
    };
    const setAnsicht = (v: Ansicht) => {
        setAnsichtState(v);
        try {
            window.localStorage.setItem(ANSICHT_KEY, v);
        } catch {
            // ohne Speicher: gilt bis zum Neuladen
        }
    };

    const kategorien = useMemo(
        () =>
            [...new Set(begriffe.flatMap((b) => b.kategorien))].sort((a, b) =>
                a.localeCompare(b, 'de-CH'),
            ),
        [begriffe],
    );
    const herkuenfte = useMemo(
        () =>
            [...new Set(begriffe.flatMap((b) => b.herkunft ?? []))].sort(
                (a, b) => a.localeCompare(b, 'de-CH'),
            ),
        [begriffe],
    );
    const vorhanden = useMemo(() => new Set(begriffe.map(initial)), [begriffe]);

    // Handy immer Kacheln (#246); die gewählte Ansicht bleibt für den Desktop gespeichert
    const sicht: Ansicht = handy ? 'kacheln' : ansicht;

    const aktiveFilter =
        (buchstabe === null ? 0 : 1) + gewaehlt.length + herkunft.length;

    const reset = () => {
        setSuche('');
        setBuchstabe(null);
        setGewaehlt([]);
        setHerkunft([]);
    };
    const chips = [
        ...(buchstabe
            ? [{ id: 'initial', label: 'Index', value: buchstabe }]
            : []),
        ...herkunft.map((value) => ({
            id: 'h:' + value,
            label: 'Herkunft',
            value,
        })),
        ...gewaehlt.map((value) => ({
            id: 'k:' + value,
            label: 'Kategorie',
            value,
        })),
    ];
    const removeFilter = (id: string) => {
        if (id === 'initial') setBuchstabe(null);
        else if (id.startsWith('h:'))
            setHerkunft((values) =>
                values.filter((value) => 'h:' + value !== id),
            );
        else
            setGewaehlt((values) =>
                values.filter((value) => 'k:' + value !== id),
            );
    };

    const q = suche.trim().toLowerCase();
    const liste = filterGlossary(begriffe, q, buchstabe, gewaehlt, herkunft);

    // Suche ohne Treffer (#285): nur wenn der Suchtext allein nichts findet, nach einer Pause beim Tippen
    const ohneTreffer =
        q.length >= 2 && !begriffe.some((b) => b.suche.includes(q));
    useEffect(() => {
        if (!ohneTreffer) {
            return;
        }
        const timer = window.setTimeout(() => meldeSucheOhneTreffer(q), 1500);
        return () => window.clearTimeout(timer);
    }, [ohneTreffer, q]);

    const anzahl = (
        <p className="text-sm text-muted-foreground" aria-live="polite">
            {liste.length === 1 ? '1 Begriff' : `${liste.length} Begriffe`}
            {liste.length !== begriffe.length ? ` von ${begriffe.length}` : ''}
        </p>
    );

    // Export der sichtbaren Begriffe (#131): ab Recht «export», sonst ausgegraut mit Hinweis
    const export_ = (compact = false) => (
        <ExportMenu
            endpoint="/export"
            keys={liste.map((b) => b.slug)}
            allowed={auth.can.export === true}
            hint={
                auth.user
                    ? { text: 'Export ab Rolle Benutzer' }
                    : { text: 'Zum Exportieren anmelden', href: '/anmelden' }
            }
            onPdf={() => setPdf(true)}
            compact={compact}
        />
    );

    return (
        <>
            <Head title="Begriffe und Abkürzungen" />
            {/* Titel so gross wie auf den übrigen Seiten */}
            <PageHeader
                className="[&_h1]:text-3xl [&_h1]:font-semibold"
                title="Begriffe und Abkürzungen"
                description="Das öffentliche Glossar für Schweizer Volksschulen, Schulgemeinden und Gemeinden. Mit Erklärungen, Quellen und Gültigkeit."
                actions={
                    // nicht per Klasse: Campus-Symbole setzen ihre Anzeige selbst
                    handy ? undefined : (
                        <ModuleSymbol name="glossary" size={64} />
                    )
                }
            />

            {/* Handy (#244, #245): ab dem Suchfeld fixiert, darunter Filter, Anzahl und Export */}
            <div
                ref={suchleiste}
                className="sticky top-[var(--kopf-hoehe,0px)] z-10 -mx-4 mt-6 bg-seite px-4 py-2 desk:static desk:mx-0 desk:px-0 desk:py-0"
            >
                {/* Handy quer (#253): Suchfeld und Leiste auf einer Zeile */}
                <div
                    className={cn(
                        handy &&
                            'flex flex-col gap-2 sm:flex-row sm:items-center',
                    )}
                >
                    <div
                        className={cn(
                            'flex flex-wrap items-center gap-3',
                            handy && 'sm:min-w-0 sm:flex-1',
                        )}
                    >
                        <div className="w-full max-w-xl">
                            <label htmlFor="suche" className="sr-only">
                                Begriff suchen
                            </label>
                            <SearchField
                                id="suche"
                                placeholder="Begriff oder Abkürzung suchen …"
                                value={suche}
                                onValueChange={setSuche}
                                autoFocus={autofokus}
                            />
                        </div>
                        {handy ? null : export_()}
                    </div>

                    {handy ? (
                        <div className="flex items-center gap-2">
                            <Button
                                variant="outline"
                                className="shrink-0"
                                onClick={() => setFilterOffen(!filterOffen)}
                                aria-expanded={filterOffen}
                                aria-controls="filter-bereich"
                            >
                                <Funnel aria-hidden /> Filter
                                {aktiveFilter > 0 ? (
                                    <span className="rounded-full bg-primary px-1.5 text-xs text-primary-foreground">
                                        {aktiveFilter}
                                    </span>
                                ) : null}
                            </Button>
                            {anzahl}
                            <div className="ml-auto shrink-0">
                                {export_(true)}
                            </div>
                        </div>
                    ) : null}
                </div>

                <div
                    id="filter-bereich"
                    className={cn(
                        handy && 'max-h-[50dvh] overflow-y-auto',
                        handy && !filterOffen && 'hidden',
                    )}
                >
                    <AlphabetBar
                        label="Index A–Z"
                        className="mt-4"
                        letters={[...ALPHABET, '#']}
                        available={vorhanden}
                        current={buchstabe}
                        onSelect={(l) =>
                            setBuchstabe(buchstabe === l ? null : l)
                        }
                    />

                    <div className="mt-3 grid gap-2">
                        <LabelFilter
                            list="herkunft"
                            title="Herkunft"
                            labels={herkuenfte}
                            selected={herkunft}
                            onChange={setHerkunft}
                        />
                        <LabelFilter
                            list="kategorien"
                            title="Kategorie"
                            labels={kategorien}
                            selected={gewaehlt}
                            onChange={setGewaehlt}
                        />
                    </div>
                </div>
            </div>

            <FilterChips
                filters={chips}
                onRemove={removeFilter}
                onClear={() => {
                    setBuchstabe(null);
                    setHerkunft([]);
                    setGewaehlt([]);
                }}
                className="mt-3"
            />

            {/* Desktop: Anzahl und Ansicht bleiben beim Scrollen unter der Kopfzeile (#238); Handy immer Kacheln (#246) */}
            {handy ? null : (
                <div className="sticky top-[var(--kopf-hoehe,0px)] z-10 -mx-4 mt-4 flex flex-wrap items-center justify-between gap-2 bg-seite px-4 py-2">
                    {anzahl}
                    <div className="flex items-center gap-2">
                        {ansicht === 'balken' ? (
                            <Button
                                type="button"
                                size="sm"
                                variant={details ? 'default' : 'outline'}
                                aria-pressed={details}
                                onClick={() => setDetails(!details)}
                            >
                                Mehr Details
                            </Button>
                        ) : null}
                        <ToggleGroup<Ansicht>
                            label="Ansicht"
                            iconOnly
                            value={ansicht}
                            onChange={setAnsicht}
                            options={[
                                {
                                    value: 'balken',
                                    label: 'Balken',
                                    icon: <List />,
                                },
                                {
                                    value: 'tabelle',
                                    label: 'Tabelle',
                                    icon: <Table2 />,
                                },
                                {
                                    value: 'kacheln',
                                    label: 'Kacheln',
                                    icon: <LayoutGrid />,
                                },
                            ]}
                        />
                    </div>
                </div>
            )}

            {liste.length === 0 ? null : sicht === 'balken' ? (
                <Card className="mt-2">
                    <CardContent>
                        {/* Schriftgrösse wie bisher, die Karte setzt sonst text-sm */}
                        <ul className="text-base">
                            {liste.map((b) => (
                                // jeder zweite Balken leicht hinterlegt (#425)
                                <li
                                    key={b.slug}
                                    className="border-b border-border last:border-b-0 even:bg-muted/40"
                                >
                                    <Link
                                        href={`/begriffe/${b.slug}`}
                                        className="block px-2 py-3 hover:bg-accent/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                    >
                                        <span className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                            {b.abkuerzung ? (
                                                <span
                                                    className="font-semibold"
                                                    translate="no"
                                                >
                                                    {b.abkuerzung}
                                                </span>
                                            ) : (
                                                <abbr
                                                    title="keine Abkürzung"
                                                    className="text-xs font-semibold text-muted-foreground no-underline"
                                                >
                                                    k. Abk.
                                                </abbr>
                                            )}
                                            <span translate="no">
                                                {b.bezeichnung}
                                            </span>
                                            {/* Kategorien direkt nach dem Begriff, Herkunft rechtsbündig (#425) */}
                                            <Labels
                                                titel="Kategorie"
                                                list="kategorien"
                                                labels={b.kategorien}
                                            />
                                            {!isCurrentStatus(b.status) ? (
                                                <StatusBadge
                                                    status={b.status}
                                                />
                                            ) : null}
                                            <span className="ml-auto flex items-baseline gap-3">
                                                <Labels
                                                    titel="Herkunft"
                                                    list="herkunft"
                                                    labels={b.herkunft}
                                                />
                                                <span className="flex items-baseline gap-1">
                                                    <ResearchBadge
                                                        basis={b.recherche}
                                                        compact
                                                    />
                                                    <VersionTag
                                                        version={b.version}
                                                    />
                                                </span>
                                            </span>
                                        </span>
                                        {b.kurz ? (
                                            <span className="mt-1 block text-sm text-muted-foreground">
                                                {b.kurz}
                                            </span>
                                        ) : null}
                                        {/* immer, wenn gesetzt (#428): Gültigkeit und eigene Darstellung */}
                                        <ImmerSichtbar b={b} />
                                    </Link>
                                    {details ? <Details b={b} /> : null}
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            ) : sicht === 'kacheln' ? (
                <ul
                    className={cn(
                        'mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3',
                        handy && 'pr-6',
                    )}
                >
                    {liste.map((b) => (
                        <li
                            key={b.slug}
                            data-initial={initial(b)}
                            className="min-w-0 cursor-pointer rounded-xl border border-border bg-card p-3 shadow-card select-none hover:bg-accent/30 desk:select-text"
                            onClick={(e) => {
                                // Ganze Kachel öffnet die Details (#249); Links und Knöpfe darin behalten ihr Ziel
                                if (
                                    // Klicks aus Dialogen (Portal) und auf Links/Knöpfe nicht umleiten
                                    !e.currentTarget.contains(
                                        e.target as Node,
                                    ) ||
                                    (e.target as HTMLElement).closest(
                                        'a, button',
                                    ) ||
                                    window.getSelection()?.toString()
                                ) {
                                    return;
                                }
                                router.visit(`/begriffe/${b.slug}`);
                            }}
                        >
                            <TermCard
                                begriff={b}
                                href={`/begriffe/${b.slug}`}
                                oeffentlich
                            />
                        </li>
                    ))}
                </ul>
            ) : null}
            {/* Scroll-Leiste A–Z auf dem Handy (#254) */}
            {handy && sicht === 'kacheln' && liste.length > 0 ? (
                <AlphabetLeiste
                    buchstaben={[...ALPHABET, '#']}
                    vorhanden={new Set(liste.map(initial))}
                    oben={suchleiste}
                />
            ) : null}
            {liste.length > 0 && sicht === 'tabelle' ? (
                // Kopf der Tabelle bleibt unter der Leiste mit Anzahl und Ansicht stehen
                <div
                    className="mt-2"
                    style={
                        {
                            '--tabelle-oben':
                                'calc(var(--kopf-hoehe, 0px) + 3.25rem)',
                        } as CSSProperties
                    }
                >
                    {/* Tabelle ohne Funktionen (#213): Suche, Filter, Anzahl und Export hat die Seite, hier nur Sortieren */}
                    <DataTable<Begriff & { id: string }>
                        resizable
                        storageKey="glossary.startseite"
                        scroll="page"
                        exportable={false}
                        searchable={false}
                        filterable={false}
                        columnPicker={false}
                        className="[&_[data-slot=data-table-toolbar]]:hidden"
                        caption="Begriffe"
                        rows={liste.map((b) => ({ ...b, id: b.slug }))}
                        columns={[
                            {
                                key: 'abkuerzung',
                                label: 'Abkürzung',
                                width: 120,
                                pin: 'left',
                                sortValue: (b) => b.abkuerzung,
                                cell: (b) => (
                                    <Link
                                        href={`/begriffe/${b.slug}`}
                                        className="font-semibold text-link underline-offset-4 hover:underline"
                                        translate="no"
                                    >
                                        {b.abkuerzung || '–'}
                                    </Link>
                                ),
                            },
                            {
                                key: 'bezeichnung',
                                label: 'Bezeichnung',
                                width: 240,
                                wrap: true,
                                cell: (b) => (
                                    <span translate="no">{b.bezeichnung}</span>
                                ),
                            },
                            {
                                key: 'kurz',
                                label: 'Kurzbeschreibung',
                                width: 360,
                                wrap: true,
                                cell: (b) => (
                                    <span translate="no">{b.kurz}</span>
                                ),
                            },
                            {
                                key: 'herkunft',
                                label: 'Herkunft',
                                sortValue: (b) => b.herkunft.join(', '),
                                cell: (b) => (
                                    <span className="flex flex-wrap gap-1">
                                        <ListBadges
                                            list="herkunft"
                                            labels={b.herkunft}
                                        />
                                    </span>
                                ),
                            },
                            {
                                key: 'kategorien',
                                label: 'Kategorien',
                                sortValue: (b) => b.kategorien.join(', '),
                                cell: (b) => (
                                    <span className="flex flex-wrap gap-1">
                                        <ListBadges
                                            list="kategorien"
                                            labels={b.kategorien}
                                        />
                                    </span>
                                ),
                            },
                            {
                                key: 'status',
                                label: 'Status',
                                cell: (b) => <StatusBadge status={b.status} />,
                            },
                            {
                                key: 'recherche',
                                label: 'KI',
                                sortValue: (b) =>
                                    b.recherche === 'ai_assisted' ? 1 : 0,
                                cell: (b) => (
                                    <ResearchBadge
                                        basis={b.recherche}
                                        compact
                                    />
                                ),
                            },
                            {
                                key: 'version',
                                label: 'Version',
                                cell: (b) => <VersionTag version={b.version} />,
                            },
                        ]}
                    />
                </div>
            ) : null}

            {begriffe.length > 0 && liste.length === 0 ? (
                <EmptyState
                    className="mt-4"
                    title="Keine Treffer"
                    description="Ändern Sie die Suche oder entfernen Sie einen Filter."
                    action={
                        <Button variant="outline" onClick={reset}>
                            Suche und Filter zurücksetzen
                        </Button>
                    }
                />
            ) : null}
            {begriffe.length === 0 ? (
                <p className="mt-6 text-muted-foreground">
                    Noch keine Begriffe veröffentlicht.
                </p>
            ) : null}

            {pdf ? (
                <Suspense fallback={null}>
                    <GlossaryPdfDialog
                        open={pdf}
                        onOpenChange={setPdf}
                        quelle="/export?format=json"
                        gefiltert={liste.map((b) => b.slug)}
                    />
                </Suspense>
            ) : null}

            <p className="mt-8 text-sm">
                Fehlt ein Begriff?{' '}
                <Link
                    href="/vorschlaege/neu"
                    className="text-link underline underline-offset-4"
                >
                    Begriff vorschlagen
                </Link>
            </p>
        </>
    );
}

/** Labels einer Liste in einer Zeile mit kleiner Beschriftung davor (#425). */
function Labels({
    titel,
    list,
    labels,
}: {
    titel: string;
    list: 'kategorien' | 'herkunft';
    labels: string[];
}) {
    if (labels.length === 0) {
        return null;
    }

    return (
        <span className="inline-flex flex-wrap items-baseline gap-1">
            <span className="text-xs tracking-wide text-muted-foreground uppercase">
                {titel}
            </span>
            {labels.map((l) => (
                <ListBadge key={l} list={list} label={l} />
            ))}
        </span>
    );
}

const datumCH = (iso: string | null): string =>
    iso ? new Date(iso).toLocaleDateString('de-CH') : '';

/** Gültigkeit und Hinweis «angepasst» – kurz und inhaltlich wichtig, deshalb immer (#428). */
function ImmerSichtbar({ b }: { b: Begriff }) {
    const gueltig = [
        b.gueltigAb ? `ab ${datumCH(b.gueltigAb)}` : '',
        b.gueltigBis ? `bis ${datumCH(b.gueltigBis)}` : '',
    ]
        .filter(Boolean)
        .join(' ');
    const angepasst = b.persoenlich
        ? 'angepasst (meine Darstellung)'
        : b.organisation
          ? 'angepasst (Organisation)'
          : '';
    if (!gueltig && !angepasst) {
        return null;
    }

    return (
        <span className="mt-1 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
            {gueltig ? <span>Gültig {gueltig}</span> : null}
            {angepasst ? (
                <span className="rounded bg-accent px-1.5 text-accent-foreground">
                    {angepasst}
                </span>
            ) : null}
        </span>
    );
}

/** «Mehr Details» (#428): Aliase, Beschreibung, Quelle, Permalink, Datum der Version – ausserhalb des Zeilen-Links. */
function Details({ b }: { b: Begriff }) {
    const aliase = [...b.aliase, ...b.schreibweisen].join(', ');

    return (
        <div className="grid gap-1 px-2 pb-3 text-xs text-muted-foreground">
            {aliase ? (
                <p translate="no">
                    <span className="font-medium text-foreground/70">
                        Auch:
                    </span>{' '}
                    {aliase}
                </p>
            ) : null}
            {b.beschreibung ? (
                <p
                    className="line-clamp-2 whitespace-pre-line"
                    title={b.beschreibung}
                    translate="no"
                >
                    {b.beschreibung}
                </p>
            ) : null}
            <p className="flex flex-wrap items-center gap-x-4 gap-y-1">
                {b.url ? (
                    <a
                        href={b.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="text-link hover:underline"
                    >
                        Quelle ↗
                    </a>
                ) : null}
                {b.code ? (
                    <a
                        href={`/g/${b.code}`}
                        className="inline-flex min-h-[24px] items-center font-mono text-link hover:underline"
                        title="Permalink"
                    >
                        /g/{b.code}
                    </a>
                ) : null}
                {b.veroeffentlichtAm ? (
                    <span>
                        Version {b.version} veröffentlicht am{' '}
                        {datumCH(b.veroeffentlichtAm)}
                    </span>
                ) : null}
            </p>
        </div>
    );
}
