import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    ChevronRight,
} from '@eduksx/ui/lucide';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    type CSSProperties,
    type KeyboardEvent,
    type PointerEvent as ReactPointerEvent,
    type ReactNode,
} from 'react';
import { cn } from '@/lib/utils';

/**
 * Tabellen-Baustein der Administration (#103, #108): Sortieren per Klick auf den Spaltenkopf (auch mit Tastatur,
 * `aria-sort`), Spaltenbreite mit dem Splitter am rechten Rand des Kopfs (Maus oder Pfeiltasten), Breiten und
 * Sortierung im Browser gemerkt (je Tabelle `id`). Beim horizontalen Scrollen bleiben die Schlüsselspalte links
 * (`sticky: 'left'`) und die Aktionsspalte rechts (`sticky: 'right'`) sichtbar. Optional mit Gruppen (Zwischenzeilen).
 * Breiten nach Inhalt (#128): Spalten ohne von Hand gezogene Breite misst der Baustein im Browser-Layout – beim
 * ersten Anzeigen, nach Grössenänderungen der Tabelle und wenn sich der Inhalt ändert (Suche, Filter, Gruppen).
 * Doppelklick auf den Splitter passt eine von Hand gezogene Spalte wieder an den Inhalt an.
 */
/** Zeilen, die zuerst erscheinen und an denen die Spaltenbreiten gemessen werden (#454) */
const MEASURE_ROWS = 80;
/** so viele Zeilen kommen danach je Schritt dazu */
const RENDER_STEP = 150;

export type GridColumn<T> = {
    id: string;
    header: ReactNode;
    /** Text für Bildschirmleser und Splitter, wenn `header` kein Text ist */
    label?: string;
    cell: (row: T) => ReactNode;
    /** Wert zum Sortieren; ohne Angabe ist die Spalte nicht sortierbar */
    sortValue?: (row: T) => string | number | null | undefined;
    /** Breite in px, falls nicht nach Inhalt gemessen werden kann */
    width?: number;
    minWidth?: number;
    /** Breite fest (z. B. Auswahl), kein Splitter */
    fixed?: boolean;
    sticky?: 'left' | 'right';
    /** nimmt den freien Platz auf, wenn die Tabelle breiter ist als die Spalten (Vorgabe: breiteste Textspalte) */
    grow?: boolean;
    className?: string;
    headerClassName?: string;
    /** `translate="no"` für Daten (Abkürzungen) */
    noTranslate?: boolean;
};

export type GridGroup<T> = { key: string; title: ReactNode; rows: T[] };

export type GridSort = { id: string; desc: boolean } | null;
type Sort = GridSort;
type Stored = { widths?: Record<string, number>; sort?: Sort };

const STORAGE = 'glossary.grid.';
const collator = new Intl.Collator('de-CH', {
    numeric: true,
    sensitivity: 'base',
});

function load(id: string): Stored {
    try {
        return JSON.parse(localStorage.getItem(STORAGE + id) ?? '{}') as Stored;
    } catch {
        return {};
    }
}

function save(id: string, value: Stored) {
    try {
        localStorage.setItem(STORAGE + id, JSON.stringify(value));
    } catch {
        // ohne Speicher: gilt nur bis zum Neuladen
    }
}

function compare(
    a: string | number | null | undefined,
    b: string | number | null | undefined,
) {
    const empty = (v: unknown) => v === null || v === undefined || v === '';
    if (empty(a) && empty(b)) {
        return 0;
    }
    // leere Werte immer ans Ende
    if (empty(a)) {
        return 1;
    }
    if (empty(b)) {
        return -1;
    }
    if (typeof a === 'number' && typeof b === 'number') {
        return a - b;
    }

    return collator.compare(String(a), String(b));
}

export default function DataGrid<T>({
    id,
    columns,
    rows,
    groups,
    getRowId,
    empty,
    caption,
    initialSort = null,
    rowClassName,
    onVisibleRows,
    sort: sortProp,
    onSortChange,
    layout = 'table',
    renderCard,
    renderBar,
    resetToken = 0,
    collapsible = false,
}: {
    /** Schlüssel zum Merken von Breiten und Sortierung */
    id: string;
    columns: GridColumn<T>[];
    rows?: T[];
    /** statt `rows`: Gruppen mit Zwischenzeile; sortiert wird innerhalb der Gruppen */
    groups?: GridGroup<T>[];
    getRowId: (row: T) => string;
    empty?: ReactNode;
    caption?: string;
    initialSort?: Sort;
    rowClassName?: (row: T) => string | undefined;
    /** sichtbare Zeilen in angezeigter Reihenfolge (z. B. für den Export, #131) */
    onVisibleRows?: (rows: T[]) => void;
    /** Sortierung von aussen (#143), z. B. aus einem Ansichtsmenü; ohne Angabe verwaltet die Tabelle sie selbst */
    sort?: Sort;
    onSortChange?: (sort: Sort) => void;
    /** «table» (Vorgabe), «bars» (eine Zeile je Eintrag mit `renderBar`) oder «cards» (Kacheln mit `renderCard`) */
    layout?: 'table' | 'bars' | 'cards';
    renderCard?: (row: T) => ReactNode;
    renderBar?: (row: T) => ReactNode;
    /** Gruppen einklappbar, anfangs eingeklappt (nur Tabelle) */
    collapsible?: boolean;
    /** bei Änderung: gespeicherte Breiten verwerfen und nach Inhalt neu messen («Ansicht zurücksetzen») */
    resetToken?: number;
}) {
    const [stored] = useState<Stored>(() => load(id));
    const [widths, setWidths] = useState<Record<string, number>>(
        stored.widths ?? {},
    );
    const [ownSort, setOwnSort] = useState<Sort>(
        stored.sort !== undefined ? stored.sort : initialSort,
    );
    const controlled = sortProp !== undefined;
    const sort = controlled ? sortProp : ownSort;
    const setSort = (next: Sort | ((s: Sort) => Sort)) => {
        const value = typeof next === 'function' ? next(sort) : next;
        if (controlled) {
            onSortChange?.(value);
        } else {
            setOwnSort(value);
        }
    };

    useEffect(() => {
        save(id, controlled ? { widths } : { widths, sort });
    }, [id, widths, sort, controlled]);

    // «Ansicht zurücksetzen» (#143): Breiten verwerfen, nach Inhalt neu messen
    const lastReset = useRef(resetToken);
    useEffect(() => {
        if (lastReset.current !== resetToken) {
            lastReset.current = resetToken;
            setWidths({});
            setMeasured({});
        }
    }, [resetToken]);

    // nach Inhalt gemessene Breiten (#128), nicht gespeichert
    const [measured, setMeasured] = useState<Record<string, number>>({});
    const headRefs = useRef<Record<string, HTMLTableCellElement | null>>({});
    const measuring = columns.some(
        (c) =>
            !c.fixed &&
            widths[c.id] === undefined &&
            measured[c.id] === undefined,
    );
    const columnKey = columns.map((c) => c.id).join('|');

    useLayoutEffect(() => {
        if (!measuring) {
            return;
        }
        const next: Record<string, number> = {};
        for (const c of columns) {
            const el = headRefs.current[c.id];
            if (!c.fixed && widths[c.id] === undefined && el) {
                next[c.id] = Math.max(
                    c.minWidth ?? 60,
                    Math.min(640, Math.ceil(el.getBoundingClientRect().width)),
                );
            }
        }
        setMeasured((old) => ({ ...old, ...next }));
        // nur beim ersten Anzeigen bzw. wenn Spalten wechseln oder eine Breite zurückgesetzt wird
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [measuring, columnKey]);

    const width = useCallback(
        (c: GridColumn<T>) => widths[c.id] ?? measured[c.id] ?? c.width ?? 160,
        [widths, measured],
    );
    const fit = (id: string) => {
        setWidths(({ [id]: _drop, ...rest }) => rest);
        setMeasured(({ [id]: _drop, ...rest }) => rest);
    };
    const sorter = useMemo(() => {
        const col = columns.find((c) => c.id === sort?.id);
        if (!sort || !col?.sortValue) {
            return null;
        }
        const value = col.sortValue;

        return (list: T[]) =>
            [...list].sort(
                (a, b) => compare(value(a), value(b)) * (sort.desc ? -1 : 1),
            );
    }, [columns, sort]);

    const sections: GridGroup<T>[] = useMemo(() => {
        const base = groups ?? [{ key: '', title: '', rows: rows ?? [] }];

        return sorter
            ? base.map((g) => ({ ...g, rows: sorter(g.rows) }))
            : base;
    }, [groups, rows, sorter]);
    const count = sections.reduce((n, g) => n + g.rows.length, 0);
    // Grosse Listen (#454): zuerst nur die ersten Zeilen – an ihnen werden auch die Spaltenbreiten gemessen (#128),
    // das automatische Tabellenlayout über Hunderte Zeilen ist teuer –, den Rest in Schritten danach. So steht die
    // Tabelle sofort, und der Browser bleibt bedienbar.
    const [limit, setLimit] = useState(MEASURE_ROWS);
    // aufgeklappte Gruppen, wenn `collapsible`
    const [offen, setOffen] = useState<Set<string>>(() => new Set());
    const aufklappen = (key: string) =>
        setOffen((alt) => {
            const neu = new Set(alt);
            if (neu.has(key)) {
                neu.delete(key);
            } else {
                neu.add(key);
            }

            return neu;
        });
    // Balken und Kacheln messen keine Spalten
    const itemLayout =
        (layout === 'cards' && renderCard !== undefined) ||
        (layout === 'bars' && renderBar !== undefined);
    const waiting = measuring && !itemLayout;
    const max = waiting ? MEASURE_ROWS : limit;
    const lengths = useMemo(
        () => new Map(sections.map((g) => [g.key, g.rows.length])),
        [sections],
    );
    useEffect(() => {
        if (waiting || limit >= count) {
            return;
        }
        // nach dem nächsten Bild, damit die ersten Zeilen sofort sichtbar sind
        const frame = requestAnimationFrame(() =>
            setLimit((l) => l + RENDER_STEP),
        );

        return () => cancelAnimationFrame(frame);
    }, [waiting, limit, count]);
    const shown: GridGroup<T>[] = useMemo(() => {
        if (count <= max) {
            return sections;
        }
        let left = max;

        return sections
            .map((g) => {
                const rows = g.rows.slice(0, Math.max(0, left));
                left -= rows.length;

                return { ...g, rows };
            })
            .filter((g) => g.rows.length > 0);
    }, [sections, count, max]);

    // Inhalt geändert (#128): neu messen. Signatur aus Gruppen und Zeilen-IDs statt Referenz, damit neu berechnete,
    // aber gleiche Listen keine Schleife auslösen.
    const dataKey = useMemo(
        () =>
            sections
                .map(
                    (g) =>
                        `${g.key}:${g.rows.length}:${g.rows.slice(0, 200).map(getRowId).join(',')}`,
                )
                .join('|'),
        [sections, getRowId],
    );
    const visibleRef = useRef(onVisibleRows);
    visibleRef.current = onVisibleRows;
    useEffect(() => {
        visibleRef.current?.(sections.flatMap((g) => g.rows));
        // nur wenn sich die sichtbaren Zeilen ändern
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [dataKey]);
    const lastData = useRef(dataKey);
    useEffect(() => {
        if (lastData.current !== dataKey) {
            lastData.current = dataKey;
            setMeasured({});
            setLimit(MEASURE_ROWS);
        }
    }, [dataKey]);

    // Grösse der Tabelle geändert (Fenster, Ansicht): neu messen, kurz verzögert
    const wrapper = useRef<HTMLDivElement | null>(null);
    useEffect(() => {
        const el = wrapper.current;
        if (!el || typeof ResizeObserver === 'undefined') {
            return;
        }
        let last = el.clientWidth;
        let timer: ReturnType<typeof setTimeout> | undefined;
        const observer = new ResizeObserver(() => {
            const now = el.clientWidth;
            if (Math.abs(now - last) < 2) {
                return;
            }
            last = now;
            clearTimeout(timer);
            timer = setTimeout(() => setMeasured({}), 150);
        });
        observer.observe(el);

        return () => {
            clearTimeout(timer);
            observer.disconnect();
        };
    }, []);

    const toggle = (c: GridColumn<T>) => {
        if (!c.sortValue) {
            return;
        }
        setSort((s) =>
            s?.id !== c.id
                ? { id: c.id, desc: false }
                : s.desc
                  ? null
                  : { id: c.id, desc: true },
        );
    };

    // Spalte für den freien Platz (#123): ausdrücklich gewählt, sonst die breiteste ohne feste Breite und Fixierung
    const growId =
        columns.find((c) => c.grow)?.id ??
        columns
            .filter((c) => !c.fixed && !c.sticky)
            .reduce<GridColumn<T> | null>(
                (best, c) => (!best || width(c) > width(best) ? c : best),
                null,
            )?.id;
    // Mindestbreite der Tabelle (#370): Die Spalte growId zählt nur mit ihrer Mindestbreite (bzw. einer von Hand
    // gesetzten Breite), sonst ergäbe die Summe der gemessenen Breiten – gerundet – oft ein paar Pixel mehr als der
    // Platz und damit einen Scrollbalken ohne sichtbaren Grund.
    const total = columns.reduce(
        (n, c) =>
            n +
            (c.id === growId && widths[c.id] === undefined
                ? (c.minWidth ?? 120)
                : width(c)),
        0,
    );
    // Abstand der rechten fixierten Spalten
    const rightOffset = (index: number) =>
        columns
            .slice(index + 1)
            .filter((c) => c.sticky === 'right')
            .reduce((n, c) => n + width(c), 0);
    const leftOffset = (index: number) =>
        columns
            .slice(0, index)
            .filter((c) => c.sticky === 'left')
            .reduce((n, c) => n + width(c), 0);
    const stickyStyle = (c: GridColumn<T>, index: number): CSSProperties =>
        c.sticky === 'left'
            ? { position: 'sticky', left: leftOffset(index) }
            : c.sticky === 'right'
              ? { position: 'sticky', right: rightOffset(index) }
              : {};
    const stickyClass = (c: GridColumn<T>) =>
        c.sticky
            ? cn(
                  // beim Zeigen und im Fokus über dem Kopf (z-20), sonst schneidet er den Tooltip der Aktionen ab
                  'z-10 bg-background focus-within:z-30 hover:z-30',
                  c.sticky === 'left'
                      ? 'shadow-[inset_-1px_0_0_var(--border)]'
                      : 'shadow-[inset_1px_0_0_var(--border)]',
              )
            : '';

    // Balken und Kacheln (#143, #205): gleiche Gruppen, Sortierung und Zeilen wie die Tabelle
    const renderItem =
        layout === 'cards'
            ? renderCard
            : layout === 'bars'
              ? renderBar
              : undefined;
    if (renderItem) {
        return (
            <div ref={wrapper} className="grid gap-4">
                {caption ? <h2 className="sr-only">{caption}</h2> : null}
                {shown.map((g) => (
                    <section key={g.key || 'alle'} className="grid gap-2">
                        {g.title ? (
                            <h3 className="font-semibold">
                                {g.title}{' '}
                                <span className="font-normal text-muted-foreground">
                                    ({lengths.get(g.key) ?? g.rows.length})
                                </span>
                            </h3>
                        ) : null}
                        <ul
                            className={cn(
                                'grid grid-cols-1',
                                layout === 'cards'
                                    ? 'gap-3 sm:grid-cols-2 xl:grid-cols-3'
                                    : 'gap-2',
                            )}
                        >
                            {g.rows.map((r) => (
                                <li
                                    key={`${g.key}-${getRowId(r)}`}
                                    className="min-w-0 rounded-lg border border-border bg-card p-3"
                                >
                                    {renderItem(r)}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
                {count === 0 ? (
                    <p className="rounded-lg border border-border px-3 py-6 text-center text-muted-foreground">
                        {empty ?? 'Keine Einträge.'}
                    </p>
                ) : null}
            </div>
        );
    }

    return (
        <div
            ref={wrapper}
            // nur waagrecht scrollen (#370): senkrecht wächst die Seite, kein zweiter Balken
            // isolate: angehobene Zellen (Tooltip) bleiben unter der Kopfzeile der Seite
            className="isolate overflow-x-auto overflow-y-hidden rounded-lg border border-border bg-background"
        >
            <table
                className="text-sm"
                // mindestens so breit wie der Platz (#123); die Spalte growId nimmt den Rest auf
                style={
                    measuring
                        ? { tableLayout: 'auto', width: '100%' }
                        : {
                              tableLayout: 'fixed',
                              width: `max(${total}px, 100%)`,
                          }
                }
            >
                {caption ? (
                    <caption className="sr-only">{caption}</caption>
                ) : null}
                <colgroup>
                    {columns.map((c) => (
                        <col
                            key={c.id}
                            style={
                                measuring
                                    ? c.fixed || widths[c.id] !== undefined
                                        ? { width: width(c) }
                                        : {}
                                    : {
                                          width:
                                              c.id === growId
                                                  ? undefined
                                                  : width(c),
                                          minWidth:
                                              c.id === growId &&
                                              widths[c.id] === undefined
                                                  ? (c.minWidth ?? 120)
                                                  : width(c),
                                      }
                            }
                        />
                    ))}
                </colgroup>
                <thead className="text-left">
                    <tr>
                        {columns.map((c, i) => {
                            const active = sort?.id === c.id;
                            const ariaSort = !c.sortValue
                                ? undefined
                                : active
                                  ? sort?.desc
                                      ? 'descending'
                                      : 'ascending'
                                  : 'none';

                            return (
                                <th
                                    key={c.id}
                                    ref={(el) => {
                                        headRefs.current[c.id] = el;
                                    }}
                                    scope="col"
                                    aria-sort={ariaSort}
                                    style={stickyStyle(c, i)}
                                    className={cn(
                                        'relative bg-muted px-3 py-2 font-medium',
                                        c.sticky && 'z-20',
                                        c.headerClassName,
                                    )}
                                >
                                    {c.sortValue ? (
                                        <button
                                            type="button"
                                            onClick={() => toggle(c)}
                                            className="inline-flex max-w-full items-center gap-1 rounded-sm text-left hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        >
                                            <span className="truncate">
                                                {c.header}
                                            </span>
                                            {active ? (
                                                sort?.desc ? (
                                                    <ArrowDown
                                                        className="size-3.5 shrink-0"
                                                        aria-hidden
                                                    />
                                                ) : (
                                                    <ArrowUp
                                                        className="size-3.5 shrink-0"
                                                        aria-hidden
                                                    />
                                                )
                                            ) : (
                                                <ArrowUpDown
                                                    className="size-3.5 shrink-0 opacity-40"
                                                    aria-hidden
                                                />
                                            )}
                                        </button>
                                    ) : (
                                        c.header
                                    )}
                                    {c.fixed ? null : (
                                        <Splitter
                                            label={
                                                c.label ??
                                                (typeof c.header === 'string'
                                                    ? c.header
                                                    : c.id)
                                            }
                                            width={width(c)}
                                            min={c.minWidth ?? 60}
                                            onChange={(w) =>
                                                setWidths((old) => ({
                                                    ...old,
                                                    [c.id]: w,
                                                }))
                                            }
                                            onFit={() => fit(c.id)}
                                        />
                                    )}
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                {shown.map((g) => {
                    // eingeklappte Gruppen: Zeilen erst beim Aufklappen; zum Messen der Breiten trotzdem kurz zeigen
                    const auf = !collapsible || offen.has(g.key);
                    const anzahl = lengths.get(g.key) ?? g.rows.length;

                    return (
                        <tbody key={g.key || 'alle'}>
                            {g.title ? (
                                <tr className="border-t border-border bg-muted/50">
                                    <th
                                        scope="colgroup"
                                        colSpan={columns.length}
                                        className="px-3 py-2 text-left font-semibold"
                                    >
                                        {collapsible ? (
                                            <button
                                                type="button"
                                                aria-expanded={auf}
                                                onClick={() =>
                                                    aufklappen(g.key)
                                                }
                                                className="sticky left-3 inline-flex items-center gap-1 rounded-sm text-left focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                            >
                                                <ChevronRight
                                                    aria-hidden
                                                    className={cn(
                                                        'size-4 transition-transform',
                                                        auf && 'rotate-90',
                                                    )}
                                                />
                                                {g.title}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    ({anzahl})
                                                </span>
                                            </button>
                                        ) : (
                                            <span className="sticky left-3">
                                                {g.title}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    ({anzahl})
                                                </span>
                                            </span>
                                        )}
                                    </th>
                                </tr>
                            ) : null}
                            {(auf || waiting ? g.rows : []).map((r) => (
                                <tr
                                    key={`${g.key}-${getRowId(r)}`}
                                    className={cn(
                                        'border-t border-border align-top',
                                        rowClassName?.(r),
                                    )}
                                >
                                    {columns.map((c, i) => (
                                        <td
                                            key={c.id}
                                            style={stickyStyle(c, i)}
                                            translate={
                                                c.noTranslate ? 'no' : undefined
                                            }
                                            className={cn(
                                                'px-3 py-2 break-words',
                                                stickyClass(c),
                                                c.className,
                                            )}
                                        >
                                            {c.cell(r)}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    );
                })}
                {count === 0 ? (
                    <tbody>
                        <tr>
                            <td
                                colSpan={columns.length}
                                className="px-3 py-6 text-center text-muted-foreground"
                            >
                                {empty ?? 'Keine Einträge.'}
                            </td>
                        </tr>
                    </tbody>
                ) : null}
            </table>
        </div>
    );
}

/**
 * Splitter am rechten Rand des Spaltenkopfs: ziehen mit der Maus, Pfeiltasten ±16 px; Doppelklick bzw. Enter passt
 * die Breite an den Inhalt an (#128).
 */
function Splitter({
    label,
    width,
    min,
    onChange,
    onFit,
}: {
    label: string;
    width: number;
    min: number;
    onChange: (width: number) => void;
    onFit: () => void;
}) {
    const start = useRef<{ x: number; w: number } | null>(null);
    const clamp = (w: number) => Math.max(min, Math.min(1200, Math.round(w)));

    const down = (e: ReactPointerEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.currentTarget.setPointerCapture(e.pointerId);
        start.current = { x: e.clientX, w: width };
    };
    const move = (e: ReactPointerEvent<HTMLDivElement>) => {
        if (start.current) {
            onChange(clamp(start.current.w + e.clientX - start.current.x));
        }
    };
    const up = () => {
        start.current = null;
    };
    const key = (e: KeyboardEvent<HTMLDivElement>) => {
        if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
            e.preventDefault();
            onChange(clamp(width + (e.key === 'ArrowRight' ? 16 : -16)));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            onFit();
        }
    };

    return (
        <div
            role="separator"
            aria-orientation="vertical"
            aria-label={`Breite der Spalte «${label}»`}
            aria-valuenow={width}
            aria-valuemin={min}
            aria-valuemax={1200}
            tabIndex={0}
            onPointerDown={down}
            onPointerMove={move}
            onPointerUp={up}
            onPointerCancel={up}
            onKeyDown={key}
            onDoubleClick={onFit}
            title="Ziehen: Breite ändern · Doppelklick: an Inhalt anpassen"
            className="absolute top-0 right-0 h-full w-2 cursor-col-resize touch-none border-r-2 border-transparent hover:border-border focus-visible:border-ring focus-visible:outline-none"
        />
    );
}
