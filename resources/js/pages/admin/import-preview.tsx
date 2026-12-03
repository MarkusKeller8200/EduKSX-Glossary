import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import DataGrid from '@/components/data-grid';

type Zeile = {
    zeile: number;
    art: 'neu' | 'geaendert' | 'fehler' | 'vorhanden';
    id: string;
    titel: string;
    meldungen: string[];
    aenderungen: Record<string, string>;
    werte: Record<string, string>;
    vorher: Record<string, string>;
    /** Seit dem letzten Import im Glossary geändert (#85) */
    geschuetzt?: string[];
};

type Auswahl = Record<
    string,
    { aus: boolean; felder_aus: string[]; werte: Record<string, string> }
>;

const ART = {
    neu: 'neu',
    geaendert: 'geändert',
    fehler: 'Fehler',
    vorhanden: 'existiert bereits',
} as const;

function Schalter({
    id,
    label,
    hinweis,
    checked,
    onChange,
}: {
    id: string;
    label: string;
    hinweis: string;
    checked: boolean;
    onChange: (v: boolean) => void;
}) {
    return (
        <label
            htmlFor={id}
            className="flex cursor-pointer items-start gap-2 text-sm"
            title={hinweis}
        >
            <input
                id={id}
                type="checkbox"
                role="switch"
                aria-checked={checked}
                className="mt-0.5"
                checked={checked}
                onChange={(e) => onChange(e.target.checked)}
            />
            <span>
                {label}
                <span className="block text-xs text-muted-foreground">
                    {hinweis}
                </span>
            </span>
        </label>
    );
}

const LINK_FELDER = ['URL', 'Weitere Links'];

/** «Titel | URL; URL» → Einträge (#536); getrennt nur an «;» vor einem Link. */
function linkTeile(text: string): { titel: string; url: string }[] {
    return text
        .split(/;\s*(?=(?:[^;|]*\|\s*)?https?:\/\/)/i)
        .map((t) => t.trim())
        .filter((t) => t !== '')
        .map((t) => {
            const m = /^(.*?)\s*\|\s*(\S+)$/.exec(t);
            return m
                ? { titel: m[1].trim(), url: m[2] }
                : { titel: '', url: t };
        });
}

/** Links klickbar anzeigen (#536), damit sich vor dem Import prüfen lässt, welcher Hauptlink sein soll. */
function LinkWert({ text }: { text: string }) {
    const teile = linkTeile(text);
    if (teile.length === 0) {
        return <>–</>;
    }
    return (
        <span className="block space-y-0.5">
            {teile.map((l) => (
                <span key={l.url} className="block">
                    {l.titel ? `${l.titel}: ` : ''}
                    <a
                        href={l.url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="break-all text-link underline underline-offset-2"
                    >
                        {l.url}
                    </a>
                </span>
            ))}
        </span>
    );
}

/**
 * Vorschau des Excel-Imports: neu, geändert, Fehler – erst «Übernehmen» speichert. Zeilen und Felder abwählen, alle
 * Felder anzeigen und Werte überschreiben (#505).
 */
export default function ImportPreview({
    token,
    datei,
    plan,
    neu,
    geaendert,
    fehler,
    vorhanden,
    listen,
    fehlendeSpalten,
    ignorierteSpalten = [],
    doppelte = { uebernommen: [], abweichend: [] },
    auswahl,
    ki,
}: {
    token: string;
    datei: string;
    plan: Zeile[];
    neu: number;
    geaendert: number;
    fehler: number;
    vorhanden: number;
    listen: { Kategorien: string[]; Herkunft: string[] };
    fehlendeSpalten: string[];
    ignorierteSpalten?: string[];
    doppelte?: { uebernommen: string[]; abweichend: string[] };
    auswahl: Auswahl | null;
    ki: boolean;
}) {
    const [sending, setSending] = useState(false);
    const [alleFelder, setAlleFelder] = useState(false);
    const [detail, setDetail] = useState(
        Object.values(auswahl ?? {}).some((a) => a.felder_aus.length > 0),
    );
    const [bearbeiten, setBearbeiten] = useState(
        Object.values(auswahl ?? {}).some((a) => Object.keys(a.werte).length),
    );
    // unveränderte Zeilen (#514) sind anfangs nicht gewählt
    const [aus, setAus] = useState<Set<number>>(
        () =>
            new Set(
                auswahl
                    ? Object.entries(auswahl)
                          .filter(([, a]) => a.aus)
                          .map(([z]) => Number(z))
                    : plan
                          .filter((p) => p.art === 'vorhanden')
                          .map((p) => p.zeile),
            ),
    );
    const [felderAus, setFelderAus] = useState<Record<number, string[]>>(() =>
        Object.fromEntries(
            Object.entries(auswahl ?? {}).map(([z, a]) => [
                Number(z),
                a.felder_aus,
            ]),
        ),
    );
    const [werte, setWerte] = useState<Record<number, Record<string, string>>>(
        () =>
            Object.fromEntries(
                Object.entries(auswahl ?? {}).map(([z, a]) => [
                    Number(z),
                    a.werte,
                ]),
            ),
    );
    const [ungeprueft, setUngeprueft] = useState(false);
    const [nurUeberschrieben, setNurUeberschrieben] = useState(false);
    // #536: Zeilen, bei denen der bisherige Link Hauptlink bleibt (der neue wird weiterer Link)
    const [hauptBisher, setHauptBisher] = useState<Set<number>>(new Set());
    // nur ein Feld zugleich bearbeiten (viele Eingabefelder auf einmal blockieren den Browser)
    const [offenesFeld, setOffenesFeld] = useState<string | null>(null);
    const neueListen = [...listen.Kategorien, ...listen.Herkunft];

    const importierbar = plan.filter((p) => p.art !== 'fehler');
    const gewaehlt = importierbar.filter((p) => !aus.has(p.zeile));
    const gewaehltNeu = gewaehlt.filter((p) => p.art === 'neu').length;
    const gewaehltGeaendert = gewaehlt.filter(
        (p) =>
            p.art === 'geaendert' ||
            (p.art === 'vorhanden' && werte[p.zeile] !== undefined),
    ).length;

    const payload = (): Auswahl => {
        const out: Auswahl = {};
        for (const p of plan) {
            const eintrag = {
                aus: aus.has(p.zeile),
                felder_aus: detail ? (felderAus[p.zeile] ?? []) : [],
                werte: {
                    ...(bearbeiten ? (werte[p.zeile] ?? {}) : {}),
                    ...(hauptBisher.has(p.zeile) ? bisherAlsHaupt(p) : {}),
                },
            };
            if (
                eintrag.aus ||
                eintrag.felder_aus.length > 0 ||
                Object.keys(eintrag.werte).length > 0
            ) {
                out[String(p.zeile)] = eintrag;
            }
        }
        return out;
    };

    /** Bisherigen Link als Hauptlink behalten: neuer Link wird erster weiterer Link (#536). */
    const bisherAlsHaupt = (p: Zeile): Record<string, string> => {
        const alt = (p.vorher['URL'] ?? '').trim();
        const neu = (p.werte['URL'] ?? '').trim();
        const weitere = linkTeile(
            p.werte['Weitere Links'] ?? p.vorher['Weitere Links'] ?? '',
        ).filter((l) => l.url !== alt && l.url !== neu);
        const liste =
            neu === '' ? weitere : [{ titel: '', url: neu }, ...weitere];
        return {
            URL: alt,
            'Weitere Links': liste
                .map((l) => (l.titel ? `${l.titel} | ${l.url}` : l.url))
                .join('; '),
        };
    };

    const wert = (p: Zeile, f: string): string =>
        werte[p.zeile]?.[f] ?? p.werte[f] ?? p.aenderungen[f] ?? '';

    // #527: geändertes Feld war vorher befüllt → «geändert» (überschrieben), sonst «neu»
    const ueberschrieben = (p: Zeile, f: string): boolean =>
        p.art === 'geaendert' &&
        f in p.aenderungen &&
        (p.vorher[f] ?? '').trim() !== '';

    const felder = (p: Zeile): string[] => {
        if (alleFelder || (bearbeiten && p.art === 'fehler')) {
            return Object.keys(p.werte);
        }
        return Object.keys(p.aenderungen);
    };

    const toggleFeld = (zeile: number, f: string, an: boolean) =>
        setFelderAus((alt) => {
            const liste = new Set(alt[zeile] ?? []);
            if (an) {
                liste.delete(f);
            } else {
                liste.add(f);
            }
            return { ...alt, [zeile]: [...liste] };
        });

    const setzeWert = (zeile: number, f: string, v: string) => {
        setUngeprueft(true);
        setWerte((alt) => ({ ...alt, [zeile]: { ...alt[zeile], [f]: v } }));
    };

    const columns = useMemo(
        () => [
            {
                id: 'auswahl',
                header: (
                    <span className="sr-only">Zum Importieren gewählt</span>
                ),
                label: 'Auswahl',
                width: 56,
                fixed: true,
                sticky: 'left' as const,
                cell: (p: Zeile) =>
                    p.art === 'fehler' ? null : (
                        <input
                            type="checkbox"
                            aria-label={`${p.titel} importieren`}
                            checked={!aus.has(p.zeile)}
                            onChange={(e) =>
                                setAus((alt) => {
                                    const n = new Set(alt);
                                    if (e.target.checked) {
                                        n.delete(p.zeile);
                                    } else {
                                        n.add(p.zeile);
                                    }
                                    return n;
                                })
                            }
                        />
                    ),
            },
            {
                id: 'zeile',
                header: 'Zeile',
                width: 80,
                className: 'tabular-nums',
                sortValue: (p: Zeile) => p.zeile,
                cell: (p: Zeile) => p.zeile,
            },
            {
                id: 'art',
                header: 'Art',
                width: 150,
                minWidth: 150,
                sortValue: (p: Zeile) => p.art,
                cell: (p: Zeile) => (
                    <Badge
                        className="max-w-full whitespace-normal"
                        variant={
                            p.art === 'fehler'
                                ? 'destructive'
                                : p.art === 'neu'
                                  ? 'default'
                                  : p.art === 'vorhanden'
                                    ? 'outline'
                                    : 'secondary'
                        }
                    >
                        {ART[p.art]}
                    </Badge>
                ),
            },
            {
                id: 'eintrag',
                header: 'Eintrag',
                width: 220,
                noTranslate: true,
                sortValue: (p: Zeile) => p.titel,
                cell: (p: Zeile) => p.titel,
            },
            {
                id: 'aenderungen',
                header: alleFelder
                    ? 'Felder bzw. Fehler'
                    : 'Änderungen bzw. Fehler',
                width: 620,
                grow: true,
                cell: (p: Zeile) => {
                    const liste = felder(p);
                    const zeileAus = aus.has(p.zeile);
                    return (
                        <div className={zeileAus ? 'opacity-50' : undefined}>
                            {p.meldungen.length > 0 ? (
                                <ul
                                    className={`mb-2 list-disc pl-4 text-xs ${p.art === 'fehler' ? 'text-destructive' : 'text-muted-foreground'}`}
                                >
                                    {p.meldungen.map((m) => (
                                        <li key={m}>{m}</li>
                                    ))}
                                </ul>
                            ) : null}
                            {liste.length === 0 && p.art === 'vorhanden' ? (
                                <p className="text-xs text-muted-foreground">
                                    Keine Änderungen gegenüber dem Bestand.
                                </p>
                            ) : null}
                            {liste.length > 0 ? (
                                <dl
                                    className={`grid items-start gap-x-3 gap-y-1 text-xs ${detail && p.art !== 'fehler' ? 'grid-cols-[auto_minmax(8rem,max-content)_1fr]' : 'grid-cols-[minmax(8rem,max-content)_1fr]'}`}
                                >
                                    {liste.map((f) => {
                                        const geaendert = f in p.aenderungen;
                                        const feldAus = (
                                            felderAus[p.zeile] ?? []
                                        ).includes(f);
                                        return (
                                            <div key={f} className="contents">
                                                {detail &&
                                                p.art !== 'fehler' ? (
                                                    <input
                                                        type="checkbox"
                                                        className="mt-0.5"
                                                        aria-label={`${f} importieren`}
                                                        disabled={!geaendert}
                                                        checked={
                                                            geaendert &&
                                                            !feldAus
                                                        }
                                                        onChange={(e) =>
                                                            toggleFeld(
                                                                p.zeile,
                                                                f,
                                                                e.target
                                                                    .checked,
                                                            )
                                                        }
                                                    />
                                                ) : null}
                                                <dt
                                                    className={`text-muted-foreground ${geaendert ? '' : 'opacity-70'}`}
                                                >
                                                    {f}
                                                    {p.art === 'geaendert' &&
                                                    geaendert ? (
                                                        <span
                                                            className={`ml-1 rounded px-1 text-[10px] font-medium ${ueberschrieben(p, f) ? 'bg-warning-soft text-foreground' : 'bg-muted text-foreground'}`}
                                                        >
                                                            {ueberschrieben(
                                                                p,
                                                                f,
                                                            )
                                                                ? 'geändert'
                                                                : 'neu'}
                                                        </span>
                                                    ) : null}
                                                    {geaendert &&
                                                    (
                                                        p.geschuetzt ?? []
                                                    ).includes(f) ? (
                                                        <span className="ml-1 rounded bg-destructive/10 px-1 text-[10px] font-medium text-destructive">
                                                            im Glossary geändert
                                                        </span>
                                                    ) : null}
                                                </dt>
                                                <dd
                                                    translate="no"
                                                    className={`min-w-0 break-words whitespace-pre-wrap ${feldAus ? 'text-muted-foreground line-through' : geaendert ? '' : 'text-muted-foreground'}`}
                                                >
                                                    {p.art === 'geaendert' &&
                                                    geaendert &&
                                                    ueberschrieben(p, f) ? (
                                                        <span className="block text-muted-foreground line-through">
                                                            {LINK_FELDER.includes(
                                                                f,
                                                            ) ? (
                                                                <LinkWert
                                                                    text={
                                                                        p
                                                                            .vorher[
                                                                            f
                                                                        ] ?? ''
                                                                    }
                                                                />
                                                            ) : (
                                                                p.vorher[f]
                                                            )}
                                                        </span>
                                                    ) : null}
                                                    {bearbeiten &&
                                                    (geaendert ||
                                                        p.art === 'fehler' ||
                                                        alleFelder) ? (
                                                        offenesFeld ===
                                                        `${p.zeile}:${f}` ? (
                                                            <Textarea
                                                                autoFocus
                                                                aria-label={`${f} für ${p.titel}`}
                                                                className="[field-sizing:fixed] min-h-16 w-full py-1 text-xs md:text-xs"
                                                                rows={3}
                                                                value={wert(
                                                                    p,
                                                                    f,
                                                                )}
                                                                onChange={(e) =>
                                                                    setzeWert(
                                                                        p.zeile,
                                                                        f,
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                                onBlur={() =>
                                                                    setOffenesFeld(
                                                                        null,
                                                                    )
                                                                }
                                                                onKeyDown={(
                                                                    e,
                                                                ) => {
                                                                    if (
                                                                        e.key ===
                                                                        'Escape'
                                                                    ) {
                                                                        setOffenesFeld(
                                                                            null,
                                                                        );
                                                                    }
                                                                }}
                                                            />
                                                        ) : (
                                                            <button
                                                                type="button"
                                                                title="Wert ändern"
                                                                aria-label={`${f} für ${p.titel} ändern`}
                                                                onClick={() =>
                                                                    setOffenesFeld(
                                                                        `${p.zeile}:${f}`,
                                                                    )
                                                                }
                                                                className={`w-full rounded-sm border border-dashed border-border px-1 text-left hover:bg-muted ${werte[p.zeile]?.[f] !== undefined ? 'bg-warning-soft' : ''}`}
                                                            >
                                                                {wert(p, f) ||
                                                                    '–'}
                                                            </button>
                                                        )
                                                    ) : LINK_FELDER.includes(
                                                          f,
                                                      ) ? (
                                                        <LinkWert
                                                            text={wert(p, f)}
                                                        />
                                                    ) : (
                                                        wert(p, f) || '–'
                                                    )}
                                                    {f === 'URL' &&
                                                    p.art === 'geaendert' &&
                                                    ueberschrieben(p, f) ? (
                                                        <span
                                                            role="radiogroup"
                                                            aria-label={`Hauptlink für ${p.titel}`}
                                                            className="mt-1 flex flex-wrap items-center gap-3 text-muted-foreground"
                                                        >
                                                            Hauptlink:
                                                            <label className="flex items-center gap-1">
                                                                <input
                                                                    type="radio"
                                                                    name={`haupt-${p.zeile}`}
                                                                    checked={
                                                                        !hauptBisher.has(
                                                                            p.zeile,
                                                                        )
                                                                    }
                                                                    onChange={() =>
                                                                        setHauptBisher(
                                                                            (
                                                                                alt,
                                                                            ) => {
                                                                                const n =
                                                                                    new Set(
                                                                                        alt,
                                                                                    );
                                                                                n.delete(
                                                                                    p.zeile,
                                                                                );
                                                                                return n;
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                                neuer Link
                                                            </label>
                                                            <label className="flex items-center gap-1">
                                                                <input
                                                                    type="radio"
                                                                    name={`haupt-${p.zeile}`}
                                                                    checked={hauptBisher.has(
                                                                        p.zeile,
                                                                    )}
                                                                    onChange={() =>
                                                                        setHauptBisher(
                                                                            (
                                                                                alt,
                                                                            ) =>
                                                                                new Set(
                                                                                    alt,
                                                                                ).add(
                                                                                    p.zeile,
                                                                                ),
                                                                        )
                                                                    }
                                                                />
                                                                bisheriger Link
                                                            </label>
                                                            <span className="text-xs">
                                                                (der andere
                                                                bleibt als
                                                                weiterer Link)
                                                            </span>
                                                        </span>
                                                    ) : null}
                                                </dd>
                                            </div>
                                        );
                                    })}
                                </dl>
                            ) : null}
                        </div>
                    );
                },
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [
            aus,
            felderAus,
            werte,
            alleFelder,
            detail,
            bearbeiten,
            offenesFeld,
            hauptBisher,
        ],
    );

    return (
        <>
            <Head title="Excel-Import prüfen" />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Excel-Import prüfen
                    </h1>
                </div>
                <div className="flex gap-2">
                    <Button
                        disabled={gewaehlt.length === 0 || sending}
                        onClick={() => {
                            setSending(true);
                            router.post(
                                `/admin/import/${token}`,
                                { zeilen: payload(), ki },
                                { onFinish: () => setSending(false) },
                            );
                        }}
                    >
                        Übernehmen ({gewaehlt.length})
                    </Button>
                    <Button asChild variant="outline">
                        <Link href="/admin/import">Abbrechen</Link>
                    </Button>
                </div>
            </div>
            <p className="mt-2 text-sm text-muted-foreground">
                {datei}: {neu} neu, {geaendert} geändert, {vorhanden} existiert
                bereits, {fehler} Fehler – gewählt {gewaehltNeu} neu und{' '}
                {gewaehltGeaendert} geändert. Unveränderte Zeilen sind nicht
                gewählt. Es wird nie etwas gelöscht.
            </p>

            {ignorierteSpalten.length > 0 ? (
                <Alert className="mt-6">
                    <AlertDescription>
                        Vollexport des Intranets – diese Spalten werden nicht
                        übernommen: {ignorierteSpalten.join(', ')}
                    </AlertDescription>
                </Alert>
            ) : null}
            {doppelte.uebernommen.length > 0 ||
            doppelte.abweichend.length > 0 ? (
                <Alert className="mt-6">
                    <AlertDescription>
                        {doppelte.uebernommen.length > 0
                            ? `«Doppelte geprüft» wird als «mehrdeutig belassen» übernommen: ${doppelte.uebernommen.join(', ')}. `
                            : null}
                        {doppelte.abweichend.length > 0
                            ? `Nicht übernommen, weil die Gruppe im Glossary andere Begriffe enthält: ${doppelte.abweichend.join(', ')} (unter «Doppelte» prüfen).`
                            : null}
                    </AlertDescription>
                </Alert>
            ) : null}
            {fehlendeSpalten.length > 0 ? (
                <Alert className="mt-6">
                    <AlertDescription>
                        Diese Spalten fehlen in der Datei und bleiben
                        unverändert: {fehlendeSpalten.join(', ')}
                    </AlertDescription>
                </Alert>
            ) : null}
            {neueListen.length > 0 ? (
                <Alert className="mt-6">
                    <AlertDescription>
                        Wird neu angelegt –{' '}
                        {listen.Kategorien.length > 0
                            ? `Kategorien: ${listen.Kategorien.join(', ')}. `
                            : ''}
                        {listen.Herkunft.length > 0
                            ? `Herkunft: ${listen.Herkunft.join(', ')}.`
                            : ''}
                    </AlertDescription>
                </Alert>
            ) : null}

            <div className="mt-6 flex flex-wrap items-start gap-x-8 gap-y-3 rounded-lg border border-border p-4">
                <Schalter
                    id="alle-felder"
                    label="Alle importierbaren Felder anzeigen"
                    hinweis="auch leere und unveränderte Felder"
                    checked={alleFelder}
                    onChange={setAlleFelder}
                />
                <Schalter
                    id="ki-markieren"
                    label="Alle als KI-unterstützt recherchiert markieren"
                    hinweis="neue Begriffe ohne Angabe in «Recherche»"
                    checked={ki}
                    onChange={(v) => {
                        setSending(true);
                        router.post(
                            `/admin/import/${token}/pruefen`,
                            { zeilen: payload(), ki: v },
                            {
                                preserveScroll: true,
                                preserveState: true,
                                onSuccess: () => setUngeprueft(false),
                                onFinish: () => setSending(false),
                            },
                        );
                    }}
                />
                <Schalter
                    id="nur-ueberschrieben"
                    label="Nur Zeilen mit überschriebenen Werten"
                    hinweis="wo der Import bestehende Inhalte ersetzt"
                    checked={nurUeberschrieben}
                    onChange={setNurUeberschrieben}
                />
                <Schalter
                    id="detailauswahl"
                    label="Detailauswahl"
                    hinweis="einzelne Felder nicht importieren"
                    checked={detail}
                    onChange={setDetail}
                />
                <Schalter
                    id="werte-ueberschreiben"
                    label="Werte überschreiben"
                    hinweis="Wert anklicken, um ihn vor dem Import zu ändern"
                    checked={bearbeiten}
                    onChange={setBearbeiten}
                />
                <span className="ml-auto flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            setAus(
                                new Set(
                                    plan
                                        .filter((p) => p.art === 'vorhanden')
                                        .map((p) => p.zeile),
                                ),
                            )
                        }
                    >
                        Alle wählen
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() =>
                            setAus(new Set(importierbar.map((p) => p.zeile)))
                        }
                    >
                        Keine
                    </Button>
                    {bearbeiten ? (
                        <Button
                            size="sm"
                            variant={ungeprueft ? 'default' : 'outline'}
                            disabled={sending}
                            onClick={() => {
                                setSending(true);
                                router.post(
                                    `/admin/import/${token}/pruefen`,
                                    { zeilen: payload(), ki },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        onSuccess: () => setUngeprueft(false),
                                        onFinish: () => setSending(false),
                                    },
                                );
                            }}
                        >
                            Erneut prüfen
                        </Button>
                    ) : null}
                </span>
                {bearbeiten && ungeprueft ? (
                    <p className="w-full text-xs text-muted-foreground">
                        Geänderte Werte sind noch nicht geprüft – «Erneut
                        prüfen» zeigt Fehler vor dem Übernehmen.
                    </p>
                ) : null}
            </div>

            <div className="mt-6">
                <DataGrid
                    id="admin.import-preview"
                    caption="Vorschau des Imports"
                    rows={
                        nurUeberschrieben
                            ? plan.filter((p) =>
                                  Object.keys(p.aenderungen).some((f) =>
                                      ueberschrieben(p, f),
                                  ),
                              )
                            : plan
                    }
                    getRowId={(p: Zeile) => String(p.zeile)}
                    empty="Keine Änderungen – alles ist schon auf diesem Stand."
                    columns={columns}
                />
            </div>
        </>
    );
}
