import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge, DataTable } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CoreRightsNotice, {
    type CoreRights,
} from '@/components/core-rights-notice';
import IconAction from '@/components/icon-action';
import { Pencil } from '@eduksx/ui/lucide';
import UserAdminTabs from '@/components/user-admin-tabs';

type Konto = {
    id: string;
    name: string;
    community_name: string | null;
    einrichtung: string;
    email: string;
    rollen: string[];
    status: string;
    zweiter_faktor: boolean;
    organisation: { id: string; name: string; rolle: string } | null;
    letzte_anmeldung: string | null;
    angelegt: string | null;
    /** zum Löschen vorgemerkt (#626): Tag der endgültigen Löschung */
    loeschen_am: string | null;
    /** Bearbeitung eingeschränkt (#872): Datum der Überprüfung */
    ueberpruefen_am?: string | null;
    frist_abgelaufen?: boolean;
    /** ohne Person, nur auf dem Server verwaltet (#893) */
    notfallkonto?: boolean;
    ident_gemeldet: 'sperre' | 'loeschung' | null;
};

const FILTER = [
    ['aktive', 'Aktive'],
    ['alle', 'Alle'],
    ['gesperrt', 'Gesperrt'],
    ['ohne2fa', 'Ohne zweiten Faktor'],
] as const;
type Filter = (typeof FILTER)[number][0];

/** Benutzerverwaltung (#38): Liste mit Suche und Filter, Konto anlegen. */
export default function Users({
    benutzer,
    rechte_core: rechteCore,
}: {
    benutzer: Konto[];
    /** null: Die Rollen des Glossary gelten */
    rechte_core: CoreRights | null;
}) {
    // Vorgabe «Aktive»: gesperrte Konten nur auf Wunsch
    const [filter, setFilter] = useState<Filter>('aktive');
    const [neu, setNeu] = useState(false);
    const gesperrt = benutzer.filter((b) => b.status === 'blocked').length;
    const liste = benutzer.filter(
        (b) =>
            filter === 'alle' ||
            (filter === 'aktive' && b.status !== 'blocked') ||
            (filter === 'gesperrt' && b.status === 'blocked') ||
            (filter === 'ohne2fa' && !b.zweiter_faktor),
    );

    return (
        <>
            <Head title="Benutzer" />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-3xl font-semibold tracking-tight">
                        Benutzer und Organisationen
                    </h1>
                </div>
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <Link href="/admin/rollen">Rollen und Rechte</Link>
                    </Button>
                    <Button onClick={() => setNeu(!neu)}>Konto anlegen</Button>
                </div>
            </div>
            <UserAdminTabs aktiv="benutzer" />
            <p className="mt-4 text-sm text-muted-foreground">
                {benutzer.length} Konten
                {gesperrt > 0 ? `, davon ${gesperrt} gesperrt` : ''}. Rollen und
                Sperren im Detail eines Kontos; jede Änderung steht im
                Protokoll.
            </p>

            <CoreRightsNotice rechte={rechteCore} />

            {neu ? <NeuesKonto onDone={() => setNeu(false)} /> : null}

            <div className="mt-6">
                <DataTable<Konto>
                    caption="Benutzer"
                    rows={liste}
                    filtered={filter !== 'aktive'}
                    onResetFilters={() => setFilter('aktive')}
                    groupKeys={['org']}
                    groupsCollapsed
                    resizable
                    scroll="page"
                    storageKey="glossary.benutzer"
                    // Personendaten: keine Ausgabe als Datei
                    exportable={false}
                    toolbarStart={FILTER.map(([wert, text]) => (
                        <Button
                            key={wert}
                            size="sm"
                            variant={filter === wert ? 'default' : 'outline'}
                            aria-pressed={filter === wert}
                            onClick={() => setFilter(wert)}
                        >
                            {text}
                        </Button>
                    ))}
                    columns={[
                        {
                            // eigener Schlüssel, damit die Suche auch Community-Name und Einrichtung findet
                            key: 'person',
                            label: 'Name',
                            width: 220,
                            pin: 'left',
                            sortValue: (b) =>
                                `${b.name} ${b.community_name ?? ''} ${b.einrichtung}`,
                            cell: (b) => (
                                <>
                                    {b.notfallkonto ? (
                                        b.name
                                    ) : (
                                        <Link
                                            href={`/admin/benutzer/${b.id}`}
                                            className="text-link underline-offset-4 hover:underline"
                                        >
                                            {b.name}
                                        </Link>
                                    )}
                                    {b.einrichtung ? (
                                        <span className="block font-normal text-muted-foreground">
                                            {b.einrichtung}
                                        </span>
                                    ) : null}
                                </>
                            ),
                        },
                        {
                            key: 'email',
                            label: 'E-Mail',
                            width: 240,
                            sortValue: (b) => b.email,
                            cell: (b) => b.email,
                        },
                        {
                            key: 'org',
                            label: 'Organisation',
                            width: 220,
                            sortValue: (b) => b.organisation?.name ?? '',
                            cell: (b) =>
                                b.organisation ? (
                                    <>
                                        <Link
                                            href={`/admin/organisationen/${b.organisation.id}`}
                                            className="text-link underline-offset-4 hover:underline"
                                        >
                                            {b.organisation.name}
                                        </Link>
                                        <span className="block text-muted-foreground">
                                            {b.organisation.rolle}
                                        </span>
                                    </>
                                ) : (
                                    <span className="text-muted-foreground">
                                        –
                                    </span>
                                ),
                        },
                        {
                            key: 'rollenText',
                            label: rechteCore ? 'Bisherige Rollen' : 'Rollen',
                            width: 220,
                            sortValue: (b) => b.rollen.join(', '),
                            cell: (b) => (
                                <div className="flex flex-wrap gap-1">
                                    {b.rollen.length === 0 ? (
                                        <span className="text-muted-foreground">
                                            ohne Rolle
                                        </span>
                                    ) : (
                                        b.rollen.map((r) => (
                                            <Badge key={r} variant="outline">
                                                {r}
                                            </Badge>
                                        ))
                                    )}
                                </div>
                            ),
                        },
                        {
                            key: 'zustand',
                            label: 'Status',
                            width: 200,
                            sortValue: (b) =>
                                `${b.status === 'blocked' ? 'gesperrt' : 'aktiv'}${b.zweiter_faktor ? '' : ', ohne zweiten Faktor'}`,
                            cell: (b) => (
                                <div className="flex flex-wrap gap-1">
                                    {b.loeschen_am ? (
                                        <Badge variant="destructive">
                                            gelöscht, endgültig{' '}
                                            {new Date(
                                                b.loeschen_am,
                                            ).toLocaleDateString('de-CH')}
                                        </Badge>
                                    ) : b.status === 'blocked' ? (
                                        <Badge variant="secondary">
                                            gesperrt
                                        </Badge>
                                    ) : (
                                        <span>aktiv</span>
                                    )}
                                    {b.notfallkonto ? (
                                        <Badge variant="outline">
                                            nur auf dem Server verwaltet
                                        </Badge>
                                    ) : null}
                                    {b.ueberpruefen_am ? (
                                        <Badge
                                            variant={
                                                new Date(b.ueberpruefen_am) <=
                                                new Date()
                                                    ? 'destructive'
                                                    : 'secondary'
                                            }
                                        >
                                            Überprüfung{' '}
                                            {new Date(
                                                b.ueberpruefen_am,
                                            ).toLocaleDateString('de-CH')}
                                        </Badge>
                                    ) : null}
                                    {b.frist_abgelaufen ? (
                                        <Badge variant="destructive">
                                            Löschfrist abgelaufen, Löschung
                                            wartet
                                        </Badge>
                                    ) : null}
                                    {b.ident_gemeldet ? (
                                        <Badge variant="destructive">
                                            EduKSX-Ident meldet{' '}
                                            {b.ident_gemeldet === 'loeschung'
                                                ? 'Löschung'
                                                : 'Sperre'}
                                        </Badge>
                                    ) : null}
                                    {b.zweiter_faktor ? null : (
                                        <Badge variant="outline">
                                            ohne zweiten Faktor
                                        </Badge>
                                    )}
                                </div>
                            ),
                        },
                        {
                            key: 'letzte_anmeldung',
                            label: 'Letzte Anmeldung',
                            width: 150,
                            sortValue: (b) => b.letzte_anmeldung ?? '',
                            cell: (b) => b.letzte_anmeldung ?? '–',
                        },
                        {
                            key: 'angelegt',
                            label: 'Angelegt',
                            width: 120,
                            sortValue: (b) => b.angelegt ?? '',
                            cell: (b) => b.angelegt ?? '–',
                        },
                        {
                            key: 'aktionen',
                            label: 'Aktionen',
                            width: 90,
                            action: true,
                            pin: 'right',
                            cell: (b) =>
                                b.notfallkonto ? null : (
                                    <IconAction
                                        icon={Pencil}
                                        label={`${b.name}: Rollen und Konto`}
                                        href={`/admin/benutzer/${b.id}`}
                                    />
                                ),
                        },
                    ]}
                />
            </div>
        </>
    );
}

function NeuesKonto({ onDone }: { onDone: () => void }) {
    const form = useForm({
        first_name: '',
        last_name: '',
        email: '',
        password: '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/benutzer', { onSuccess: onDone });
    };

    return (
        <form
            onSubmit={submit}
            className="mt-6 grid max-w-xl gap-4 rounded-lg border border-border p-4"
        >
            <p className="text-sm text-muted-foreground">
                Neues Konto mit der Rolle Benutzer. Weitere Rollen danach im
                Detail vergeben. Das Passwort der Person mitteilen; sie kann es
                nach der Anmeldung ändern.
            </p>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid gap-2">
                    <Label htmlFor="first_name">Vorname</Label>
                    <Input
                        id="first_name"
                        value={form.data.first_name}
                        onChange={(e) =>
                            form.setData('first_name', e.target.value)
                        }
                        required
                    />
                    <InputError message={form.errors.first_name} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="last_name">Nachname</Label>
                    <Input
                        id="last_name"
                        value={form.data.last_name}
                        onChange={(e) =>
                            form.setData('last_name', e.target.value)
                        }
                        required
                    />
                    <InputError message={form.errors.last_name} />
                </div>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="email">E-Mail</Label>
                <Input
                    id="email"
                    type="email"
                    value={form.data.email}
                    onChange={(e) => form.setData('email', e.target.value)}
                    required
                />
                <InputError message={form.errors.email} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password">Passwort (mind. 15 Zeichen)</Label>
                <Input
                    id="password"
                    type="password"
                    autoComplete="new-password"
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                    required
                />
                <InputError message={form.errors.password} />
            </div>
            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    Anlegen
                </Button>
                <Button type="button" variant="outline" onClick={onDone}>
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}
