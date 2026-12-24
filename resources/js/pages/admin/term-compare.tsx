import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@eduksx/ui';
import { ColorBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { confirmAction } from '@/components/confirm-dialog';
import { can } from '@/lib/access';
import { stateClasses } from '@/lib/colors';
import { diffWords } from '@/lib/diff-words';

type Kopf = {
    revision: number;
    art: string;
    am: string;
    von: string | null;
    rolle: string | null;
    quelle: string | null;
    veroeffentlicht_am: string | null;
    ist_veroeffentlicht: boolean;
    ist_aktuell: boolean;
};
type Zeile = {
    key: string;
    feld: string;
    art: 'text' | 'liste' | 'wert';
    a: string | string[];
    b: string | string[];
    geaendert: boolean;
};

const ART: Record<string, string> = {
    created: 'angelegt',
    updated: 'geändert',
    merged: 'zusammengeführt',
    restored: 'wiederhergestellt',
};
const ROLLE: Record<string, string> = {
    community: 'Community',
    moderator: 'Moderation',
    admin: 'Administration',
    developer: 'Developer',
    service: 'Dienst',
    system: 'System',
};
const QUELLE: Record<string, string> = {
    excel: 'Excel-Import',
    altwerte: 'Altwerte',
    tabelle: 'Tabelle',
};

function datum(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString('de-CH', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '';
}

/** Wortunterschiede: in A entfernt (durchgestrichen), in B hinzugefügt (hervorgehoben). */
function TextDiff({ a, b, seite }: { a: string; b: string; seite: 'a' | 'b' }) {
    if (a === b) {
        return (
            <span className="whitespace-pre-wrap">{seite === 'a' ? a : b}</span>
        );
    }
    return (
        <span className="whitespace-pre-wrap">
            {diffWords(a, b).map((teil, i) => {
                if (teil.art === 'gleich') {
                    return <span key={i}>{teil.text}</span>;
                }
                if (teil.art === 'entfernt' && seite === 'a') {
                    return (
                        <del
                            key={i}
                            className="rounded-sm bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200"
                        >
                            {teil.text}
                        </del>
                    );
                }
                if (teil.art === 'neu' && seite === 'b') {
                    return (
                        <ins
                            key={i}
                            className="rounded-sm bg-green-100 text-green-900 no-underline dark:bg-green-950 dark:text-green-200"
                        >
                            {teil.text}
                        </ins>
                    );
                }
                return null;
            })}
        </span>
    );
}

/** Listen: in A entfernte und in B hinzugekommene Einträge markiert. */
function ListDiff({
    eigene,
    andere,
    seite,
}: {
    eigene: string[];
    andere: string[];
    seite: 'a' | 'b';
}) {
    if (eigene.length === 0) {
        return <span className="text-muted-foreground">–</span>;
    }
    return (
        <ul className="space-y-0.5">
            {eigene.map((e) => {
                const anders = !andere.includes(e);
                return (
                    <li
                        key={e}
                        className={
                            anders
                                ? seite === 'a'
                                    ? 'text-red-900 line-through dark:text-red-200'
                                    : 'text-green-900 dark:text-green-200'
                                : ''
                        }
                    >
                        {anders ? (seite === 'a' ? '− ' : '+ ') : ''}
                        {e}
                    </li>
                );
            })}
        </ul>
    );
}

function Wert({ z, seite }: { z: Zeile; seite: 'a' | 'b' }) {
    const eigen = seite === 'a' ? z.a : z.b;
    const ander = seite === 'a' ? z.b : z.a;
    if (z.art === 'liste') {
        return (
            <ListDiff
                eigene={eigen as string[]}
                andere={ander as string[]}
                seite={seite}
            />
        );
    }
    if ((eigen as string) === '') {
        return <span className="text-muted-foreground">–</span>;
    }
    if (z.art === 'text' && z.geaendert) {
        return <TextDiff a={z.a as string} b={z.b as string} seite={seite} />;
    }
    return (
        <span
            className={
                z.geaendert
                    ? seite === 'a'
                        ? 'text-red-900 line-through dark:text-red-200'
                        : 'text-green-900 dark:text-green-200'
                    : 'whitespace-pre-wrap'
            }
        >
            {eigen as string}
        </span>
    );
}

/** Zwei Revisionen eines Begriffs vergleichen (#529). */
export default function TermCompare({
    begriff: b,
    revisionen,
    a,
    b: rb,
    zeilen,
}: {
    begriff: {
        id: string;
        titel: string;
        revision: number;
        veroeffentlicht: number | null;
        zusammengefuehrt: boolean;
    };
    revisionen: { revision: number; veroeffentlicht: boolean }[];
    a: Kopf;
    b: Kopf;
    zeilen: Zeile[];
}) {
    const { auth } = usePage().props;
    const darfBearbeiten = can(auth, 'edit-terms') && !b.zusammengefuehrt;
    const [alle, setAlle] = useState(false);
    const [sending, setSending] = useState(false);
    const sichtbar = alle ? zeilen : zeilen.filter((z) => z.geaendert);

    const wechseln = (seite: 'a' | 'b', wert: string) => {
        router.get(
            `/admin/begriffe/${b.id}/vergleich`,
            {
                a: seite === 'a' ? wert : String(a.revision),
                b: seite === 'b' ? wert : String(rb.revision),
            },
            { preserveScroll: true, preserveState: true },
        );
    };
    const wiederherstellen = async (revision: number) => {
        if (
            await confirmAction(
                `Revision ${revision} als neue Revision wiederherstellen (Entwurf)?`,
            )
        ) {
            setSending(true);
            router.post(
                `/admin/begriffe/${b.id}/wiederherstellen`,
                { revision, veroeffentlichen: false },
                { onFinish: () => setSending(false) },
            );
        }
    };

    const kopf = (k: Kopf, seite: 'a' | 'b') => (
        <div className="space-y-1 text-sm">
            <label className="flex items-center gap-2">
                <span className="font-medium">
                    {seite === 'a' ? 'Links' : 'Rechts'}
                </span>
                <NativeSelect
                    value={String(k.revision)}
                    onChange={(e) => wechseln(seite, e.target.value)}
                    aria-label={`Revision ${seite === 'a' ? 'links' : 'rechts'}`}
                >
                    {revisionen.map((r) => (
                        <option key={r.revision} value={r.revision}>
                            V{r.revision}
                            {r.veroeffentlicht ? ' (veröffentlicht)' : ''}
                            {r.revision === b.revision ? ' (aktuell)' : ''}
                        </option>
                    ))}
                </NativeSelect>
            </label>
            <p className="text-muted-foreground">
                {ART[k.art] ?? k.art} {datum(k.am)}
                {k.von ? ` · ${k.von}` : ''}
                {k.rolle ? ` (${ROLLE[k.rolle] ?? k.rolle})` : ''}
                {k.quelle ? ` · ${QUELLE[k.quelle] ?? k.quelle}` : ''}
            </p>
            <p className="flex flex-wrap items-center gap-2">
                {k.ist_veroeffentlicht ? (
                    <ColorBadge className={stateClasses.published}>
                        veröffentlicht
                    </ColorBadge>
                ) : k.veroeffentlicht_am ? (
                    <Badge variant="outline">
                        früher veröffentlicht {datum(k.veroeffentlicht_am)}
                    </Badge>
                ) : (
                    <Badge variant="outline">nie veröffentlicht</Badge>
                )}
                {darfBearbeiten && !k.ist_aktuell ? (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={sending}
                        onClick={() => wiederherstellen(k.revision)}
                    >
                        Diese Revision wiederherstellen
                    </Button>
                ) : null}
            </p>
        </div>
    );

    return (
        <>
            <Head title={`Vergleich – ${b.titel}`} />
            <p className="text-sm">
                <Link
                    href={`/admin/begriffe/${b.id}`}
                    className="text-link underline-offset-4 hover:underline"
                >
                    ← {b.titel}
                </Link>
            </p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                Revisionen vergleichen
            </h1>
            <div className="mt-6 grid gap-6 md:grid-cols-2">
                {kopf(a, 'a')}
                {kopf(rb, 'b')}
            </div>
            <label className="mt-6 flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={alle}
                    onChange={(e) => setAlle(e.target.checked)}
                />
                Alle Felder anzeigen
            </label>
            {a.revision === rb.revision ? (
                <p className="mt-4 text-sm text-muted-foreground">
                    Zweimal dieselbe Revision gewählt.
                </p>
            ) : null}
            {sichtbar.length === 0 ? (
                <p className="mt-4 text-sm text-muted-foreground">
                    Keine Unterschiede.
                </p>
            ) : (
                <div className="mt-4 divide-y divide-border rounded-lg border border-border">
                    {sichtbar.map((z) => (
                        <div
                            key={z.key}
                            className="grid gap-2 p-3 text-sm md:grid-cols-[12rem_1fr_1fr]"
                        >
                            <div className="font-medium text-muted-foreground">
                                {z.feld}
                            </div>
                            <div translate="no">
                                <span className="mr-1 text-xs text-muted-foreground md:hidden">
                                    V{a.revision}:
                                </span>
                                <Wert z={z} seite="a" />
                            </div>
                            <div translate="no">
                                <span className="mr-1 text-xs text-muted-foreground md:hidden">
                                    V{rb.revision}:
                                </span>
                                <Wert z={z} seite="b" />
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </>
    );
}
