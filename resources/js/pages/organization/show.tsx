import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import HistoryPanel, { type VerlaufEintrag } from '@/components/history-panel';
import { Fragment, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { confirmAction } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';

/** Domain der Organisation (#462) */
type DomainStand = {
    aktuell: string | null;
    meine: string;
    meine_bestaetigt: boolean;
    oeffentlich: boolean;
    /** Vorschlag über die Domain eingeschaltet (Opt-in, P9 Auflage 43) */
    vorschlag: boolean;
};

type Organisation = {
    name: string;
    rolle: string;
    gesperrt: boolean;
    admin: boolean;
    /** ruhender Organisations-Admin ohne weitere Mitglieder (#186) */
    austritt_loescht: boolean;
    zwei_faktor: boolean;
    /** Zugehörigkeit nur aus der Anmeldung mit EduKSX-Ident (#186) */
    aus_ident: boolean;
    /** EduKSX-Ident führt die Organisation (#186) */
    gefuehrt: boolean;
    gegruendet: string | null;
    /** RO14 SG6: durch die Plattform verifiziert bzw. gesperrt */
    verifiziert: boolean;
    plattform_gesperrt: boolean;
    tenant: string | null;
    meine_tenants: string[];
    domain: DomainStand | null;
};

type Mitglied = {
    id: number;
    name: string;
    email: string | null;
    rolle: string;
    admin: boolean;
    gesperrt: boolean;
    ich: boolean;
    seit: string | null;
    zweiter_faktor_loeschbar: boolean;
};

type Einladung = {
    id: number;
    email: string;
    gueltig_bis: string;
    von: string | null;
};

type MeineEinladung = {
    id: number;
    organisation: string;
    organisation_id: string;
    verifiziert: boolean;
    gesperrt: boolean;
    gueltig_bis: string;
};

/** Vorschlag über die Domain der bestätigten Adresse (RO14 SG5); angefragt = Beitritt angefragt (P9 Auflage 43) */
type DomainVorschlag = {
    id: string;
    name: string;
    verifiziert: boolean;
    angefragt: boolean;
};

/** Beitrittsanfrage nach dem Vorschlag (P9 Auflage 43), nur für Organisations-Admins */
type Anfrage = {
    id: number;
    name: string;
    email: string;
    gestellt: string | null;
    gueltig_bis: string | null;
};

type Anpassung = { slug: string; titel: string; geaendert: string | null };

type Vorschlag = {
    id: string;
    nummer: number;
    art: string;
    titel: string;
    slug: string | null;
    von: string;
    begruendung: string | null;
    aenderungen: { feld: string; wert: string }[];
    eingereicht: string | null;
};

type PersoenlicheDarstellung = {
    id: string;
    von: string;
    slug: string;
    titel: string;
    werte: { feld: string; wert: string }[];
    geaendert: string | null;
};

type Props = {
    organisation: Organisation | null;
    mitglieder: Mitglied[];
    einladungen: Einladung[];
    anpassungen: Anpassung[];
    servicekonten: number;
    vorschlaege: Vorschlag[];
    darstellungen: PersoenlicheDarstellung[];
    meine_einladungen: MeineEinladung[];
    darf_gruenden: boolean;
    /** Grund, warum (noch) keine Gründung möglich ist (RO14 SG2) */
    gruenden_gesperrt: string | null;
    vorschlag: DomainVorschlag | null;
    anfragen: Anfrage[];
    /** Gründe für «Organisation melden» (RO14 SG6): Schlüssel → Bezeichnung */
    meldegruende: Record<string, string>;
    /** nur für Organisations-Admins (#417) */
    verlauf?: VerlaufEintrag[];
};

const opts = { preserveScroll: true } as const;

/** «Meine Organisation» (#148, DEC-025): gründen, einladen, Mitglieder verwalten, austreten. */
export default function OrganizationShow(props: Props) {
    const { organisation: org } = props;
    // Meldungen (flash) zeigt das Layout; Abweisungen der Regeln kommen als Fehler «organisation»
    const errors = (usePage().props.errors ?? {}) as Record<string, string>;

    return (
        <>
            <Head title="Meine Organisation" />
            <h1 className="text-3xl font-semibold tracking-tight">
                {org ? org.name : 'Meine Organisation'}
            </h1>
            {org ? (
                <p className="mt-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                    <Badge variant={org.admin ? 'default' : 'secondary'}>
                        {org.rolle}
                    </Badge>
                    {org.gesperrt ? (
                        <Badge variant="destructive">gesperrt</Badge>
                    ) : null}
                    <Verifiziert verifiziert={org.verifiziert} />
                    {org.gegruendet ? `gegründet am ${org.gegruendet}` : null}
                </p>
            ) : null}
            <p className="mt-3 max-w-prose text-sm text-muted-foreground">
                Mitglieder einer Organisation sehen die Begriffe in der
                Darstellung ihrer Organisation. Die Organisations-Admins legen
                diese auf der Seite eines Begriffs fest und geben die
                persönliche Darstellung der Mitglieder frei, die dann vorgeht.
                Öffentlich bleibt immer die gemeinsame Form.
            </p>

            <InputError className="mt-4" message={errors.organisation} />

            {org?.plattform_gesperrt ? (
                <p className="mt-6 max-w-prose rounded-lg border border-destructive/50 bg-destructive/5 p-3 text-sm">
                    Die Verwaltung der Plattform hat diese Organisation
                    gesperrt: keine Einladungen, kein Beitritt und keine
                    Verwaltung durch die Organisations-Admins. Austreten bleibt
                    möglich.
                </p>
            ) : null}

            {org === null && props.vorschlag ? (
                <Vorschlag
                    vorschlag={props.vorschlag}
                    gruende={props.meldegruende}
                />
            ) : null}

            {props.meine_einladungen.length > 0 ? (
                <MeineEinladungen
                    einladungen={props.meine_einladungen}
                    mitglied={org !== null}
                    gruende={props.meldegruende}
                />
            ) : null}

            {org === null ? (
                <Gruenden
                    darf={props.darf_gruenden}
                    gesperrt={props.gruenden_gesperrt}
                />
            ) : org.gesperrt ? (
                <Abschnitt titel="Gesperrt">
                    <p className="text-sm">
                        Ein Organisations-Admin hat Ihre Mitgliedschaft
                        gesperrt. Sie sehen die gemeinsame Darstellung.
                    </p>
                </Abschnitt>
            ) : (
                <>
                    {org.admin && !org.zwei_faktor ? (
                        <p className="mt-6 max-w-prose rounded-lg border border-border bg-muted/40 p-3 text-sm">
                            Für die Verwaltung der Organisation braucht es den
                            zweiten Faktor.{' '}
                            <Link
                                href="/konto/zwei-faktor"
                                className="text-link underline underline-offset-4"
                            >
                                Jetzt einrichten
                            </Link>
                        </p>
                    ) : null}
                    {org.gefuehrt ? (
                        <p className="mt-6 max-w-prose text-sm text-muted-foreground">
                            Diese Organisation führt EduKSX-Ident. Wer
                            dazugehört und wer sie verwaltet, bestimmt die
                            Schule dort. Die Liste zeigt nur, wer hier selbst
                            beigetreten ist.
                        </p>
                    ) : null}
                    {org.gefuehrt && props.mitglieder.length === 0 ? null : (
                        <Mitglieder
                            mitglieder={props.mitglieder}
                            admin={org.admin}
                            gefuehrt={org.gefuehrt}
                        />
                    )}
                    {org.admin ? <Anfragen anfragen={props.anfragen} /> : null}
                    {org.admin ? (
                        <Vorschlaege vorschlaege={props.vorschlaege} />
                    ) : null}
                    {org.admin ? (
                        <Freigaben darstellungen={props.darstellungen} />
                    ) : null}
                    {org.admin ? (
                        <Einladungen einladungen={props.einladungen} />
                    ) : null}
                    <Anpassungen anpassungen={props.anpassungen} />
                    {org.admin ? (
                        <Verwaltung
                            name={org.name}
                            servicekonten={props.servicekonten}
                            tenant={org.tenant}
                            meineTenants={org.meine_tenants}
                            domain={org.domain}
                        />
                    ) : null}
                    {org.aus_ident ? null : (
                        <Austreten loescht={org.austritt_loescht} />
                    )}
                </>
            )}
            {props.verlauf ? <HistoryPanel eintraege={props.verlauf} /> : null}
        </>
    );
}

function Gruenden({
    darf,
    gesperrt,
}: {
    darf: boolean;
    gesperrt: string | null;
}) {
    const form = useForm({ name: '' });
    if (darf && gesperrt) {
        return (
            <Abschnitt titel="Organisation gründen">
                <p className="text-sm text-muted-foreground">{gesperrt}</p>
            </Abschnitt>
        );
    }
    if (!darf) {
        return (
            <Abschnitt titel="Organisation gründen">
                <p className="text-sm text-muted-foreground">
                    Ihr Konto gehört keiner Organisation an. Gründen können
                    Konten mit der Rolle «Benutzer» oder höher.
                </p>
            </Abschnitt>
        );
    }
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/organisation', opts);
    };

    return (
        <Abschnitt titel="Organisation gründen">
            <p className="text-sm text-muted-foreground">
                Optional. Sie werden Organisations-Admin, können andere per
                E-Mail einladen und eine gemeinsame Darstellung der Begriffe
                festlegen. Für die Verwaltung ist der zweite Faktor Pflicht. Ein
                Konto gründet höchstens eine Organisation; sie gilt als «nicht
                verifiziert», bis die Verwaltung der Plattform sie prüft.
            </p>
            <form
                onSubmit={submit}
                className="mt-3 flex flex-wrap items-end gap-2"
            >
                <div className="grid gap-1.5">
                    <Label htmlFor="org-name">Name der Organisation</Label>
                    <Input
                        id="org-name"
                        className="w-72"
                        maxLength={120}
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                    />
                </div>
                <Button type="submit" disabled={form.processing}>
                    Gründen
                </Button>
            </form>
            <InputError message={form.errors.name} />
        </Abschnitt>
    );
}

function MeineEinladungen({
    einladungen,
    mitglied,
    gruende,
}: {
    einladungen: MeineEinladung[];
    mitglied: boolean;
    gruende: Record<string, string>;
}) {
    return (
        <Abschnitt titel="Einladungen an mich">
            {mitglied ? (
                <p className="mb-2 text-sm text-muted-foreground">
                    Ein Konto gehört höchstens einer Organisation an. Zum
                    Annehmen zuerst die bisherige verlassen.
                </p>
            ) : null}
            <ul className="grid gap-2">
                {einladungen.map((e) => (
                    <li
                        key={e.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm"
                    >
                        <span className="flex flex-wrap items-center gap-2">
                            <span>
                                Einladung von{' '}
                                <span className="font-medium">
                                    {e.organisation}
                                </span>
                            </span>
                            <Verifiziert verifiziert={e.verifiziert} />
                            {e.gesperrt ? (
                                <Badge variant="destructive">gesperrt</Badge>
                            ) : null}
                            <span className="text-muted-foreground">
                                (gültig bis {e.gueltig_bis})
                            </span>
                        </span>
                        <span className="flex flex-wrap gap-2">
                            <Melden
                                organisationId={e.organisation_id}
                                gruende={gruende}
                            />
                            <Button
                                size="sm"
                                disabled={mitglied || e.gesperrt}
                                onClick={() =>
                                    router.post(
                                        `/organisation/einladungen/${e.id}/annehmen`,
                                        {},
                                        opts,
                                    )
                                }
                            >
                                Annehmen
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        `/organisation/einladungen/${e.id}/ablehnen`,
                                        {},
                                        opts,
                                    )
                                }
                            >
                                Ablehnen
                            </Button>
                        </span>
                    </li>
                ))}
            </ul>
        </Abschnitt>
    );
}

function Mitglieder({
    mitglieder,
    admin,
    gefuehrt,
}: {
    mitglieder: Mitglied[];
    admin: boolean;
    gefuehrt: boolean;
}) {
    const aktion = async (
        m: Mitglied,
        art:
            | 'sperren'
            | 'entsperren'
            | 'admin'
            | 'mitglied'
            | 'entfernen'
            | 'zwei-faktor',
    ) => {
        if (art === 'zwei-faktor') {
            const ok = await confirmAction(
                `Zweiten Faktor von ${m.name} löschen? Nur nach geprüfter Identität (z. B. Handy verloren). Das Mitglied wird abgemeldet und erhält eine Mail.`,
                { confirmLabel: 'Zweiten Faktor löschen', destructive: true },
            );
            if (ok) {
                router.post(
                    `/organisation/mitglieder/${m.id}/zwei-faktor`,
                    {},
                    opts,
                );
            }

            return;
        }
        if (art === 'entfernen') {
            const ok = await confirmAction(
                `${m.name} aus der Organisation entfernen? Das Konto bleibt bestehen.`,
                { confirmLabel: 'Entfernen', destructive: true },
            );
            if (ok) {
                router.delete(`/organisation/mitglieder/${m.id}`, opts);
            }

            return;
        }
        if (art === 'admin' || art === 'mitglied') {
            router.put(
                `/organisation/mitglieder/${m.id}/rolle`,
                { admin: art === 'admin' },
                opts,
            );

            return;
        }
        router.post(`/organisation/mitglieder/${m.id}/${art}`, {}, opts);
    };

    return (
        <Abschnitt titel={`Mitglieder (${mitglieder.length})`}>
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="text-left text-muted-foreground">
                        <tr>
                            <th className="py-1 pr-4 font-medium">Name</th>
                            {admin ? (
                                <th className="py-1 pr-4 font-medium">
                                    E-Mail
                                </th>
                            ) : null}
                            <th className="py-1 pr-4 font-medium">Rolle</th>
                            <th className="py-1 pr-4 font-medium">seit</th>
                            {admin ? (
                                <th className="py-1 font-medium">
                                    <span className="sr-only">Aktionen</span>
                                </th>
                            ) : null}
                        </tr>
                    </thead>
                    <tbody>
                        {mitglieder.map((m) => (
                            <tr key={m.id} className="border-t border-border">
                                <td className="py-2 pr-4">
                                    {m.name}
                                    {m.ich ? (
                                        <span className="text-muted-foreground">
                                            {' '}
                                            (ich)
                                        </span>
                                    ) : null}
                                </td>
                                {admin ? (
                                    <td className="py-2 pr-4 break-all">
                                        {m.email}
                                    </td>
                                ) : null}
                                <td className="py-2 pr-4">
                                    {m.rolle}
                                    {m.gesperrt ? (
                                        <Badge
                                            variant="destructive"
                                            className="ml-2"
                                        >
                                            gesperrt
                                        </Badge>
                                    ) : null}
                                </td>
                                <td className="py-2 pr-4 whitespace-nowrap">
                                    {m.seit ?? '–'}
                                </td>
                                {admin ? (
                                    <td className="py-2">
                                        <div className="flex flex-wrap justify-end gap-1">
                                            {m.admin ? (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        aktion(m, 'mitglied')
                                                    }
                                                >
                                                    Admin entziehen
                                                </Button>
                                            ) : gefuehrt ? null : (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={m.gesperrt}
                                                    onClick={() =>
                                                        aktion(m, 'admin')
                                                    }
                                                >
                                                    Zum Admin
                                                </Button>
                                            )}
                                            {m.ich ? null : (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            aktion(
                                                                m,
                                                                m.gesperrt
                                                                    ? 'entsperren'
                                                                    : 'sperren',
                                                            )
                                                        }
                                                    >
                                                        {m.gesperrt
                                                            ? 'Entsperren'
                                                            : 'Sperren'}
                                                    </Button>
                                                    {m.zweiter_faktor_loeschbar ? (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                aktion(
                                                                    m,
                                                                    'zwei-faktor',
                                                                )
                                                            }
                                                        >
                                                            Zweiten Faktor
                                                            löschen
                                                        </Button>
                                                    ) : null}
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            aktion(
                                                                m,
                                                                'entfernen',
                                                            )
                                                        }
                                                    >
                                                        Entfernen
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </td>
                                ) : null}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Abschnitt>
    );
}

/** Vorschläge der Mitglieder (#148): erst nach Bestätigung durch einen Organisations-Admin in die Moderation. */
/** Beitrittsanfragen nach dem Vorschlag über die Domain (P9 Auflage 43): bestätigen oder ablehnen. */
function Anfragen({ anfragen }: { anfragen: Anfrage[] }) {
    if (anfragen.length === 0) {
        return null;
    }
    const entscheiden = async (a: Anfrage, bestaetigen: boolean) => {
        const ok = await confirmAction(
            bestaetigen
                ? `${a.name} (${a.email}) als Mitglied aufnehmen?`
                : `Anfrage von ${a.name} ablehnen?`,
            {
                confirmLabel: bestaetigen ? 'Bestätigen' : 'Ablehnen',
                destructive: !bestaetigen,
            },
        );
        if (ok) {
            router.post(
                `/organisation/anfragen/${a.id}/${bestaetigen ? 'bestaetigen' : 'ablehnen'}`,
                {},
                opts,
            );
        }
    };

    return (
        <Abschnitt titel={`Beitrittsanfragen (${anfragen.length})`}>
            <p className="mb-2 text-sm text-muted-foreground">
                Konten mit einer bestätigten Adresse Ihrer Domain haben den
                Beitritt angefragt. Mitglied werden sie erst nach Ihrer
                Bestätigung; ohne Entscheid verfällt eine Anfrage nach 14 Tagen.
            </p>
            <ul className="grid gap-2">
                {anfragen.map((a) => (
                    <li
                        key={a.id}
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm"
                    >
                        <span>
                            <span className="font-medium">{a.name}</span>{' '}
                            <span className="break-all text-muted-foreground">
                                {a.email}
                                {a.gueltig_bis
                                    ? ` – gültig bis ${a.gueltig_bis}`
                                    : ''}
                            </span>
                        </span>
                        <span className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                onClick={() => entscheiden(a, true)}
                            >
                                Bestätigen
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => entscheiden(a, false)}
                            >
                                Ablehnen
                            </Button>
                        </span>
                    </li>
                ))}
            </ul>
        </Abschnitt>
    );
}

function Vorschlaege({ vorschlaege }: { vorschlaege: Vorschlag[] }) {
    return (
        <Abschnitt titel={`Vorschläge zur Bestätigung (${vorschlaege.length})`}>
            <p className="text-sm text-muted-foreground">
                Vorschläge von Mitgliedern gehen erst nach Ihrer Bestätigung an
                die Redaktion. Ihre eigenen Vorschläge gehen direkt dorthin.
            </p>
            {vorschlaege.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Keine offenen Vorschläge.
                </p>
            ) : (
                <ul className="mt-3 grid gap-3">
                    {vorschlaege.map((v) => (
                        <VorschlagKarte key={v.id} v={v} />
                    ))}
                </ul>
            )}
        </Abschnitt>
    );
}

function VorschlagKarte({ v }: { v: Vorschlag }) {
    const form = useForm({ grund: '' });
    const [ablehnen, setAblehnen] = useState(false);

    return (
        <li className="rounded-lg border border-border p-3 text-sm">
            <p>
                <span className="text-muted-foreground">
                    Nr. {v.nummer} · {v.art}:
                </span>{' '}
                {v.slug ? (
                    <Link
                        href={`/begriffe/${v.slug}`}
                        className="font-medium text-link underline underline-offset-4"
                    >
                        {v.titel}
                    </Link>
                ) : (
                    <span className="font-medium">{v.titel}</span>
                )}{' '}
                <span className="text-muted-foreground">
                    – von {v.von}
                    {v.eingereicht ? `, ${v.eingereicht}` : ''}
                </span>
            </p>
            <dl className="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-[12rem_1fr]">
                {v.aenderungen.map((a) => (
                    <Fragment key={a.feld}>
                        <dt className="text-muted-foreground">{a.feld}</dt>
                        <dd className="whitespace-pre-line">{a.wert || '–'}</dd>
                    </Fragment>
                ))}
                {v.begruendung ? (
                    <>
                        <dt className="text-muted-foreground">Begründung</dt>
                        <dd className="whitespace-pre-line">{v.begruendung}</dd>
                    </>
                ) : null}
            </dl>
            <div className="mt-3 flex flex-wrap gap-2">
                <Button
                    size="sm"
                    onClick={() =>
                        router.post(
                            `/organisation/vorschlaege/${v.id}/bestaetigen`,
                            {},
                            opts,
                        )
                    }
                >
                    Bestätigen
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => setAblehnen(!ablehnen)}
                >
                    Ablehnen …
                </Button>
            </div>
            {ablehnen ? (
                <form
                    className="mt-3 grid gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(
                            `/organisation/vorschlaege/${v.id}/ablehnen`,
                            opts,
                        );
                    }}
                >
                    <Label htmlFor={`grund-${v.id}`}>
                        Begründung (sieht die einreichende Person)
                    </Label>
                    <Textarea
                        id={`grund-${v.id}`}
                        rows={2}
                        value={form.data.grund}
                        onChange={(e) => form.setData('grund', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.grund} />
                    <div>
                        <Button
                            type="submit"
                            size="sm"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Ablehnen
                        </Button>
                    </div>
                </form>
            ) : null}
        </li>
    );
}

/** Persönliche Darstellungen der Mitglieder (#148): gelten erst nach Freigabe. */
function Freigaben({
    darstellungen,
}: {
    darstellungen: PersoenlicheDarstellung[];
}) {
    return (
        <Abschnitt
            titel={`Persönliche Darstellungen zur Freigabe (${darstellungen.length})`}
        >
            <p className="text-sm text-muted-foreground">
                «Meine Darstellung» der Mitglieder gilt erst nach Ihrer
                Freigabe; jede Änderung braucht eine neue. Ablehnen entfernt die
                Anpassung. Ihre eigenen gelten sofort.
            </p>
            {darstellungen.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Keine offenen Freigaben.
                </p>
            ) : (
                <ul className="mt-3 grid gap-3">
                    {darstellungen.map((d) => (
                        <li
                            key={d.id}
                            className="rounded-lg border border-border p-3 text-sm"
                        >
                            <p>
                                <Link
                                    href={`/begriffe/${d.slug}`}
                                    className="font-medium text-link underline underline-offset-4"
                                >
                                    {d.titel}
                                </Link>{' '}
                                <span className="text-muted-foreground">
                                    – von {d.von}
                                    {d.geaendert ? `, ${d.geaendert}` : ''}
                                </span>
                            </p>
                            <dl className="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-[12rem_1fr]">
                                {d.werte.map((w) => (
                                    <Fragment key={w.feld}>
                                        <dt className="text-muted-foreground">
                                            {w.feld}
                                        </dt>
                                        <dd className="whitespace-pre-line">
                                            {w.wert}
                                        </dd>
                                    </Fragment>
                                ))}
                            </dl>
                            <div className="mt-3 flex flex-wrap gap-2">
                                <Button
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            `/organisation/darstellungen/${d.id}/freigeben`,
                                            {},
                                            opts,
                                        )
                                    }
                                >
                                    Freigeben
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={async () => {
                                        const ok = await confirmAction(
                                            `Persönliche Darstellung von ${d.von} ablehnen und entfernen?`,
                                            {
                                                confirmLabel: 'Ablehnen',
                                                destructive: true,
                                            },
                                        );
                                        if (ok) {
                                            router.post(
                                                `/organisation/darstellungen/${d.id}/ablehnen`,
                                                {},
                                                opts,
                                            );
                                        }
                                    }}
                                >
                                    Ablehnen
                                </Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Abschnitt>
    );
}

function Einladungen({ einladungen }: { einladungen: Einladung[] }) {
    const form = useForm({ adressen: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/organisation/einladungen', {
            ...opts,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <Abschnitt titel="Einladen">
            <form onSubmit={submit} className="grid gap-2">
                <Label htmlFor="adressen">E-Mail-Adressen</Label>
                <Textarea
                    id="adressen"
                    rows={3}
                    value={form.data.adressen}
                    onChange={(e) => form.setData('adressen', e.target.value)}
                    placeholder="anna@schule.ch; ben@schule.ch"
                    required
                />
                <p className="text-xs text-muted-foreground">
                    Mehrere mit «;» oder «,» trennen. Die Einladung gilt 14
                    Tage; die eingeladene Person legt mit der Adresse ein Konto
                    an oder meldet sich an und nimmt die Einladung hier an.
                </p>
                <InputError message={form.errors.adressen} />
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Einladen
                    </Button>
                </div>
            </form>
            {einladungen.length > 0 ? (
                <>
                    <h3 className="mt-6 text-sm font-semibold">
                        Offene Einladungen ({einladungen.length})
                    </h3>
                    <ul className="mt-2 grid gap-1 text-sm">
                        {einladungen.map((e) => (
                            <li
                                key={e.id}
                                className="flex flex-wrap items-center justify-between gap-2 border-t border-border py-1.5"
                            >
                                <span className="break-all">
                                    {e.email}{' '}
                                    <span className="text-muted-foreground">
                                        – bis {e.gueltig_bis}
                                        {e.von ? `, von ${e.von}` : ''}
                                    </span>
                                </span>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        router.delete(
                                            `/organisation/einladungen/${e.id}`,
                                            opts,
                                        )
                                    }
                                >
                                    Zurückziehen
                                </Button>
                            </li>
                        ))}
                    </ul>
                </>
            ) : null}
        </Abschnitt>
    );
}

function Anpassungen({ anpassungen }: { anpassungen: Anpassung[] }) {
    return (
        <Abschnitt titel={`Angepasste Begriffe (${anpassungen.length})`}>
            {anpassungen.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Noch keine. Organisations-Admins passen einen Begriff auf
                    seiner Seite unter «Darstellung der Organisation» an.
                </p>
            ) : (
                <ul className="grid gap-1 text-sm">
                    {anpassungen.map((a) => (
                        <li key={a.slug}>
                            <Link
                                href={`/begriffe/${a.slug}`}
                                className="text-link underline underline-offset-4"
                            >
                                {a.titel}
                            </Link>
                            {a.geaendert ? (
                                <span className="text-muted-foreground">
                                    {' '}
                                    – {a.geaendert}
                                </span>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
        </Abschnitt>
    );
}

function Verwaltung({
    name,
    servicekonten,
    tenant,
    meineTenants,
    domain,
}: {
    name: string;
    servicekonten: number;
    tenant: string | null;
    meineTenants: string[];
    domain: DomainStand | null;
}) {
    const tenantForm = useForm<{ tenant: string | null }>({ tenant: null });
    const setTenant = (wert: string | null) => {
        tenantForm.transform(() => ({ tenant: wert }));
        tenantForm.put('/organisation/tenant', opts);
    };
    const form = useForm({ name });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/organisation', opts);
    };
    const loeschen = async () => {
        const ok = await confirmAction(
            `Organisation «${name}» löschen? Darstellung, Einladungen und Servicekonten der Organisation werden gelöscht; die Konten der Mitglieder bleiben bestehen.`,
            { confirmLabel: 'Organisation löschen', destructive: true },
        );
        if (ok) {
            router.post('/organisation/loeschen', {}, opts);
        }
    };

    return (
        <Abschnitt titel="Verwaltung">
            <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
                <div className="grid gap-1.5">
                    <Label htmlFor="org-rename">Name</Label>
                    <Input
                        id="org-rename"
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
                    disabled={form.processing}
                >
                    Umbenennen
                </Button>
            </form>
            <InputError message={form.errors.name} />

            <h3 className="mt-6 text-sm font-semibold">Microsoft-Tenant</h3>
            <p className="mt-1 text-sm text-muted-foreground">
                Meldet sich jemand aus diesem Tenant mit Microsoft an und gehört
                noch keiner Organisation an, erhält die Person eine Einladung.
                Sie entscheidet selbst; Rechte gibt es dadurch keine. Wählbar
                ist nur ein Tenant, mit dem Sie selbst über Microsoft verknüpft
                sind.
            </p>
            <p className="mt-2 text-sm">
                {tenant ? (
                    <>
                        Aktuell: <code translate="no">{tenant}</code>{' '}
                        <Button
                            variant="outline"
                            size="sm"
                            className="ml-2"
                            disabled={tenantForm.processing}
                            onClick={() => setTenant(null)}
                        >
                            Lösen
                        </Button>
                    </>
                ) : (
                    'Kein Tenant hinterlegt.'
                )}
            </p>
            {meineTenants.filter((t) => t !== tenant).length > 0 ? (
                <div className="mt-2 flex flex-wrap gap-2">
                    {meineTenants
                        .filter((t) => t !== tenant)
                        .map((t) => (
                            <Button
                                key={t}
                                variant="outline"
                                size="sm"
                                disabled={tenantForm.processing}
                                onClick={() => setTenant(t)}
                            >
                                <span translate="no">{t}</span> übernehmen
                            </Button>
                        ))}
                </div>
            ) : !tenant ? (
                <p className="mt-1 text-xs text-muted-foreground">
                    Dazu unter «Mein Konto» ein Microsoft-Geschäfts- oder
                    Schulkonto verknüpfen.
                </p>
            ) : null}
            <InputError message={tenantForm.errors.tenant} />

            {domain ? <Domain domain={domain} /> : null}

            <h3 className="mt-6 text-sm font-semibold">API-Zugang</h3>
            <p className="mt-1 text-sm text-muted-foreground">
                Servicekonto mit Scope «glossary:terms.read» anlegen: Das Token
                liefert die Begriffe in der Darstellung dieser Organisation (
                <code>/api/v1/org/terms</code>). Bisher {servicekonten}{' '}
                Servicekonto/-konten der Organisation.
            </p>
            <Button asChild variant="outline" className="mt-2">
                <a href="/admin/servicekonten">Servicekonten verwalten</a>
            </Button>

            <h3 className="mt-6 text-sm font-semibold">Organisation löschen</h3>
            <Button variant="destructive" className="mt-2" onClick={loeschen}>
                Organisation löschen
            </Button>
        </Abschnitt>
    );
}

function Austreten({ loescht }: { loescht: boolean }) {
    const austreten = async () => {
        const ok = await confirmAction(
            loescht
                ? 'Organisation verlassen? Sie sind das einzige Mitglied, die Organisation wird damit gelöscht.'
                : 'Organisation verlassen? Sie sehen danach die gemeinsame Darstellung.',
            { confirmLabel: 'Austreten', destructive: true },
        );
        if (ok) {
            router.post('/organisation/austreten', {}, opts);
        }
    };

    return (
        <Abschnitt titel="Austreten">
            <p className="text-sm text-muted-foreground">
                {loescht
                    ? 'Ihre Aufgabe als Organisations-Admin ruht, und Sie sind das einzige Mitglied. Mit dem Austritt wird die Organisation gelöscht.'
                    : 'Der letzte Organisations-Admin kann erst austreten, wenn ein anderes Mitglied Admin ist.'}
            </p>
            <Button variant="outline" className="mt-2" onClick={austreten}>
                Organisation verlassen
            </Button>
        </Abschnitt>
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
        <section className="mt-8 max-w-4xl border-t border-border pt-6">
            <h2 className="text-lg font-semibold">{titel}</h2>
            <div className="mt-3">{children}</div>
        </section>
    );
}

/**
 * Domain der Organisation (#462): aus der eigenen bestätigten Adresse. Mit eingeschaltetem Vorschlag (Opt-in, P9
 * Auflage 43) sehen Konten mit dieser Domain die Organisation und fragen den Beitritt an; ein Organisations-Admin
 * bestätigt. Eine automatische Aufnahme gibt es nicht mehr (RO14 SG5, Entscheid 18.12.2026).
 */
function Domain({ domain }: { domain: DomainStand }) {
    const form = useForm<{ setzen: boolean }>({ setzen: true });
    const setzen = (wert: boolean) => {
        form.transform(() => ({ setzen: wert }));
        form.put('/organisation/domain', opts);
    };
    const kannSetzen =
        domain.meine_bestaetigt &&
        !domain.oeffentlich &&
        domain.meine !== domain.aktuell;
    const vorschlagForm = useForm<{ an: boolean }>({ an: false });
    const vorschlagSetzen = (wert: boolean) => {
        vorschlagForm.transform(() => ({ an: wert }));
        vorschlagForm.put('/organisation/domain/vorschlag', opts);
    };

    return (
        <>
            <h3 className="mt-6 text-sm font-semibold">Domain</h3>
            <p className="mt-1 text-sm text-muted-foreground">
                Die Domain Ihrer bestätigten E-Mail-Adresse gilt als Domain der
                Organisation (eine je Organisation). Öffentliche Mail-Anbieter
                sind ausgeschlossen. Schalten Sie den Vorschlag ein, sehen
                Konten mit einer bestätigten Adresse dieser Domain und ohne
                Organisation Ihre Organisation als Vorschlag und können den
                Beitritt anfragen; Sie erhalten dann eine Mail und bestätigen
                oder lehnen ab. Automatisch aufgenommen wird niemand.
            </p>
            <p className="mt-2 text-sm">
                {domain.aktuell ? (
                    <>
                        Aktuell: <code translate="no">@{domain.aktuell}</code>
                        <Button
                            variant="outline"
                            size="sm"
                            className="ml-2"
                            disabled={form.processing}
                            onClick={() => setzen(false)}
                        >
                            Lösen
                        </Button>
                    </>
                ) : (
                    'Keine Domain hinterlegt.'
                )}
            </p>
            {kannSetzen ? (
                <Button
                    variant="outline"
                    size="sm"
                    className="mt-2"
                    disabled={form.processing}
                    onClick={() => setzen(true)}
                >
                    <span translate="no">@{domain.meine}</span>&nbsp;übernehmen
                </Button>
            ) : !domain.aktuell ? (
                <p className="mt-1 text-xs text-muted-foreground">
                    {domain.oeffentlich
                        ? 'Ihre Adresse gehört zu einem öffentlichen Mail-Anbieter – dafür ist keine Domain möglich.'
                        : 'Dazu zuerst die eigene E-Mail-Adresse bestätigen.'}
                </p>
            ) : null}
            {domain.aktuell ? (
                <p className="mt-2 text-sm">
                    Vorschlag über die Domain:{' '}
                    {domain.vorschlag ? 'eingeschaltet' : 'ausgeschaltet'}
                    <Button
                        variant="outline"
                        size="sm"
                        className="ml-2"
                        disabled={vorschlagForm.processing}
                        onClick={() => vorschlagSetzen(!domain.vorschlag)}
                    >
                        {domain.vorschlag ? 'Ausschalten' : 'Einschalten'}
                    </Button>
                </p>
            ) : null}
            <InputError
                message={(form.errors as Record<string, string>).domain}
            />
        </>
    );
}

/** Kennzeichen «nicht verifiziert» (RO14 SG6): Den Namen hat die gründende Person frei gewählt. */
function Verifiziert({ verifiziert }: { verifiziert: boolean }) {
    return verifiziert ? (
        <Badge variant="outline">verifiziert</Badge>
    ) : (
        <Badge
            variant="outline"
            title="Den Namen hat die gründende Person frei gewählt; die Plattform hat ihn nicht geprüft."
        >
            nicht verifiziert
        </Badge>
    );
}

/** Vorschlag über die Domain der eigenen bestätigten Adresse (RO14 SG5): Beitritt anfragen oder melden. */
function Vorschlag({
    vorschlag,
    gruende,
}: {
    vorschlag: DomainVorschlag;
    gruende: Record<string, string>;
}) {
    const beitreten = async () => {
        const ok = await confirmAction(
            `Beitritt zur Organisation «${vorschlag.name}» anfragen? Ihre Organisations-Admins sehen dann Ihren Namen und Ihre E-Mail-Adresse, erhalten eine Mail und entscheiden. Erst nach ihrer Bestätigung sind Sie Mitglied; ohne Entscheid verfällt die Anfrage nach 14 Tagen.`,
            { confirmLabel: 'Anfragen' },
        );
        if (ok) {
            router.post(`/organisation/vorschlag/${vorschlag.id}`, {}, opts);
        }
    };

    return (
        <Abschnitt titel="Vorschlag">
            <p className="flex flex-wrap items-center gap-2 text-sm">
                <span>
                    Ihre Adresse gehört zur Domain der Organisation{' '}
                    <span className="font-medium">{vorschlag.name}</span> –
                    Beitritt anfragen?
                </span>
                <Verifiziert verifiziert={vorschlag.verifiziert} />
            </p>
            {!vorschlag.verifiziert ? (
                <p className="mt-1 max-w-prose text-xs text-muted-foreground">
                    Den Namen hat die gründende Person frei gewählt; die
                    Plattform hat nicht geprüft, ob die Organisation zu einer
                    Schule oder Behörde gehört.
                </p>
            ) : null}
            {vorschlag.angefragt ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Anfrage gestellt – ein Organisations-Admin entscheidet.
                </p>
            ) : null}
            <div className="mt-3 flex flex-wrap gap-2">
                <Button
                    size="sm"
                    onClick={beitreten}
                    disabled={vorschlag.angefragt}
                >
                    Beitritt anfragen
                </Button>
                <Melden organisationId={vorschlag.id} gruende={gruende} />
            </div>
        </Abschnitt>
    );
}

/** Organisation melden (RO14 SG6): kurzer Grund zur Auswahl; die meldende Person bleibt in der Mail ungenannt. */
function Melden({
    organisationId,
    gruende,
}: {
    organisationId: string;
    gruende: Record<string, string>;
}) {
    const [offen, setOffen] = useState(false);
    const form = useForm({ grund: '' });
    if (!offen) {
        return (
            <Button size="sm" variant="ghost" onClick={() => setOffen(true)}>
                Organisation melden
            </Button>
        );
    }
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/organisation/${organisationId}/melden`, {
            ...opts,
            onSuccess: () => setOffen(false),
        });
    };
    const id = `melden-${organisationId}`;

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
            <div className="grid gap-1.5">
                <Label htmlFor={id}>Grund</Label>
                <NativeSelect
                    id={id}
                    value={form.data.grund}
                    onChange={(e) => form.setData('grund', e.target.value)}
                    required
                >
                    <option value="">Bitte wählen …</option>
                    {Object.entries(gruende).map(([schluessel, text]) => (
                        <option key={schluessel} value={schluessel}>
                            {text}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={form.processing || form.data.grund === ''}
            >
                Melden
            </Button>
            <Button
                type="button"
                size="sm"
                variant="ghost"
                onClick={() => setOffen(false)}
            >
                Abbrechen
            </Button>
            <InputError message={form.errors.grund} />
            <p className="basis-full text-xs text-muted-foreground">
                Die Verwaltung der Plattform sieht, wer gemeldet hat; die
                Organisation erfährt es nicht.
            </p>
        </form>
    );
}
