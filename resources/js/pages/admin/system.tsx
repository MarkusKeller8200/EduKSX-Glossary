import { createCoreMailClient, MailConnections } from '@eduksx/ui';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DumpPanel from '@/components/dump-panel';
import MailLogPanel, { type MailUebersicht } from '@/components/mail-log-panel';
import RestorePanel from '@/components/restore-panel';
import type { Sicherung } from '@/components/restore-panel';
import UpdatePanel, { type UpdateStand } from '@/components/update-panel';

/** Stand des Versands (#657): Umgebung oder Standard-Verbindung des Core-Bausteins */
type Mail = {
    locked: boolean;
    configured: boolean;
    versandweg: string;
    from: string;
    from_name: string;
    queue: string;
};

/** Prüfung aus Core (SystemCheck, #740) */
type Pruefung = {
    area: string;
    name: string;
    status: 'ok' | 'warning' | 'error';
    hint: string;
};

const STATUS: Record<Pruefung['status'], string> = {
    ok: 'ok',
    warning: 'Warnung',
    error: 'Fehler',
};

/** Systemseite (#40, #196): E-Mail-Versand und Konfiguration prüfen. Zugangsdaten stehen nur in der Umgebung des Servers. */
export default function System({
    mail,
    mails,
    warteschlange,
    version,
    pruefung,
    update,
    dump,
    sicherungen,
}: {
    mail: Mail;
    mails: MailUebersicht;
    warteschlange: { offen: number; fehlgeschlagen: number };
    version: string;
    pruefung: Pruefung[];
    update: UpdateStand;
    dump: { passwortPflicht: boolean; download: boolean };
    sicherungen: Sicherung[] | null;
}) {
    const { auth } = usePage().props;
    const form = useForm({ an: auth.user?.email ?? '' });
    // Verbindungen über die Endpunkte von eduksx/core (#657)
    const mailClient = useMemo(
        () => createCoreMailClient('/admin/system/mail-verbindungen'),
        [],
    );
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/system/testmail', { preserveScroll: true });
    };
    const zeilen: [string, string][] = [
        [
            'Eingestellt über',
            mail.locked
                ? 'Umgebung des Servers (MAIL_*)'
                : 'Verbindungen in der Administration (unten)',
        ],
        ['Versandweg', mail.versandweg],
        ['Absender', mail.from ? `${mail.from_name} <${mail.from}>` : '–'],
        ['Warteschlange (QUEUE_CONNECTION)', mail.queue],
        [
            'Aufträge',
            `${warteschlange.offen} offen, ${warteschlange.fehlgeschlagen} fehlgeschlagen`,
        ],
        ['Version', version],
    ];

    return (
        <>
            <Head title="System" />
            <h1 className="text-3xl font-semibold tracking-tight">System</h1>
            <p className="mt-2 text-sm">
                <a
                    href="/admin/system/sync"
                    className="text-link underline-offset-4 hover:underline"
                >
                    Entwicklungs-Sync (dev, test, prod) →
                </a>
            </p>

            <section className="mt-6">
                <h2 className="text-lg font-semibold">Konfiguration</h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Prüfung der Einstellungen dieser Installation, ohne Werte
                    von Geheimnissen. Auf dem Server auch mit{' '}
                    <code>php artisan glossary:pruefen</code>.
                </p>
                <table className="mt-3 w-full text-sm">
                    <thead className="text-left text-muted-foreground">
                        <tr>
                            <th className="py-1 pr-3 font-medium">Prüfung</th>
                            <th className="py-1 pr-3 font-medium">Ergebnis</th>
                            <th className="py-1 font-medium">Hinweis</th>
                        </tr>
                    </thead>
                    <tbody>
                        {pruefung.map((p) => (
                            <tr
                                key={`${p.area}-${p.name}`}
                                className="border-t border-border align-top"
                            >
                                <td className="py-1.5 pr-3">
                                    <span className="text-muted-foreground">
                                        {p.area}:
                                    </span>{' '}
                                    {p.name}
                                </td>
                                <td className="py-1.5 pr-3">
                                    <Badge
                                        variant={
                                            p.status === 'error'
                                                ? 'destructive'
                                                : p.status === 'warning'
                                                  ? 'outline'
                                                  : 'secondary'
                                        }
                                    >
                                        {STATUS[p.status]}
                                    </Badge>
                                </td>
                                <td className="py-1.5 text-muted-foreground">
                                    {p.hint}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <section className="mt-6">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    E-Mail-Versand
                    {mail.configured ? (
                        <Badge>eingerichtet</Badge>
                    ) : (
                        <Badge variant="secondary">nicht eingerichtet</Badge>
                    )}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Versand über Verbindungen (SMTP, Microsoft 365 oder Google
                    Workspace) unten, oder über die Umgebung des Servers
                    (MAIL_*, Anleitung in DEPLOY.md; sperrt die Verbindungen).
                    Ohne eingerichteten Versand bleibt die Selbstregistrierung
                    ausgeschaltet.
                </p>
                <dl className="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[16rem_1fr]">
                    {zeilen.map(([k, v]) => (
                        <div key={k} className="contents">
                            <dt className="text-muted-foreground">{k}</dt>
                            <dd>{v}</dd>
                        </div>
                    ))}
                </dl>

                {mail.locked ? (
                    <form onSubmit={submit} className="mt-6 grid gap-3">
                        <div className="grid gap-2">
                            <Label htmlFor="an">Testmail senden an</Label>
                            <Input
                                id="an"
                                type="email"
                                value={form.data.an}
                                onChange={(e) =>
                                    form.setData('an', e.target.value)
                                }
                                required
                            />
                            <InputError message={form.errors.an} />
                        </div>
                        <div>
                            <Button type="submit" disabled={form.processing}>
                                Testmail senden
                            </Button>
                        </div>
                    </form>
                ) : (
                    <MailConnections
                        className="mt-6"
                        title="Verbindungen"
                        client={mailClient}
                        testRecipient={auth.user?.email ?? undefined}
                        onChange={() =>
                            router.reload({ only: ['mail', 'pruefung'] })
                        }
                    />
                )}
            </section>

            <MailLogPanel mails={mails} />

            {/* Download des vollständigen Abzugs nur in der Entwicklung (#734) */}
            {dump.download ? (
                <DumpPanel passwortPflicht={dump.passwortPflicht} />
            ) : null}

            {sicherungen !== null ? (
                <RestorePanel
                    sicherungen={sicherungen}
                    passwortPflicht={dump.passwortPflicht}
                />
            ) : null}

            <UpdatePanel update={update} />
        </>
    );
}
