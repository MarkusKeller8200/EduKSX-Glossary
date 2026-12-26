import { confirmAction } from '@/components/confirm-dialog';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge, DataTable } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import IconAction from '@/components/icon-action';
import { KeyRound } from '@eduksx/ui/lucide';

type Konto = {
    id: string;
    name: string;
    zweck: string;
    verantwortlich: string | null;
    status: string;
    scopes: string[];
    aktive_token: number;
};

type Vorschlag = {
    id: string;
    name: string;
    zweck: string;
    scopes: string[];
    bis: string | null;
};

/** Vorschläge an die angemeldete Person: Verantwortung für ein Servicekonto übernehmen (#821). */
function Vorschlaege({
    vorschlaege,
    scopes,
}: {
    vorschlaege: Vorschlag[];
    scopes: Record<string, string>;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const annehmen = async (v: Vorschlag) => {
        if (
            await confirmAction(
                `Verantwortung für «${v.name}» übernehmen? Alle bisherigen Token werden widerrufen; der Dienst braucht danach ein neues.`,
                { confirmLabel: 'Übernehmen' },
            )
        ) {
            router.post(
                `/admin/servicekonten/${v.id}/verantwortung/annehmen`,
                {},
                { preserveScroll: true },
            );
        }
    };

    return (
        <section className="mt-6 max-w-2xl">
            <h2 className="text-lg font-semibold">Vorschläge an Sie</h2>
            <p className="mt-1 text-sm text-muted-foreground">
                Sie sind als neue verantwortliche Person vorgeschlagen. Wenn Sie
                nichts tun, verfällt der Vorschlag.
            </p>
            <ul className="mt-2 grid gap-2">
                {vorschlaege.map((v) => (
                    <li
                        key={v.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm"
                    >
                        <div>
                            <p className="font-medium">{v.name}</p>
                            <p>{v.zweck}</p>
                            <p className="text-muted-foreground">
                                {v.scopes
                                    .map((s) => scopes[s] ?? s)
                                    .join('; ') || 'keine Scopes'}{' '}
                                · gültig bis {v.bis ?? '–'}
                            </p>
                        </div>
                        <Button
                            size="sm"
                            aria-label={`Verantwortung für ${v.name} übernehmen`}
                            onClick={() => void annehmen(v)}
                        >
                            Übernehmen
                        </Button>
                    </li>
                ))}
            </ul>
            <InputError message={errors.verantwortung} />
        </section>
    );
}

/** Servicekonten (#47): technische Integrationen ohne Login, mit Token. */
export default function ServiceAccounts({
    konten,
    scopes,
    dienste,
    vorschlaege,
}: {
    konten: Konto[];
    vorschlaege: Vorschlag[];
    scopes: Record<string, string>;
    dienste: boolean;
}) {
    return (
        <>
            <Head title="Servicekonten" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Servicekonten
            </h1>
            <p className="mt-2 max-w-prose text-sm text-muted-foreground">
                Für Integrationen wie das Intranet oder einen MCP-Adapter. Ein
                Servicekonto kann sich nicht anmelden; es arbeitet nur mit
                Token. Token werden einmal angezeigt, sind befristet und einzeln
                widerrufbar. Lesen braucht kein Token – die öffentliche API ist
                frei.
            </p>

            {dienste ? (
                <p className="mt-2 max-w-prose text-sm">
                    <Link
                        href="/admin/servicekonten/dienste"
                        className="text-link underline-offset-4 hover:underline"
                    >
                        Zugriffe von Diensten mit EduKSX-Ident ansehen
                    </Link>
                </p>
            ) : null}

            {vorschlaege.length > 0 ? (
                <Vorschlaege vorschlaege={vorschlaege} scopes={scopes} />
            ) : null}

            {konten.length === 0 ? (
                <p className="mt-6 text-sm text-muted-foreground">
                    Noch keine Servicekonten.
                </p>
            ) : (
                <div className="mt-6">
                    <DataTable<Konto>
                        resizable
                        storageKey="glossary.servicekonten"
                        scroll="page"
                        // Namen der Verantwortlichen: keine Ausgabe als Datei
                        exportable={false}
                        caption="Servicekonten"
                        rows={konten}
                        columns={[
                            {
                                key: 'name',
                                label: 'Name',
                                width: 200,
                                pin: 'left',
                                sortValue: (k) => k.name,
                                cell: (k) => (
                                    <>
                                        <Link
                                            href={`/admin/servicekonten/${k.id}`}
                                            className="font-medium text-link underline-offset-4 hover:underline"
                                        >
                                            {k.name}
                                        </Link>
                                        {k.status !== 'active' ? (
                                            <Badge
                                                variant="outline"
                                                className="ml-2"
                                            >
                                                gesperrt
                                            </Badge>
                                        ) : null}
                                    </>
                                ),
                            },
                            {
                                key: 'zweck',
                                label: 'Zweck',
                                width: 280,
                                sortValue: (k) => k.zweck,
                                cell: (k) => (
                                    <span className="whitespace-normal">
                                        {k.zweck}
                                    </span>
                                ),
                            },
                            {
                                key: 'verantwortlich',
                                label: 'Verantwortlich',
                                width: 180,
                                sortValue: (k) => k.verantwortlich,
                                cell: (k) => k.verantwortlich ?? '–',
                            },
                            {
                                key: 'scopes',
                                label: 'Scopes',
                                width: 200,
                                sortValue: (k) => k.scopes.join(', '),
                                cell: (k) => k.scopes.join(', ') || '–',
                            },
                            {
                                key: 'aktive_token',
                                type: 'number',
                                label: 'Token',
                                width: 110,
                                sortValue: (k) => k.aktive_token,
                                cell: (k) => `${k.aktive_token} gültig`,
                            },
                            {
                                key: 'aktionen',
                                label: 'Aktionen',
                                action: true,
                                pin: 'right',
                                cell: (k) => (
                                    <IconAction
                                        icon={KeyRound}
                                        label={`${k.name}: Token und Protokoll`}
                                        href={`/admin/servicekonten/${k.id}`}
                                    />
                                ),
                            },
                        ]}
                    />
                </div>
            )}

            <NeuesKonto scopes={scopes} />
        </>
    );
}

function NeuesKonto({ scopes }: { scopes: Record<string, string> }) {
    const form = useForm<{ name: string; zweck: string; scopes: string[] }>({
        name: '',
        zweck: '',
        scopes: [],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/servicekonten');
    };

    return (
        <form
            onSubmit={submit}
            className="mt-8 grid max-w-xl gap-4 rounded-lg border border-border p-4"
        >
            <h2 className="text-lg font-semibold">Neues Servicekonto</h2>
            <p className="text-sm text-muted-foreground">
                Verantwortlich sind Sie. Scopes nur im Rahmen Ihrer eigenen
                Rechte.
            </p>
            <div className="grid gap-2">
                <Label htmlFor="sk-name">Name</Label>
                <Input
                    id="sk-name"
                    placeholder="z. B. Intranet Sek Bülach"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    required
                />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="sk-zweck">Zweck</Label>
                <Input
                    id="sk-zweck"
                    placeholder="z. B. Vorschläge aus dem Intranet übermitteln"
                    value={form.data.zweck}
                    onChange={(e) => form.setData('zweck', e.target.value)}
                    required
                />
                <InputError message={errors.zweck} />
            </div>
            <fieldset className="grid gap-2">
                <legend className="text-sm font-medium">Scopes</legend>
                {Object.entries(scopes).map(([key, label]) => (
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
                <InputError message={errors.scopes} />
            </fieldset>
            <div>
                <Button type="submit" disabled={form.processing}>
                    Anlegen
                </Button>
            </div>
        </form>
    );
}
