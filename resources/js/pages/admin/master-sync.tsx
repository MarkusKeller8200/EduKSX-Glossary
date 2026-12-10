import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

type Begriff = {
    id: string;
    abkuerzung: string;
    bezeichnung: string;
    kurz: string;
    ausgeblendet: boolean;
    im_master: boolean;
    abgeglichen: string | null;
    uebernommen: string | null;
};

type Stand = {
    cursor: number | null;
    last_run_at: string | null;
    ok: boolean | null;
    message: string | null;
};

type Filter = 'ausgeblendet' | 'sichtbar' | 'alle';

const zeit = (iso: string | null) =>
    iso
        ? new Date(iso).toLocaleString('de-CH', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '–';

/**
 * Abgleich mit dem öffentlichen Glossary (#180): Stand, «Jetzt abgleichen» und Master-Begriffe ein- bzw. ausblenden.
 * Ausgeblendete Begriffe erscheinen nirgends öffentlich; übernommene Begriffe sind hier schreibgeschützt.
 */
export default function MasterSync({
    verfuegbar,
    eingeschaltet,
    master,
    modus,
    stand,
    begriffe,
    darfEinstellen,
}: {
    verfuegbar: boolean;
    eingeschaltet: boolean;
    master: string;
    modus: string;
    stand: Stand;
    begriffe: Begriff[];
    darfEinstellen: boolean;
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const [filter, setFilter] = useState<Filter>(
        begriffe.some((b) => b.ausgeblendet) ? 'ausgeblendet' : 'alle',
    );
    const [suche, setSuche] = useState('');
    const [gewaehlt, setGewaehlt] = useState<string[]>([]);
    const [sending, setSending] = useState(false);

    const liste = useMemo(() => {
        const q = suche.trim().toLowerCase();

        return begriffe.filter(
            (b) =>
                (filter === 'alle' ||
                    (filter === 'ausgeblendet') === b.ausgeblendet) &&
                (q === '' ||
                    `${b.abkuerzung} ${b.bezeichnung} ${b.kurz}`
                        .toLowerCase()
                        .includes(q)),
        );
    }, [begriffe, filter, suche]);

    const alleGewaehlt =
        liste.length > 0 && liste.every((b) => gewaehlt.includes(b.id));
    const umschalten = (id: string, an: boolean) =>
        setGewaehlt((g) => (an ? [...g, id] : g.filter((x) => x !== id)));

    const sichtbarkeit = (ausblenden: boolean) => {
        setSending(true);
        router.post(
            '/admin/abgleich/sichtbarkeit',
            { ids: gewaehlt, ausblenden },
            {
                preserveScroll: true,
                onSuccess: () => setGewaehlt([]),
                onFinish: () => setSending(false),
            },
        );
    };

    const jetzt = () => {
        setSending(true);
        router.post(
            '/admin/abgleich/jetzt',
            {},
            { preserveScroll: true, onFinish: () => setSending(false) },
        );
    };

    const anzahl = {
        ausgeblendet: begriffe.filter((b) => b.ausgeblendet).length,
        sichtbar: begriffe.filter((b) => !b.ausgeblendet).length,
        alle: begriffe.length,
    };

    return (
        <>
            <Head title="Abgleich" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Abgleich mit dem öffentlichen Glossary
            </h1>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                Übernimmt die veröffentlichten Begriffe, Kategorien und
                Herkünfte des öffentlichen Glossary. Übernommene Begriffe sind
                hier schreibgeschützt; Änderungen bitte dort vorschlagen.
                Ausgeblendete Begriffe erscheinen nirgends öffentlich (Website,
                Suche, Schnittstelle, Export, Permalink).
            </p>

            {!verfuegbar ? (
                <p className="mt-6 max-w-prose text-sm">
                    Diese Installation ist kein selbst gehostetes Glossary
                    (Rolle unter «Einstellungen › Betrieb»). Der Abgleich ist
                    nur für selbst gehostete Installationen gedacht.
                </p>
            ) : (
                <section className="mt-6 max-w-prose space-y-1 text-sm">
                    <p>
                        <span className="font-medium">Abgleich:</span>{' '}
                        {eingeschaltet ? 'eingeschaltet' : 'ausgeschaltet'} ·{' '}
                        <span className="font-medium">Master:</span> {master} ·{' '}
                        <span className="font-medium">Neue Begriffe:</span>{' '}
                        {modus === 'show_new'
                            ? 'sofort anzeigen'
                            : 'zuerst prüfen'}
                    </p>
                    <p>
                        <span className="font-medium">Letzter Lauf:</span>{' '}
                        {zeit(stand.last_run_at)}
                        {stand.message ? ` – ${stand.message}` : ''}
                    </p>
                    {darfEinstellen ? (
                        <div className="flex flex-wrap items-center gap-2 pt-2">
                            <Button
                                variant="outline"
                                disabled={sending || !eingeschaltet}
                                onClick={jetzt}
                            >
                                Jetzt abgleichen
                            </Button>
                            <Link
                                href="/admin/einstellungen"
                                className="text-link underline-offset-4 hover:underline"
                            >
                                Einstellungen
                            </Link>
                        </div>
                    ) : null}
                    <InputError message={errors.abgleich} />
                </section>
            )}

            {begriffe.length > 0 ? (
                <>
                    <div className="mt-8 flex flex-wrap items-center gap-2">
                        {(['ausgeblendet', 'sichtbar', 'alle'] as Filter[]).map(
                            (f) => (
                                <Button
                                    key={f}
                                    size="sm"
                                    variant={
                                        filter === f ? 'default' : 'outline'
                                    }
                                    aria-pressed={filter === f}
                                    onClick={() => setFilter(f)}
                                >
                                    {f === 'ausgeblendet'
                                        ? 'Ausgeblendet'
                                        : f === 'sichtbar'
                                          ? 'Sichtbar'
                                          : 'Alle'}{' '}
                                    ({anzahl[f]})
                                </Button>
                            ),
                        )}
                        <Input
                            className="ml-auto w-64"
                            placeholder="Suchen"
                            aria-label="Begriffe durchsuchen"
                            value={suche}
                            onChange={(e) => setSuche(e.target.value)}
                        />
                    </div>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            disabled={sending || gewaehlt.length === 0}
                            onClick={() => sichtbarkeit(false)}
                        >
                            Einblenden ({gewaehlt.length})
                        </Button>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={sending || gewaehlt.length === 0}
                            onClick={() => sichtbarkeit(true)}
                        >
                            Ausblenden ({gewaehlt.length})
                        </Button>
                    </div>
                    <table className="mt-4 w-full text-sm">
                        <thead>
                            <tr className="border-b border-border text-left">
                                <th className="w-8 py-2 pr-2">
                                    <Checkbox
                                        aria-label="Alle angezeigten wählen"
                                        checked={alleGewaehlt}
                                        onCheckedChange={(an) =>
                                            setGewaehlt(
                                                an === true
                                                    ? Array.from(
                                                          new Set([
                                                              ...gewaehlt,
                                                              ...liste.map(
                                                                  (b) => b.id,
                                                              ),
                                                          ]),
                                                      )
                                                    : gewaehlt.filter(
                                                          (id) =>
                                                              !liste.some(
                                                                  (b) =>
                                                                      b.id ===
                                                                      id,
                                                              ),
                                                      ),
                                            )
                                        }
                                    />
                                </th>
                                <th className="py-2 pr-4 font-medium">
                                    Begriff
                                </th>
                                <th className="py-2 pr-4 font-medium">
                                    Status
                                </th>
                                <th className="py-2 pr-4 font-medium">
                                    Übernommen
                                </th>
                                <th className="py-2 font-medium">
                                    Zuletzt abgeglichen
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {liste.map((b) => (
                                <tr
                                    key={b.id}
                                    className="border-b border-border/60 align-top"
                                >
                                    <td className="py-2 pr-2">
                                        <Checkbox
                                            aria-label={`${b.abkuerzung || b.bezeichnung} wählen`}
                                            checked={gewaehlt.includes(b.id)}
                                            onCheckedChange={(an) =>
                                                umschalten(b.id, an === true)
                                            }
                                        />
                                    </td>
                                    <td className="py-2 pr-4">
                                        <Link
                                            href={`/admin/begriffe/${b.id}`}
                                            className="font-medium text-link underline-offset-4 hover:underline"
                                        >
                                            {[b.abkuerzung, b.bezeichnung]
                                                .filter(Boolean)
                                                .join(' – ')}
                                        </Link>
                                        {b.kurz ? (
                                            <p className="text-muted-foreground">
                                                {b.kurz}
                                            </p>
                                        ) : null}
                                    </td>
                                    <td className="py-2 pr-4">
                                        <div className="flex flex-wrap gap-1">
                                            {b.ausgeblendet ? (
                                                <Badge variant="secondary">
                                                    ausgeblendet
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">
                                                    sichtbar
                                                </Badge>
                                            )}
                                            {b.im_master ? null : (
                                                <Badge variant="outline">
                                                    im Master zurückgezogen
                                                </Badge>
                                            )}
                                        </div>
                                    </td>
                                    <td className="py-2 pr-4">
                                        {zeit(b.uebernommen)}
                                    </td>
                                    <td className="py-2">
                                        {zeit(b.abgeglichen)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </>
            ) : (
                <p className="mt-8 text-sm text-muted-foreground">
                    Noch keine Begriffe aus dem öffentlichen Glossary.
                </p>
            )}
        </>
    );
}
