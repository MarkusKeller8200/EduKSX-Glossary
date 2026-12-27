import { Head, Link, usePage } from '@inertiajs/react';
import { Card, CardContent, CardHeader, Metric, PageHeader } from '@eduksx/ui';
import { BookOpenText, Globe, Landmark, Tags } from '@eduksx/ui/lucide';
import { Button } from '@/components/ui/button';
import { VersionStamp, versionLabel } from '@/components/version-label';
import { can } from '@/lib/access';

/** Übersicht mit den vom Server freigegebenen Kennzahlen. */
type Stats = {
    terms: number;
    published: number;
    categories: number;
    sources: number;
    release: number | null;
};

export default function Dashboard({
    admins,
    stats,
    update,
    anfragen,
}: {
    admins: number;
    stats: Stats;
    /** neue Version verfügbar (#176), nur mit Recht «system» */
    update: { latest: string; kind: string | null; url: string | null } | null;
    /** offene Bewerbungen als Moderator/in (#460) */
    anfragen: number;
}) {
    const { appVersion, auth } = usePage().props;

    return (
        <>
            <Head title="Administration" />
            <PageHeader
                className="[&_h1]:text-3xl [&_h1]:font-semibold"
                title={<>Willkommen, {auth.user?.name}</>}
                description="Administration · EduKSX-Glossary"
            />
            {update ? (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-info/30 bg-info-soft px-3 py-2 text-sm text-info"
                >
                    Neue Version {update.latest} verfügbar
                    {update.kind === 'patch'
                        ? ' (Korrektur)'
                        : update.kind === 'minor'
                          ? ' (neue Funktionen)'
                          : update.kind === 'major'
                            ? ' (Hauptversion)'
                            : ''}
                    .{' '}
                    <Link
                        href="/admin/system"
                        className="underline underline-offset-4"
                    >
                        Zu den Updates
                    </Link>
                </p>
            ) : null}
            {anfragen > 0 ? (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-info/30 bg-info-soft px-3 py-2 text-sm text-info"
                >
                    {anfragen === 1
                        ? '1 offene Bewerbung als Moderator/in.'
                        : `${anfragen} offene Bewerbungen als Moderator/in.`}{' '}
                    <Link
                        href="/admin/anfragen"
                        className="underline underline-offset-4"
                    >
                        Zu den Anfragen
                    </Link>
                </p>
            ) : null}
            <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Metric
                    label="Begriffe"
                    symbol={
                        <BookOpenText className="size-10 text-value-ci-violet-foreground" />
                    }
                    value={stats.terms}
                    tone="violet"
                    href={
                        can(auth, 'edit-terms') ? '/admin/begriffe' : undefined
                    }
                />
                <Metric
                    label="Veröffentlicht"
                    symbol={
                        <Globe className="size-10 text-value-teal-foreground" />
                    }
                    value={stats.published}
                    tone="teal"
                    href="/"
                />
                <Metric
                    label="Kategorien"
                    symbol={
                        <Tags className="size-10 text-value-ci-blue-foreground" />
                    }
                    value={stats.categories}
                    tone="blue"
                />
                {/* Grau statt Orange: wirkt dunkel sonst wie eine Warnung */}
                <Metric
                    label="Herkünfte"
                    symbol={
                        <Landmark className="size-10 text-value-slate-foreground" />
                    }
                    value={stats.sources}
                    className="border-value-slate-border! bg-value-slate-soft!"
                />
            </div>
            <div className="mt-6 grid gap-4 sm:grid-cols-3">
                <Card>
                    <CardHeader title="Version" />
                    <CardContent className="flex items-center gap-2">
                        {versionLabel(appVersion)}
                        <VersionStamp appVersion={appVersion} />
                        {appVersion.commit ? (
                            <span className="text-sm text-muted-foreground">
                                {appVersion.commit}
                            </span>
                        ) : null}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader title="Admin-Konten" />
                    <CardContent>{admins}</CardContent>
                </Card>
                <Card>
                    <CardHeader title="Datenstand" />
                    <CardContent>{stats.release ?? '–'}</CardContent>
                </Card>
            </div>
            <div className="mt-6 flex flex-wrap gap-3">
                {can(auth, 'import') ? (
                    <Button asChild>
                        <Link href="/admin/import">Excel-Import</Link>
                    </Button>
                ) : null}
                {can(auth, 'edit-terms') ? (
                    <Button asChild variant="outline">
                        <Link href="/admin/begriffe">Begriffe anzeigen</Link>
                    </Button>
                ) : null}
                {can(auth, 'export') && can(auth, 'edit-terms') ? (
                    <Button asChild variant="outline">
                        <a href="/admin/export">Excel-Export</a>
                    </Button>
                ) : null}
            </div>
        </>
    );
}
