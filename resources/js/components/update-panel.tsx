import PersonAusgeblendet from '@/components/person-ausgeblendet';
import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { confirmAction } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@eduksx/ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type UpdateStand = {
    // Hinweis auf neue Versionen aus Core (#740)
    enabled: boolean;
    installed: string;
    latest: string | null;
    newer: boolean;
    kind: 'patch' | 'minor' | 'major' | null;
    url: string | null;
    dienst: boolean;
    stand: { status?: string; meldung?: string; gemeldet?: string } | null;
    auftrag: {
        ziel?: string;
        angefordert_von?: string | null;
        am?: string;
    } | null;
    protokoll: {
        ergebnis: string;
        von: string;
        nach: string;
        start: string;
        ende: string;
        meldung: string;
        angefordert_von: string | null;
    }[];
    schluessel: boolean;
};

const ART: Record<string, string> = {
    patch: 'Korrektur',
    minor: 'neue Funktionen',
    major: 'Hauptversion',
};

const datum = (iso: string) =>
    iso ? new Date(iso).toLocaleString('de-CH') : '';

/** Updates (#176, #177): installierte und neueste Version, Auftrag an den Update-Dienst, Protokoll. */
export default function UpdatePanel({ update: u }: { update: UpdateStand }) {
    const form = useForm({ ziel: u.latest ?? '', schluessel: '' });
    const submit = async (e: FormEvent) => {
        e.preventDefault();
        const ok = await confirmAction(
            `Auf ${u.latest ?? ''} aktualisieren? Vor dem Neustart wird die Datenbank gesichert; die Website ist kurz nicht erreichbar. Schlägt die Prüfung fehl, springt der Dienst automatisch auf den bisherigen Stand zurück.`,
            { confirmLabel: 'Aktualisieren' },
        );
        if (ok) {
            form.post('/admin/system/update', { preserveScroll: true });
        }
    };

    return (
        <section className="mt-8 max-w-3xl">
            <h2 className="flex items-center gap-2 text-lg font-semibold">
                Updates
                {u.newer ? (
                    <Badge>
                        Neue Version {u.latest}
                        {u.kind ? ` (${ART[u.kind]})` : ''}
                    </Badge>
                ) : null}
            </h2>
            <dl className="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[16rem_1fr]">
                <dt className="text-muted-foreground">Installiert</dt>
                <dd>{u.installed}</dd>
                <dt className="text-muted-foreground">Neueste Version</dt>
                <dd>
                    {!u.enabled
                        ? 'Prüfung aus (Opt-in mit EDUKSX_UPDATE_CHECK=true, Einstellungen)'
                        : (u.latest ?? 'unbekannt (nicht erreichbar)')}
                    {u.url ? (
                        <>
                            {' '}
                            –{' '}
                            <a
                                href={u.url}
                                className="text-link underline underline-offset-4"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                Änderungen
                            </a>
                        </>
                    ) : null}
                </dd>
                <dt className="text-muted-foreground">Update-Dienst</dt>
                <dd>
                    {u.dienst
                        ? `aktiv – ${u.stand?.meldung ?? ''}`
                        : 'nicht eingerichtet (Anleitung «Selbst hosten»)'}
                </dd>
                {u.auftrag ? (
                    <>
                        <dt className="text-muted-foreground">
                            Offener Auftrag
                        </dt>
                        <dd>
                            {u.auftrag.ziel} –{' '}
                            {u.auftrag.angefordert_von ?? (
                                <PersonAusgeblendet />
                            )}
                            , {datum(u.auftrag.am ?? '')}
                        </dd>
                    </>
                ) : null}
            </dl>

            {u.dienst && u.newer && !u.auftrag ? (
                <form onSubmit={submit} className="mt-4 grid max-w-md gap-3">
                    {u.schluessel ? (
                        <div className="grid gap-2">
                            <Label htmlFor="schluessel">Update-Schlüssel</Label>
                            <Input
                                id="schluessel"
                                type="password"
                                autoComplete="off"
                                value={form.data.schluessel}
                                onChange={(e) =>
                                    form.setData('schluessel', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.schluessel} />
                        </div>
                    ) : null}
                    <InputError message={form.errors.ziel} />
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            Jetzt auf {u.latest} aktualisieren
                        </Button>
                    </div>
                </form>
            ) : null}

            {u.protokoll.length > 0 ? (
                <table className="mt-4 w-full text-sm">
                    <thead className="text-left text-muted-foreground">
                        <tr>
                            <th className="py-1 pr-3 font-medium">Ende</th>
                            <th className="py-1 pr-3 font-medium">Ergebnis</th>
                            <th className="py-1 pr-3 font-medium">Nach</th>
                            <th className="py-1 font-medium">Von wem</th>
                        </tr>
                    </thead>
                    <tbody>
                        {u.protokoll.map((p) => (
                            <tr
                                key={p.start + p.nach}
                                className="border-t border-border align-top"
                                title={p.meldung}
                            >
                                <td className="py-1.5 pr-3">{datum(p.ende)}</td>
                                <td className="py-1.5 pr-3">{p.ergebnis}</td>
                                <td className="py-1.5 pr-3">
                                    {p.nach.split(':').pop()}
                                </td>
                                <td className="py-1.5">
                                    {p.angefordert_von ?? (
                                        <PersonAusgeblendet />
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            ) : null}
        </section>
    );
}
