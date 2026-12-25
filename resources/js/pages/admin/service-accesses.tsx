import { Head, Link } from '@inertiajs/react';
import { Badge, DataTable } from '@eduksx/ui';

type Zeile = {
    dienst: string | null;
    organisation: string | null;
    zugriffe: number;
    abgewiesen: number;
    zuletzt: string;
};

type Eintrag = {
    am: string;
    dienst: string | null;
    organisation: string | null;
    scopes: string[];
    ergebnis: string;
    grund: string | null;
};

const datum = (iso: string) =>
    new Date(iso).toLocaleString('de-CH', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

const dienstName = (dienst: string | null) => dienst ?? 'nicht erkannt';

/** Zugriffe der Dienste mit Zugriffstoken von EduKSX-Ident (#852). */
export default function ServiceAccesses({
    alle,
    uebersicht,
    eintraege,
    tage,
    hoechstens,
}: {
    alle: boolean;
    uebersicht: Zeile[];
    eintraege: Eintrag[];
    tage: number;
    hoechstens: number;
}) {
    return (
        <>
            <Head title="Zugriffe von Diensten" />
            <p className="text-sm">
                <Link
                    href="/admin/servicekonten"
                    className="text-link underline-offset-4 hover:underline"
                >
                    ← Servicekonten
                </Link>
            </p>
            <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                Zugriffe von Diensten
            </h1>
            <p className="mt-2 max-w-prose text-sm text-muted-foreground">
                Dienste, die sich mit EduKSX-Ident ausweisen, lesen die Begriffe
                in der Darstellung ihrer Organisation. Verwaltet werden sie in
                EduKSX-Ident; dort steht auch, wozu ein Dienst gehört. Hier
                steht seine Kennung.{' '}
                {alle
                    ? 'Sie sehen die Zugriffe aller Organisationen.'
                    : 'Sie sehen nur die Zugriffe auf Ihre Organisation.'}{' '}
                Nur zur Sicherheit und Nachvollziehbarkeit, nicht zur Kontrolle
                von Personen.
            </p>

            <h2 className="mt-8 text-lg font-semibold">
                Übersicht der letzten {tage} Tage
            </h2>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                Gleiche Abweisungen zählen innert fünf Minuten nur einmal.
            </p>
            {uebersicht.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    In den letzten {tage} Tagen hat kein Dienst zugegriffen.
                </p>
            ) : (
                <div className="mt-2">
                    <DataTable
                        resizable
                        storageKey="glossary.dienste.uebersicht"
                        scroll="page"
                        exportable={false}
                        caption={`Zugriffe je Dienst in den letzten ${tage} Tagen`}
                        rows={uebersicht.map((z, i) => ({
                            ...z,
                            id: String(i),
                        }))}
                        columns={[
                            {
                                key: 'dienstName',
                                label: 'Dienst',
                                width: 260,
                                sortValue: (z) => dienstName(z.dienst),
                                cell: (z) => dienstName(z.dienst),
                            },
                            {
                                key: 'organisationName',
                                label: 'Organisation',
                                width: 240,
                                sortValue: (z) =>
                                    z.organisation ?? 'keine Angabe',
                                cell: (z) => z.organisation ?? 'keine Angabe',
                            },
                            {
                                key: 'zugriffe',
                                type: 'number',
                                label: 'Zugriffe',
                                width: 110,
                                sortValue: (z) => z.zugriffe,
                                cell: (z) => z.zugriffe,
                            },
                            {
                                key: 'abgewiesen',
                                type: 'number',
                                label: 'Abgewiesen',
                                width: 120,
                                sortValue: (z) => z.abgewiesen,
                                cell: (z) => z.abgewiesen,
                            },
                            {
                                key: 'zuletzt',
                                label: 'Zuletzt',
                                width: 170,
                                sortValue: (z) => z.zuletzt,
                                cell: (z) => datum(z.zuletzt),
                            },
                        ]}
                    />
                </div>
            )}

            <h2 className="mt-8 text-lg font-semibold">Einzelne Zugriffe</h2>
            <p className="mt-1 max-w-prose text-sm text-muted-foreground">
                Höchstens die letzten {hoechstens}. Einträge werden nach der
                Aufbewahrungsfrist gelöscht.
            </p>
            {eintraege.length === 0 ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Noch keine Zugriffe.
                </p>
            ) : (
                <div className="mt-2">
                    <DataTable
                        resizable
                        storageKey="glossary.dienste.zugriffe"
                        scroll="page"
                        exportable={false}
                        caption="Einzelne Zugriffe"
                        rows={eintraege.map((e, i) => ({
                            ...e,
                            id: String(i),
                        }))}
                        columns={[
                            {
                                key: 'am',
                                label: 'Zeit',
                                width: 170,
                                sortValue: (e) => e.am,
                                cell: (e) => datum(e.am),
                            },
                            {
                                key: 'dienstName',
                                label: 'Dienst',
                                width: 260,
                                sortValue: (e) => dienstName(e.dienst),
                                cell: (e) => dienstName(e.dienst),
                            },
                            {
                                key: 'organisationName',
                                label: 'Organisation',
                                width: 240,
                                sortValue: (e) =>
                                    e.organisation ?? 'keine Angabe',
                                cell: (e) => e.organisation ?? 'keine Angabe',
                            },
                            {
                                key: 'scopes',
                                label: 'Scope',
                                width: 190,
                                sortValue: (e) => e.scopes.join(', '),
                                cell: (e) =>
                                    e.scopes.length ? (
                                        <code>{e.scopes.join(', ')}</code>
                                    ) : (
                                        '–'
                                    ),
                            },
                            {
                                key: 'ergebnisText',
                                label: 'Ergebnis',
                                width: 260,
                                sortValue: (e) =>
                                    e.ergebnis === 'ok'
                                        ? 'zugelassen'
                                        : `abgewiesen${e.grund ? `: ${e.grund}` : ''}`,
                                cell: (e) =>
                                    e.ergebnis === 'ok' ? (
                                        'zugelassen'
                                    ) : (
                                        <Badge variant="outline">
                                            abgewiesen
                                            {e.grund ? `: ${e.grund}` : ''}
                                        </Badge>
                                    ),
                            },
                        ]}
                    />
                </div>
            )}
        </>
    );
}
