import { Head, Link } from '@inertiajs/react';
import DataGrid from '@/components/data-grid';
import { Badge } from '@/components/ui/badge';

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
                    <DataGrid
                        id="admin.service-accesses.summary"
                        caption={`Zugriffe je Dienst in den letzten ${tage} Tagen`}
                        rows={uebersicht.map((z, i) => ({
                            ...z,
                            id: String(i),
                        }))}
                        getRowId={(z) => z.id}
                        columns={[
                            {
                                id: 'dienst',
                                header: 'Dienst',
                                width: 260,
                                sortValue: (z) => z.dienst,
                                cell: (z) => dienstName(z.dienst),
                            },
                            {
                                id: 'organisation',
                                header: 'Organisation',
                                width: 240,
                                sortValue: (z) => z.organisation,
                                cell: (z) => z.organisation ?? 'keine Angabe',
                            },
                            {
                                id: 'zugriffe',
                                header: 'Zugriffe',
                                width: 110,
                                sortValue: (z) => z.zugriffe,
                                cell: (z) => z.zugriffe,
                            },
                            {
                                id: 'abgewiesen',
                                header: 'Abgewiesen',
                                width: 120,
                                sortValue: (z) => z.abgewiesen,
                                cell: (z) => z.abgewiesen,
                            },
                            {
                                id: 'zuletzt',
                                header: 'Zuletzt',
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
                    <DataGrid
                        id="admin.service-accesses"
                        caption="Einzelne Zugriffe"
                        rows={eintraege.map((e, i) => ({
                            ...e,
                            id: String(i),
                        }))}
                        getRowId={(e) => e.id}
                        columns={[
                            {
                                id: 'am',
                                header: 'Zeit',
                                width: 170,
                                sortValue: (e) => e.am,
                                cell: (e) => datum(e.am),
                            },
                            {
                                id: 'dienst',
                                header: 'Dienst',
                                width: 260,
                                sortValue: (e) => e.dienst,
                                cell: (e) => dienstName(e.dienst),
                            },
                            {
                                id: 'organisation',
                                header: 'Organisation',
                                width: 240,
                                sortValue: (e) => e.organisation,
                                cell: (e) => e.organisation ?? 'keine Angabe',
                            },
                            {
                                id: 'scopes',
                                header: 'Scope',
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
                                id: 'ergebnis',
                                header: 'Ergebnis',
                                width: 260,
                                sortValue: (e) => e.ergebnis,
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
