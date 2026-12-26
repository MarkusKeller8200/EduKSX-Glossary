import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Alert, Badge } from '@eduksx/ui';
import { Checkbox } from '@/components/ui/checkbox';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Konto = {
    id: string;
    name: string;
    zweck: string;
    verantwortlich: string | null;
    /** Die verantwortliche Person hat keinen Zugang mehr (MX15) */
    ohne_zugang_seit: string | null;
    /** Offener Vorschlag für eine neue verantwortliche Person (#821) */
    vorschlag_bis: string | null;
    status: string;
    scopes: string[];
    angelegt: string | null;
};

type Token = {
    id: string;
    name: string;
    praefix: string;
    bis: string;
    zuletzt: string | null;
    widerrufen: string | null;
    gueltig: boolean;
};

type Eintrag = {
    am: string;
    aktion: string;
    von: string | null;
    ergebnis: string;
    details: Record<string, unknown> | null;
};

const datum = (iso: string) =>
    new Date(iso).toLocaleString('de-CH', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

/** Servicekonto mit Token und Protokoll (#47). */
export default function ServiceAccountShow({
    konto,
    token,
    neuesToken,
    protokoll,
    zugriffe,
    scopeNamen,
    maxTage,
}: {
    konto: Konto;
    token: Token[];
    neuesToken: string | null;
    protokoll: Eintrag[];
    zugriffe: Eintrag[];
    scopeNamen: Record<string, string>;
    maxTage: number;
}) {
    const aktiv = konto.status === 'active';

    return (
        <>
            <Head title={konto.name} />
            <p className="text-sm">
                <Link
                    href="/admin/servicekonten"
                    className="text-link underline-offset-4 hover:underline"
                >
                    ← Servicekonten
                </Link>
            </p>
            <div className="mt-2 flex flex-wrap items-end justify-between gap-4">
                <h1 className="text-3xl font-semibold tracking-tight">
                    {konto.name}{' '}
                    {aktiv ? null : <Badge variant="outline">gesperrt</Badge>}
                </h1>
                <Button
                    variant="outline"
                    onClick={() =>
                        router.post(
                            `/admin/servicekonten/${konto.id}/status`,
                            { aktiv: !aktiv },
                            { preserveScroll: true },
                        )
                    }
                >
                    {aktiv ? 'Sperren' : 'Entsperren'}
                </Button>
            </div>
            <dl className="mt-4 grid max-w-2xl gap-x-6 gap-y-1 text-sm sm:grid-cols-[10rem_1fr]">
                <dt className="text-muted-foreground">Zweck</dt>
                <dd>{konto.zweck}</dd>
                <dt className="text-muted-foreground">Verantwortlich</dt>
                <dd>
                    {konto.verantwortlich ?? '–'}
                    {konto.ohne_zugang_seit ? (
                        <p className="mt-1">
                            Ohne Zugang seit {konto.ohne_zugang_seit}. Ohne neue
                            verantwortliche Person wird das Servicekonto
                            gesperrt.
                        </p>
                    ) : null}
                    {konto.vorschlag_bis ? (
                        <p className="mt-1 text-muted-foreground">
                            Eine neue Person ist vorgeschlagen und kann bis{' '}
                            {konto.vorschlag_bis} annehmen.
                        </p>
                    ) : null}
                    <VerantwortungUebergeben id={konto.id} />
                </dd>
                <dt className="text-muted-foreground">Scopes</dt>
                <dd>
                    {konto.scopes.length
                        ? konto.scopes.map((s) => scopeNamen[s] ?? s).join('; ')
                        : 'keine (nur Selbstauskunft)'}
                    <ScopesAendern
                        id={konto.id}
                        aktuell={konto.scopes}
                        scopeNamen={scopeNamen}
                    />
                </dd>
                <dt className="text-muted-foreground">Angelegt</dt>
                <dd>{konto.angelegt ?? '–'}</dd>
            </dl>

            {neuesToken ? <NeuesToken wert={neuesToken} /> : null}

            <h2 className="mt-8 text-lg font-semibold">Token</h2>
            {token.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Noch kein Token.
                </p>
            ) : (
                <ul className="mt-2 grid max-w-2xl gap-2">
                    {token.map((t) => (
                        <li
                            key={t.id}
                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm"
                        >
                            <div>
                                <span className="font-medium">{t.name}</span>{' '}
                                <code className="text-muted-foreground">
                                    {t.praefix}…
                                </code>
                                <span className="block text-muted-foreground">
                                    {t.widerrufen
                                        ? `widerrufen am ${t.widerrufen}`
                                        : t.gueltig
                                          ? `gültig bis ${t.bis}`
                                          : `abgelaufen am ${t.bis}`}
                                    {t.zuletzt
                                        ? ` · zuletzt genutzt ${datum(t.zuletzt)}`
                                        : ' · noch nicht genutzt'}
                                </span>
                            </div>
                            {t.gueltig ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.delete(
                                            `/admin/servicekonten/token/${t.id}`,
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Widerrufen
                                </Button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
            {aktiv ? <NeuesTokenForm id={konto.id} maxTage={maxTage} /> : null}

            <h2 className="mt-8 text-lg font-semibold">Zugriffe</h2>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                Die letzten 50 Zugriffe und Abweisungen. Einträge werden nach
                der Aufbewahrungsfrist gelöscht. Nur zur Sicherheit und
                Nachvollziehbarkeit, nicht zur Kontrolle von Personen.
            </p>
            <Eintraege eintraege={zugriffe} leer="Noch keine Zugriffe." />

            <h2 className="mt-8 text-lg font-semibold">Änderungen</h2>
            <Eintraege eintraege={protokoll} leer="Noch keine Änderungen." />
        </>
    );
}

function Eintraege({
    eintraege,
    leer,
}: {
    eintraege: Eintrag[];
    leer: string;
}) {
    if (eintraege.length === 0) {
        return <p className="mt-2 text-sm text-muted-foreground">{leer}</p>;
    }
    return (
        <ul className="mt-2 grid max-w-2xl gap-1 text-sm">
            {eintraege.map((e, i) => (
                <li key={i}>
                    <span className="text-muted-foreground">{datum(e.am)}</span>{' '}
                    {e.aktion}
                    {Array.isArray(e.details?.scopes) &&
                    e.aktion === 'Zugriff' ? (
                        <>
                            {' '}
                            <code>{e.details.scopes.join(', ')}</code>
                        </>
                    ) : null}
                    {e.von ? ` · ${e.von}` : ''}
                    {e.ergebnis !== 'ok' ? (
                        <Badge variant="outline" className="ml-2">
                            abgewiesen
                            {typeof e.details?.reason === 'string'
                                ? `: ${e.details.reason}`
                                : ''}
                        </Badge>
                    ) : null}
                </li>
            ))}
        </ul>
    );
}

function NeuesToken({ wert }: { wert: string }) {
    const [kopiert, setKopiert] = useState(false);
    const kopieren = () => {
        void navigator.clipboard
            ?.writeText(wert)
            .then(() => setKopiert(true))
            .catch(() => setKopiert(false));
    };

    return (
        <Alert
            variant="warning"
            className="mt-6 max-w-2xl"
            announce
            title="Neues Token – nur jetzt sichtbar"
        >
            <p>
                Jetzt kopieren und in der Integration hinterlegen (Kopfzeile{' '}
                <code>Authorization: Bearer …</code>). Das Glossary speichert
                nur einen Hash.
            </p>
            <p
                className="mt-2 rounded-md bg-muted px-3 py-2 font-mono break-all"
                translate="no"
            >
                {wert}
            </p>
            <Button
                variant="outline"
                size="sm"
                className="mt-2"
                onClick={kopieren}
            >
                {kopiert ? 'Kopiert' : 'Kopieren'}
            </Button>
        </Alert>
    );
}

function NeuesTokenForm({ id, maxTage }: { id: string; maxTage: number }) {
    const form = useForm({ name: '', tage: 90 });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/servicekonten/${id}/token`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <form
            onSubmit={submit}
            className="mt-4 grid max-w-2xl gap-4 rounded-lg border border-border p-4 sm:grid-cols-[1fr_10rem_auto] sm:items-end"
        >
            <div className="grid gap-2">
                <Label htmlFor="tk-name">Neues Token</Label>
                <Input
                    id="tk-name"
                    placeholder="z. B. Produktion"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="tk-tage">Gültig (Tage)</Label>
                <Input
                    id="tk-tage"
                    type="number"
                    min={1}
                    max={maxTage}
                    value={form.data.tage}
                    onChange={(e) =>
                        form.setData('tage', Number(e.target.value))
                    }
                    required
                />
            </div>
            <Button type="submit" disabled={form.processing}>
                Erstellen
            </Button>
            <div className="sm:col-span-3">
                <InputError message={errors.name ?? errors.tage} />
            </div>
        </form>
    );
}

/** Scopes nachträglich ändern (#554): Token bleiben gültig. */
function ScopesAendern({
    id,
    aktuell,
    scopeNamen,
}: {
    id: string;
    aktuell: string[];
    scopeNamen: Record<string, string>;
}) {
    const [offen, setOffen] = useState(false);
    const form = useForm<{ scopes: string[] }>({ scopes: aktuell });
    if (!offen) {
        return (
            <Button
                variant="link"
                size="sm"
                className="h-auto px-1"
                onClick={() => setOffen(true)}
            >
                ändern
            </Button>
        );
    }
    const speichern = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/admin/servicekonten/${id}/scopes`, {
            preserveScroll: true,
            onSuccess: () => setOffen(false),
        });
    };
    return (
        <form onSubmit={speichern} className="mt-2 grid gap-2">
            {Object.entries(scopeNamen).map(([key, label]) => (
                <Checkbox
                    key={key}
                    label={
                        <span>
                            <code>{key}</code> – {label}
                        </span>
                    }
                    checked={form.data.scopes.includes(key)}
                    onCheckedChange={(v) =>
                        form.setData(
                            'scopes',
                            v === true
                                ? [...form.data.scopes, key]
                                : form.data.scopes.filter((s) => s !== key),
                        )
                    }
                />
            ))}
            <InputError message={form.errors.scopes} />
            <p className="text-xs text-muted-foreground">
                Bestehende Token bleiben gültig und erhalten sofort die neuen
                Rechte.
            </p>
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Scopes speichern
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={() => {
                        form.reset();
                        setOffen(false);
                    }}
                >
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}

/** Neue verantwortliche Person vorschlagen (#821): Sie nimmt selbst an, danach sind alle Token widerrufen. */
function VerantwortungUebergeben({ id }: { id: string }) {
    const [offen, setOffen] = useState(false);
    const form = useForm({ email: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/admin/servicekonten/${id}/verantwortung`, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOffen(false);
            },
        });
    };
    if (!offen) {
        return (
            <Button
                variant="link"
                size="sm"
                className="h-auto p-0"
                onClick={() => setOffen(true)}
            >
                Andere Person vorschlagen
            </Button>
        );
    }

    return (
        <form onSubmit={submit} className="mt-2 grid max-w-md gap-2">
            <Label htmlFor="verantwortung-email">
                E-Mail-Adresse der neuen verantwortlichen Person
            </Label>
            <Input
                id="verantwortung-email"
                type="email"
                autoComplete="off"
                value={form.data.email}
                onChange={(e) => form.setData('email', e.target.value)}
                required
                aria-invalid={form.errors.email ? true : undefined}
                aria-describedby="verantwortung-hinweis"
            />
            <InputError message={form.errors.email} />
            <p
                id="verantwortung-hinweis"
                className="text-sm text-muted-foreground"
            >
                Die Person erhält eine E-Mail und nimmt innert 14 Tagen selbst
                an. Danach sind alle bisherigen Token widerrufen und müssen neu
                erstellt werden.
            </p>
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Vorschlagen
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setOffen(false)}
                >
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}
