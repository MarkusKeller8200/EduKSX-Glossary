import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { confirmAction } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import HistoryPanel, { type VerlaufEintrag } from '@/components/history-panel';
import type { FormEvent, ReactNode } from 'react';
import { Alert, Badge } from '@eduksx/ui';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Mitglied = {
    id: number;
    /** Kann hier zum Organisations-Admin ernannt werden (#821) */
    ernennbar: boolean;
    user_id: string;
    name: string;
    email: string;
    rolle: string;
    status: string;
    zweiter_faktor: boolean;
    seit: string | null;
};

type Organisation = {
    id: string;
    name: string;
    /** Kein wirksamer Organisations-Admin, und die Plattform darf einen ernennen (#821) */
    ohne_admin: boolean;
    plattform_id: string | null;
    microsoft_tenant: string | null;
    domain: string | null;
    /** RO14 SG6: Zeitpunkt der Verifizierung bzw. Sperre durch die Plattform */
    verifiziert: string | null;
    gesperrt: string | null;
    angelegt: string | null;
    angelegt_von: string | null;
    mitglieder: Mitglied[];
    einladungen: { email: string; gueltig_bis: string; abgelaufen: boolean }[];
    servicekonten: {
        id: string;
        name: string;
        zweck: string;
        status: string;
        scopes: string[];
    }[];
};

function datum(iso: string | null): string {
    return iso
        ? new Date(iso).toLocaleString('de-CH', {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : '–';
}

async function ernennen(o: Organisation, m: Mitglied) {
    if (
        await confirmAction(
            `${m.name} zum Organisations-Admin von «${o.name}» ernennen? Die Person kann danach Mitglieder, Einladungen und Darstellung verwalten und erhält eine E-Mail.`,
            { confirmLabel: 'Ernennen' },
        )
    ) {
        router.post(
            `/admin/organisationen/${o.id}/mitglieder/${m.id}/admin`,
            {},
            { preserveScroll: true },
        );
    }
}

/**
 * Detail einer Organisation in der Administration (#414): alle Angaben, ohne Token und Geheimnisse. Die Rechteverwaltung
 * der Plattform kann umbenennen, sperren und als verifiziert markieren (RO14 SG6).
 */
export default function OrganizationShow({
    organisation: o,
    verlauf,
}: {
    organisation: Organisation;
    verlauf: VerlaufEintrag[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    return (
        <>
            <Head title={o.name} />
            <p className="text-sm">
                <Link
                    href="/admin/organisationen"
                    className="text-link underline-offset-4 hover:underline"
                >
                    ← Organisationen
                </Link>
            </p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                {o.name}
            </h1>
            <p className="mt-2 flex flex-wrap gap-2">
                {o.verifiziert ? (
                    <Badge variant="outline">verifiziert</Badge>
                ) : (
                    <Badge variant="outline">nicht verifiziert</Badge>
                )}
                {o.gesperrt ? (
                    <Badge variant="destructive">gesperrt</Badge>
                ) : null}
            </p>

            <Abschnitt titel="Angaben">
                <Angaben
                    zeilen={[
                        ['Name', o.name],
                        ['Mandant (ID)', <code key="id">{o.id}</code>],
                        ['Plattform-ID', o.plattform_id ?? '–'],
                        ['Microsoft-Tenant', o.microsoft_tenant ?? '–'],
                        [
                            'Domain',
                            o.domain ? (
                                <span key="domain">
                                    <code>@{o.domain}</code>{' '}
                                    {/* Zuordnung aufheben (#462), z. B. bei zu Unrecht beanspruchter Domain */}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="ml-2"
                                        onClick={async () => {
                                            if (
                                                await confirmAction(
                                                    `Domain @${o.domain} von «${o.name}» lösen? Konten dieser Domain sehen die Organisation dann nicht mehr als Vorschlag; bestehende Mitglieder bleiben.`,
                                                    { confirmLabel: 'Lösen' },
                                                )
                                            ) {
                                                router.delete(
                                                    `/admin/organisationen/${o.id}/domain`,
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        Lösen
                                    </Button>
                                </span>
                            ) : (
                                '–'
                            ),
                        ],
                        ['Angelegt', datum(o.angelegt)],
                        ['Angelegt von', o.angelegt_von ?? '–'],
                        ['Verifiziert', datum(o.verifiziert)],
                        ['Gesperrt seit', datum(o.gesperrt)],
                    ]}
                />
            </Abschnitt>

            <Plattform organisation={o} />

            <Abschnitt titel={`Mitglieder (${o.mitglieder.length})`}>
                {o.ohne_admin ? (
                    <Alert variant="warning" className="mb-3">
                        Diese Organisation hat keinen wirksamen
                        Organisations-Admin.{' '}
                        {o.mitglieder.some((m) => m.ernennbar)
                            ? 'Ernennen Sie ein Mitglied, nachdem Sie die Nachfolge mit der Schule geklärt haben.'
                            : 'Kein Mitglied kommt dafür in Frage: Es braucht ein aktives Konto, das nicht mit EduKSX-Ident verknüpft ist, und niemand ernennt sich selbst.'}
                    </Alert>
                ) : null}
                <InputError message={errors.mitglied} />
                {o.mitglieder.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Keine Mitglieder.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border border-border text-sm">
                        {o.mitglieder.map((m) => (
                            <li
                                key={m.user_id}
                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                            >
                                <span>
                                    <Link
                                        href={`/admin/benutzer/${m.user_id}`}
                                        className="font-medium text-link underline-offset-4 hover:underline"
                                    >
                                        {m.name}
                                    </Link>
                                    {m.email ? (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {m.email}
                                        </span>
                                    ) : null}
                                    <span className="text-muted-foreground">
                                        {' '}
                                        · seit {m.seit ?? '–'}
                                    </span>
                                </span>
                                <span className="flex flex-wrap gap-1">
                                    <Badge variant="outline">{m.rolle}</Badge>
                                    {m.status === 'blocked' ? (
                                        <Badge variant="secondary">
                                            gesperrt
                                        </Badge>
                                    ) : null}
                                    {m.zweiter_faktor ? null : (
                                        <Badge variant="outline">
                                            ohne zweiten Faktor
                                        </Badge>
                                    )}
                                    {m.ernennbar ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`${m.name} zum Organisations-Admin ernennen`}
                                            onClick={() => void ernennen(o, m)}
                                        >
                                            Zum Organisations-Admin ernennen
                                        </Button>
                                    ) : null}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Abschnitt>

            <Abschnitt titel={`Einladungen (${o.einladungen.length})`}>
                {o.einladungen.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Keine Einladungen.
                    </p>
                ) : (
                    <ul className="grid gap-1 text-sm">
                        {o.einladungen.map((e) => (
                            <li key={e.email}>
                                {e.email}{' '}
                                <span className="text-muted-foreground">
                                    ·{' '}
                                    {e.abgelaufen
                                        ? `abgelaufen am ${e.gueltig_bis}`
                                        : `gültig bis ${e.gueltig_bis}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Abschnitt>

            <Abschnitt titel={`Servicekonten (${o.servicekonten.length})`}>
                {o.servicekonten.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Keine Servicekonten.
                    </p>
                ) : (
                    <ul className="grid gap-1 text-sm">
                        {o.servicekonten.map((s) => (
                            <li key={s.id}>
                                <Link
                                    href={`/admin/servicekonten/${s.id}`}
                                    className="font-medium text-link underline-offset-4 hover:underline"
                                >
                                    {s.name}
                                </Link>
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {s.zweck} · {s.status} ·{' '}
                                    {s.scopes.join(', ')}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Abschnitt>

            <HistoryPanel eintraege={verlauf} />
        </>
    );
}

function Abschnitt({
    titel,
    children,
}: {
    titel: string;
    children: ReactNode;
}) {
    return (
        <section className="mt-8">
            <h2 className="text-lg font-semibold">{titel}</h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

function Angaben({ zeilen }: { zeilen: [string, ReactNode][] }) {
    return (
        <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
            {zeilen.map(([k, v]) => (
                <div key={k} className="contents">
                    <dt className="text-muted-foreground">{k}</dt>
                    <dd>{v}</dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Rechteverwaltung der Plattform (RO14 SG6): umbenennen (z. B. wenn der Name eine Schule oder Behörde vortäuscht),
 * sperren bzw. entsperren und als verifiziert markieren. Alles protokolliert.
 */
function Plattform({ organisation: o }: { organisation: Organisation }) {
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;
    const form = useForm({ name: o.name });
    const umbenennen = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/admin/organisationen/${o.id}/name`, {
            preserveScroll: true,
        });
    };
    const aktion = async (
        art: 'sperren' | 'entsperren' | 'verifizieren',
        frage: string,
        label: string,
    ) => {
        if (await confirmAction(frage, { confirmLabel: label })) {
            router.post(
                `/admin/organisationen/${o.id}/${art}`,
                {},
                { preserveScroll: true },
            );
        }
    };

    return (
        <Abschnitt titel="Rechteverwaltung der Plattform">
            <p className="max-w-prose text-sm text-muted-foreground">
                Selbst gegründete Organisationen tragen einen frei gewählten
                Namen und gelten als «nicht verifiziert», bis sie hier geprüft
                sind. Gesperrte Organisationen laden nicht ein, nehmen niemanden
                auf und lassen sich von ihren Organisations-Admins nicht
                verwalten.
            </p>
            <form
                onSubmit={umbenennen}
                className="mt-3 flex flex-wrap items-end gap-2"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="plattform-name">Name</Label>
                    <Input
                        id="plattform-name"
                        className="w-72"
                        maxLength={120}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                    />
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    disabled={form.processing || form.data.name === o.name}
                >
                    Umbenennen
                </Button>
            </form>
            <InputError message={form.errors.name} />
            <div className="mt-3 flex flex-wrap gap-2">
                {o.verifiziert ? null : (
                    <Button
                        variant="outline"
                        onClick={() =>
                            aktion(
                                'verifizieren',
                                `«${o.name}» als verifiziert markieren? Nur, wenn geprüft ist, dass die Organisation zu Recht diesen Namen trägt.`,
                                'Verifizieren',
                            )
                        }
                    >
                        Als verifiziert markieren
                    </Button>
                )}
                {o.gesperrt ? (
                    <Button
                        variant="outline"
                        onClick={() =>
                            aktion(
                                'entsperren',
                                `«${o.name}» entsperren?`,
                                'Entsperren',
                            )
                        }
                    >
                        Entsperren
                    </Button>
                ) : (
                    <Button
                        variant="destructive"
                        onClick={() =>
                            aktion(
                                'sperren',
                                `«${o.name}» sperren? Einladungen, Beitritte und die Verwaltung durch die Organisations-Admins sind dann nicht mehr möglich; Mitglieder bleiben.`,
                                'Sperren',
                            )
                        }
                    >
                        Sperren
                    </Button>
                )}
            </div>
            <InputError message={errors.organisation} />
        </Abschnitt>
    );
}
