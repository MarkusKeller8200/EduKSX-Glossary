import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

type Treffer = {
    text: string;
    count: number;
    terms: {
        code: string;
        abbreviation: string | null;
        name: string | null;
        short_description: string | null;
    }[];
};

type Ergebnis = {
    found: Treffer[];
    unknown: { text: string; count: number }[];
};

/**
 * Text prüfen öffentlich (#437, Konzept Einsammeln E2): «Welche Begriffe in meinem Text kennt das Glossary?» – ohne
 * Anmeldung. Der Text wird nicht gespeichert; unbekannte Kürzel werden nur als Kürzel gezählt.
 */
export default function TextCheck({
    maxLaenge,
    text,
    ergebnis,
}: {
    maxLaenge: number;
    text: string;
    ergebnis: Ergebnis | null;
}) {
    const form = useForm({ text, bezeichnungen: false });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/text-pruefen', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Text prüfen" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Text prüfen
            </h1>
            <p className="mt-2 max-w-prose text-sm text-muted-foreground">
                Fügen Sie einen Text ein, z. B. einen Elternbrief. Das Glossary
                zeigt, welche Abkürzungen und Begriffe es erklärt. Der Text wird
                nicht gespeichert; Kürzel, die fehlen, zählen wir anonym, damit
                die Redaktion sie ergänzen kann.
            </p>

            <form onSubmit={submit} className="mt-6 grid max-w-3xl gap-3">
                <Label htmlFor="text">Text</Label>
                <Textarea
                    id="text"
                    rows={10}
                    maxLength={maxLaenge}
                    value={form.data.text}
                    onChange={(e) => form.setData('text', e.target.value)}
                />
                <span className="text-xs text-muted-foreground">
                    {form.data.text.length.toLocaleString('de-CH')} /{' '}
                    {maxLaenge.toLocaleString('de-CH')} Zeichen
                </span>
                <InputError message={form.errors.text} />
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={form.data.bezeichnungen}
                        onChange={(e) =>
                            form.setData('bezeichnungen', e.target.checked)
                        }
                    />
                    auch ausgeschriebene Bezeichnungen suchen
                </label>
                <div>
                    <Button
                        type="submit"
                        disabled={
                            form.processing || form.data.text.trim() === ''
                        }
                    >
                        Prüfen
                    </Button>
                </div>
            </form>

            {ergebnis ? (
                <div className="mt-10 grid max-w-3xl gap-8">
                    <section>
                        <h2 className="text-lg font-semibold">
                            Erklärt ({ergebnis.found.length})
                        </h2>
                        {ergebnis.found.length === 0 ? (
                            <p className="mt-2 text-sm text-muted-foreground">
                                Keine bekannten Begriffe gefunden.
                            </p>
                        ) : (
                            <dl className="mt-3 grid gap-3 text-sm">
                                {ergebnis.found.map((f) => (
                                    <div key={f.text}>
                                        <dt
                                            className="font-medium"
                                            translate="no"
                                        >
                                            {f.text}{' '}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                {f.count}×
                                            </span>
                                        </dt>
                                        {f.terms.map((t) => (
                                            <dd key={t.code} className="ml-4">
                                                <Link
                                                    href={`/g/${t.code}`}
                                                    className="text-link underline-offset-4 hover:underline"
                                                >
                                                    {t.name ?? t.abbreviation}
                                                </Link>
                                                {t.short_description ? (
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        – {t.short_description}
                                                    </span>
                                                ) : null}
                                            </dd>
                                        ))}
                                    </div>
                                ))}
                            </dl>
                        )}
                    </section>
                    {ergebnis.unknown.length > 0 ? (
                        <section>
                            <h2 className="text-lg font-semibold">
                                Noch nicht im Glossary (
                                {ergebnis.unknown.length})
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Diese Kürzel kennt das Glossary noch nicht; die
                                Redaktion sieht sie als Kandidaten.
                            </p>
                            <p className="mt-2 text-sm" translate="no">
                                {ergebnis.unknown
                                    .map((u) => `${u.text} (${u.count}×)`)
                                    .join(', ')}
                            </p>
                        </section>
                    ) : null}
                </div>
            ) : null}
        </>
    );
}
