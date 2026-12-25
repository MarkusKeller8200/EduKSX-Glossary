import { Head, Link } from '@inertiajs/react';
import { DataTable } from '@eduksx/ui';
import IconAction from '@/components/icon-action';
import { Pencil } from '@eduksx/ui/lucide';

type Zeile = {
    id: string;
    titel: string;
    gruende: string[];
    aeltestes: string | null;
};

/** Quellenprüfung (#69): Begriffe zur jährlichen Wiedervorlage. */
export default function SourceCheck({
    begriffe,
    monate,
}: {
    begriffe: Zeile[];
    monate: number;
}) {
    return (
        <>
            <Head title="Prüfung" />
            <h1 className="text-3xl font-semibold tracking-tight">
                Prüfung der Quellen
            </h1>
            <p className="mt-2 text-sm text-muted-foreground">
                {begriffe.length === 1
                    ? '1 Begriff'
                    : `${begriffe.length} Begriffe`}{' '}
                zur Wiedervorlage: Herkunft nie oder vor mehr als {monate}{' '}
                Monaten geprüft, Status «zu prüfen», ohne Herkunft oder mit
                offizieller Form ohne amtlichen Beleg. Prüfdatum und Belegstatus
                je Herkunft auf der Seite des Begriffs eintragen.
            </p>
            {begriffe.length === 0 ? (
                <p className="mt-6 text-sm text-muted-foreground">
                    Alles geprüft.
                </p>
            ) : (
                <div className="mt-6">
                    <DataTable<Zeile>
                        resizable
                        storageKey="glossary.quellenpruefung"
                        scroll="page"
                        exportable={false}
                        caption="Begriffe zur Wiedervorlage"
                        rows={begriffe}
                        columns={[
                            {
                                key: 'titel',
                                label: 'Begriff',
                                width: 260,
                                pin: 'left',

                                sortValue: (b) => b.titel,
                                cell: (b) => (
                                    <Link
                                        href={`/admin/begriffe/${b.id}#herkunft`}
                                        translate="no"
                                        className="whitespace-normal text-link underline-offset-4 hover:underline"
                                    >
                                        {b.titel || '(ohne Bezeichnung)'}
                                    </Link>
                                ),
                            },
                            {
                                key: 'gruende',
                                label: 'Gründe',
                                width: 420,
                                sortValue: (b) => b.gruende.length,
                                cell: (b) => (
                                    <ul className="list-disc py-1 pl-4 whitespace-normal">
                                        {b.gruende.map((g) => (
                                            <li key={g}>{g}</li>
                                        ))}
                                    </ul>
                                ),
                            },
                            {
                                key: 'aeltestes',
                                label: 'Ältestes Prüfdatum',
                                width: 160,
                                sortValue: (b) => b.aeltestes ?? '',
                                cell: (b) =>
                                    b.aeltestes
                                        ? new Date(
                                              b.aeltestes,
                                          ).toLocaleDateString('de-CH')
                                        : 'nie',
                            },
                            {
                                key: 'aktionen',
                                label: 'Aktionen',
                                action: true,
                                pin: 'right',
                                cell: (b) => (
                                    <IconAction
                                        icon={Pencil}
                                        label={`${b.titel || 'Begriff'}: Herkunft prüfen`}
                                        href={`/admin/begriffe/${b.id}#herkunft`}
                                    />
                                ),
                            },
                        ]}
                    />
                </div>
            )}
        </>
    );
}
