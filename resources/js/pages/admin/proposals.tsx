import { Head, Link } from '@inertiajs/react';
import { DataTable } from '@eduksx/ui';
import { ColorBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { proposalStatusClass } from '@/lib/proposals';
import IconAction from '@/components/icon-action';
import { Eye } from '@eduksx/ui/lucide';

type Vorschlag = {
    id: string;
    nummer: number;
    art: string;
    titel: string;
    felder: string[];
    von: string;
    status: string;
    status_label: string;
    eingereicht: string | null;
};

/** Moderation (#113): offene Vorschläge zuerst, auf Wunsch alle. */
export default function Proposals({
    vorschlaege,
    filter,
}: {
    vorschlaege: Vorschlag[];
    filter: 'offen' | 'alle';
}) {
    return (
        <>
            <Head title="Vorschläge" />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <h1 className="text-3xl font-semibold tracking-tight">
                    Vorschläge
                </h1>
                <div className="flex gap-2">
                    <Button asChild>
                        <Link href="/admin/vorschlaege/sammeln">
                            Gesammelt prüfen
                        </Link>
                    </Button>
                    <Button asChild variant="outline">
                        <Link
                            href={
                                filter === 'offen'
                                    ? '/admin/vorschlaege?status=alle'
                                    : '/admin/vorschlaege'
                            }
                        >
                            {filter === 'offen'
                                ? 'Alle anzeigen'
                                : 'Nur offene'}
                        </Link>
                    </Button>
                </div>
            </div>
            <p className="mt-2 max-w-prose text-sm text-muted-foreground">
                Annehmen erzeugt eine neue Revision als Entwurf; veröffentlicht
                wird getrennt. Felder, die sich seit dem Einreichen geändert
                haben, sind als Konflikt markiert.
            </p>
            {vorschlaege.length === 0 ? (
                <p className="mt-6 text-sm text-muted-foreground">
                    Keine {filter === 'offen' ? 'offenen ' : ''}Vorschläge.
                </p>
            ) : (
                <div className="mt-6">
                    <DataTable<Vorschlag>
                        resizable
                        storageKey="glossary.vorschlaege"
                        scroll="page"
                        // Namen der Einreichenden: keine Ausgabe als Datei
                        exportable={false}
                        caption="Vorschläge"
                        rows={vorschlaege}
                        columns={[
                            {
                                key: 'nummer',
                                type: 'number',
                                label: 'Nr.',
                                width: 70,
                                pin: 'left',
                                sortValue: (v) => v.nummer,
                                cell: (v) => (
                                    <Link
                                        href={`/admin/vorschlaege/${v.id}`}
                                        className="font-medium text-link underline-offset-4 hover:underline"
                                    >
                                        {v.nummer}
                                    </Link>
                                ),
                            },
                            {
                                key: 'titel',
                                card: 'title',
                                label: 'Begriff',
                                width: 240,

                                sortValue: (v) => v.titel,
                                cell: (v) => (
                                    <>
                                        <span className="block text-xs text-muted-foreground">
                                            {v.art}
                                        </span>
                                        <span
                                            translate="no"
                                            className="block whitespace-normal"
                                        >
                                            {v.titel || '–'}
                                        </span>
                                    </>
                                ),
                            },
                            {
                                key: 'felder',
                                label: 'Felder',
                                width: 200,
                                sortValue: (v) => v.felder.join(', '),
                                cell: (v) => (
                                    <span className="whitespace-normal">
                                        {v.felder.join(', ')}
                                    </span>
                                ),
                            },
                            {
                                key: 'von',
                                label: 'Von',
                                width: 160,
                                sortValue: (v) => v.von,
                                cell: (v) => v.von,
                            },
                            {
                                key: 'eingereicht',
                                label: 'Eingereicht',
                                width: 120,
                                sortValue: (v) => v.eingereicht ?? '',
                                cell: (v) =>
                                    v.eingereicht
                                        ? new Date(
                                              v.eingereicht,
                                          ).toLocaleDateString('de-CH')
                                        : '–',
                            },
                            {
                                key: 'status_label',
                                label: 'Status',
                                width: 130,
                                sortValue: (v) => v.status_label,
                                cell: (v) => (
                                    <ColorBadge
                                        className={proposalStatusClass(
                                            v.status,
                                        )}
                                    >
                                        {v.status_label}
                                    </ColorBadge>
                                ),
                            },
                            {
                                key: 'aktionen',
                                label: 'Aktionen',
                                action: true,
                                pin: 'right',
                                cell: (v) => (
                                    <IconAction
                                        icon={Eye}
                                        label={`Vorschlag Nr. ${v.nummer} prüfen`}
                                        href={`/admin/vorschlaege/${v.id}`}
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
