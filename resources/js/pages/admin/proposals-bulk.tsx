import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { wertText } from '@/lib/proposals';

type Zeile = {
    feld: string;
    label: string;
    basis: unknown;
    aktuell: unknown;
    vorschlag: unknown;
    konflikt: boolean;
    erledigt: boolean;
};

type Vorschlag = {
    id: string;
    nummer: number;
    art: 'new' | 'change';
    titel: string;
    von: string;
    begruendung: string | null;
    vergleich: Zeile[];
};

const OFFIZIELL = [
    'official_abbreviation',
    'official_name',
    'official_aliases',
];

/**
 * Vorschläge gesammelt übernehmen (#588): Filter nach Servicekonto und Art, je Vorschlag die Änderungen Feld für Feld,
 * Felder abwählen, ausgewählte annehmen (als Entwurf) oder ablehnen. Felder mit Konflikt bleiben aussen vor.
 */
export default function ProposalsBulk({
    vorschlaege,
    konten,
    filter,
    labels,
    offiziellErlaubt,
}: {
    vorschlaege: Vorschlag[];
    konten: { id: string; name: string }[];
    filter: { konto: string; art: string };
    labels: Record<string, Record<string, string>>;
    offiziellErlaubt: boolean;
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const [gewaehlt, setGewaehlt] = useState<string[]>([]);
    const [aus, setAus] = useState<Record<string, string[]>>({});
    const [begruendung, setBegruendung] = useState('');
    const [sending, setSending] = useState(false);

    const filtern = (key: 'konto' | 'art', value: string) =>
        router.get(
            '/admin/vorschlaege/sammeln',
            { ...filter, [key]: value },
            { preserveScroll: true },
        );
    const umschalten = (id: string, an: boolean) =>
        setGewaehlt((g) => (an ? [...g, id] : g.filter((x) => x !== id)));
    const feldUmschalten = (id: string, feld: string, an: boolean) =>
        setAus((a) => ({
            ...a,
            [id]: an
                ? (a[id] ?? []).filter((f) => f !== feld)
                : [...(a[id] ?? []), feld],
        }));
    const gesperrt = (z: Zeile) =>
        z.konflikt ||
        z.erledigt ||
        (!offiziellErlaubt && OFFIZIELL.includes(z.feld));
    const senden = (aktion: 'annehmen' | 'ablehnen') => {
        setSending(true);
        router.post(
            '/admin/vorschlaege/sammeln',
            { ids: gewaehlt, aktion, begruendung, felder_aus: aus },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setGewaehlt([]);
                    setAus({});
                    setBegruendung('');
                },
                onFinish: () => setSending(false),
            },
        );
    };
    const auswahl = (
        <select
            className="h-9 rounded-md border border-input bg-background px-2 text-sm"
            aria-label="Eingereicht von"
            value={filter.konto}
            onChange={(e) => filtern('konto', e.target.value)}
        >
            <option value="">alle</option>
            <option value="personen">Personen</option>
            {konten.map((k) => (
                <option key={k.id} value={k.id}>
                    Servicekonto «{k.name}»
                </option>
            ))}
        </select>
    );

    return (
        <>
            <Head title="Vorschläge gesammelt prüfen" />
            <p className="text-sm">
                <Link
                    href="/admin/vorschlaege"
                    className="text-link underline-offset-4 hover:underline"
                >
                    ← Vorschläge
                </Link>
            </p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                Vorschläge gesammelt prüfen
            </h1>
            <p className="mt-2 max-w-prose text-sm text-muted-foreground">
                Ausgewählte Vorschläge werden als Entwurf übernommen; nichts
                wird veröffentlicht. Felder mit Konflikt (seit dem Einreichen
                geändert) bleiben aussen vor – diese einzeln prüfen.
            </p>

            <div className="mt-6 flex flex-wrap items-center gap-3 text-sm">
                <label className="flex items-center gap-2">Von {auswahl}</label>
                <label className="flex items-center gap-2">
                    Art
                    <select
                        className="h-9 rounded-md border border-input bg-background px-2 text-sm"
                        value={filter.art}
                        onChange={(e) => filtern('art', e.target.value)}
                    >
                        <option value="">alle</option>
                        <option value="new">Neue Begriffe</option>
                        <option value="change">Korrekturen</option>
                    </select>
                </label>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        setGewaehlt(
                            gewaehlt.length === vorschlaege.length
                                ? []
                                : vorschlaege.map((v) => v.id),
                        )
                    }
                    disabled={vorschlaege.length === 0}
                >
                    {gewaehlt.length === vorschlaege.length &&
                    vorschlaege.length > 0
                        ? 'Keine wählen'
                        : 'Alle wählen'}
                </Button>
            </div>

            {vorschlaege.length === 0 ? (
                <p className="mt-6 text-sm text-muted-foreground">
                    Keine offenen Vorschläge für diese Auswahl.
                </p>
            ) : (
                <ul className="mt-6 grid gap-4">
                    {vorschlaege.map((v) => {
                        const an = gewaehlt.includes(v.id);
                        return (
                            <li
                                key={v.id}
                                className={`rounded-lg border p-4 ${an ? 'border-primary' : ''}`}
                            >
                                <label className="flex items-start gap-3">
                                    <input
                                        type="checkbox"
                                        className="mt-1.5"
                                        checked={an}
                                        onChange={(e) =>
                                            umschalten(v.id, e.target.checked)
                                        }
                                    />
                                    <span>
                                        <span
                                            className="font-medium"
                                            translate="no"
                                        >
                                            {v.titel || '–'}
                                        </span>{' '}
                                        <Badge variant="outline">
                                            {v.art === 'new'
                                                ? 'Neuer Begriff'
                                                : 'Korrektur'}
                                        </Badge>
                                        <span className="block text-xs text-muted-foreground">
                                            Nr.{' '}
                                            <Link
                                                href={`/admin/vorschlaege/${v.id}`}
                                                className="text-link underline-offset-4 hover:underline"
                                            >
                                                {v.nummer}
                                            </Link>{' '}
                                            · {v.von}
                                        </span>
                                    </span>
                                </label>
                                {v.begruendung ? (
                                    <p className="mt-2 text-sm whitespace-pre-wrap text-muted-foreground">
                                        {v.begruendung}
                                    </p>
                                ) : null}
                                <dl className="mt-3 grid grid-cols-[auto_minmax(8rem,max-content)_1fr] items-start gap-x-3 gap-y-1 text-xs">
                                    {v.vergleich.map((z) => {
                                        const feldAn =
                                            !gesperrt(z) &&
                                            !(aus[v.id] ?? []).includes(z.feld);
                                        const l = labels[z.feld] ?? {};
                                        return (
                                            <div
                                                key={z.feld}
                                                className="contents"
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="mt-0.5"
                                                    aria-label={`${z.label} übernehmen`}
                                                    disabled={gesperrt(z)}
                                                    checked={feldAn}
                                                    onChange={(e) =>
                                                        feldUmschalten(
                                                            v.id,
                                                            z.feld,
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                                <dt className="text-muted-foreground">
                                                    {z.label}
                                                    {z.konflikt ? (
                                                        <span className="ml-1 rounded bg-destructive/10 px-1 text-[10px] font-medium text-destructive">
                                                            Konflikt
                                                        </span>
                                                    ) : z.erledigt ? (
                                                        <span className="ml-1 rounded bg-muted px-1 text-[10px] font-medium">
                                                            schon so
                                                        </span>
                                                    ) : null}
                                                </dt>
                                                <dd
                                                    translate="no"
                                                    className={`min-w-0 break-words whitespace-pre-wrap ${feldAn ? '' : 'text-muted-foreground'}`}
                                                >
                                                    {v.art === 'change' ? (
                                                        <span className="block text-muted-foreground line-through">
                                                            {wertText(
                                                                z.aktuell,
                                                                l,
                                                            )}
                                                        </span>
                                                    ) : null}
                                                    {wertText(z.vorschlag, l)}
                                                </dd>
                                            </div>
                                        );
                                    })}
                                </dl>
                            </li>
                        );
                    })}
                </ul>
            )}

            <div className="sticky bottom-0 mt-6 grid gap-3 border-t bg-background py-4">
                {errors.ids ? (
                    <Alert variant="destructive">
                        <AlertDescription>{errors.ids}</AlertDescription>
                    </Alert>
                ) : null}
                <div className="flex flex-wrap items-end gap-3">
                    <Button
                        disabled={sending || gewaehlt.length === 0}
                        onClick={() => senden('annehmen')}
                    >
                        {gewaehlt.length} annehmen (als Entwurf)
                    </Button>
                    <div className="grid min-w-64 flex-1 gap-1">
                        <Textarea
                            aria-label="Begründung für die Ablehnung"
                            placeholder="Begründung für die Ablehnung"
                            rows={1}
                            value={begruendung}
                            onChange={(e) => setBegruendung(e.target.value)}
                        />
                        <InputError message={errors.begruendung} />
                    </div>
                    <Button
                        variant="outline"
                        disabled={
                            sending ||
                            gewaehlt.length === 0 ||
                            begruendung.trim() === ''
                        }
                        onClick={() => senden('ablehnen')}
                    >
                        {gewaehlt.length} ablehnen
                    </Button>
                </div>
            </div>
        </>
    );
}
