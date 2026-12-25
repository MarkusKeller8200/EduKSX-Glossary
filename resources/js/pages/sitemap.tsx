import { Sitemap as UiSitemap } from '@eduksx/ui';
import type { SitemapLinkComponent } from '@eduksx/ui';
import { Head, Link, usePage } from '@inertiajs/react';
import { buildSitemap } from '@/lib/sitemap';

/** Seiten der API-Beschreibung sind kein Teil der Inertia-Oberfläche. */
const Verweis: SitemapLinkComponent = ({ href, ...props }) =>
    href.startsWith('/api/') ? (
        <a href={href} {...props} />
    ) : (
        <Link href={href} {...props} />
    );

/**
 * Sitemap für Menschen (#771, EduKSX-Architektur KONZEPT-MODULVORLAGE §4.5): alle Seiten, die diese Person öffnen darf,
 * nach dem Menü geordnet, mit Suche und Filter aus `@eduksx/ui` (EDX-UI:sitemap). Keine Personendaten, keine Zahlen aus
 * dem Betrieb. Für Suchmaschinen gibt es `/sitemap.xml`.
 */
export default function Sitemap() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Sitemap" />
            <h1 className="text-3xl font-semibold tracking-tight">Sitemap</h1>
            <p className="mt-2 mb-6 max-w-prose text-muted-foreground">
                Alle Seiten, die Sie mit Ihren Rechten öffnen können. Seiten
                ohne eigenen Menüpunkt sind gekennzeichnet, mit dem Weg dorthin.
            </p>
            <UiSitemap sections={buildSitemap(auth)} linkComponent={Verweis} />
        </>
    );
}
