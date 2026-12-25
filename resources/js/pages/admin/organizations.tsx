import { Head, Link } from '@inertiajs/react';
import { Badge, DataTable } from '@eduksx/ui';
import UserAdminTabs from '@/components/user-admin-tabs';

type Organisation = {
    id: string;
    name: string;
    mitglieder: number;
    einladungen: number;
    admins: string[];
    microsoft: boolean;
    verifiziert: boolean;
    gesperrt: boolean;
    angelegt: string | null;
};

/** Organisationen in der Administration (#413): Liste neben «Benutzer»; Kennzeichen «nicht verifiziert» (RO14 SG6). */
export default function Organizations({
    organisationen,
}: {
    organisationen: Organisation[];
}) {
    return (
        <>
            <Head title="Organisationen" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Benutzer und Organisationen
            </h1>
            <UserAdminTabs aktiv="organisationen" />
            <p className="mt-4 text-sm text-muted-foreground">
                {organisationen.length} Organisationen. Verwaltet werden sie von
                ihren Organisations-Admins unter «Meine Organisation». Hier:
                umbenennen, sperren und als verifiziert markieren (im Detail).
            </p>

            {organisationen.length === 0 ? (
                <p className="mt-6 text-sm text-muted-foreground">
                    Keine Organisationen.
                </p>
            ) : (
                <div className="mt-6">
                    <DataTable<Organisation>
                        caption="Organisationen"
                        rows={organisationen}
                        resizable
                        storageKey="glossary.organisationen"
                        scroll="page"
                        // Namen der Organisations-Admins: keine Ausgabe als Datei
                        exportable={false}
                        columns={[
                            {
                                key: 'name',
                                label: 'Name',
                                width: 260,
                                pin: 'left',
                                sortValue: (o) => o.name,
                                cell: (o) => (
                                    <Link
                                        href={`/admin/organisationen/${o.id}`}
                                        className="text-link underline-offset-4 hover:underline"
                                    >
                                        {o.name}
                                    </Link>
                                ),
                            },
                            {
                                key: 'status',
                                label: 'Status',
                                width: 200,
                                sortValue: (o) =>
                                    `${o.gesperrt ? 'gesperrt, ' : ''}${o.verifiziert ? 'verifiziert' : 'nicht verifiziert'}`,
                                cell: (o) => (
                                    <span className="flex flex-wrap gap-1">
                                        {o.verifiziert ? (
                                            <Badge variant="outline">
                                                verifiziert
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                nicht verifiziert
                                            </Badge>
                                        )}
                                        {o.gesperrt ? (
                                            <Badge variant="destructive">
                                                gesperrt
                                            </Badge>
                                        ) : null}
                                    </span>
                                ),
                            },
                            {
                                key: 'mitglieder',
                                type: 'number',
                                label: 'Mitglieder',
                                width: 110,
                                sortValue: (o) => o.mitglieder,
                                cell: (o) => o.mitglieder,
                            },
                            {
                                key: 'adminNamen',
                                label: 'Organisations-Admins',
                                width: 260,
                                sortValue: (o) => o.admins.join(', '),
                                cell: (o) =>
                                    o.admins.length > 0 ? (
                                        o.admins.join(', ')
                                    ) : (
                                        <span className="text-muted-foreground">
                                            keine
                                        </span>
                                    ),
                            },
                            {
                                key: 'einladungen',
                                type: 'number',
                                label: 'Offene Einladungen',
                                width: 150,
                                sortValue: (o) => o.einladungen,
                                cell: (o) => o.einladungen,
                            },
                            {
                                key: 'microsoftKonto',
                                label: 'Microsoft',
                                width: 120,
                                sortValue: (o) =>
                                    o.microsoft ? 'verknüpft' : '',
                                cell: (o) =>
                                    o.microsoft ? (
                                        <Badge variant="outline">
                                            verknüpft
                                        </Badge>
                                    ) : null,
                            },
                            {
                                key: 'angelegt',
                                label: 'Angelegt',
                                width: 120,
                                sortValue: (o) => o.angelegt ?? '',
                                cell: (o) => o.angelegt ?? '–',
                            },
                        ]}
                    />
                </div>
            )}
        </>
    );
}
