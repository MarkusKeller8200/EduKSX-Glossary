import { Head, Link, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { buildSitemap, REACH_LABELS } from '@/lib/sitemap';
import type { SitemapNode } from '@/lib/sitemap';

/**
 * Sitemap für Menschen (#771, EduKSX-Architektur KONZEPT-MODULVORLAGE §4.5): alle Seiten, die diese Person öffnen darf,
 * nach dem Menü geordnet. Keine Personendaten, keine Zahlen aus dem Betrieb. Für Suchmaschinen gibt es `/sitemap.xml`.
 */
export default function Sitemap() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Sitemap" />
            <h1 className="text-3xl font-semibold tracking-tight">Sitemap</h1>
            <p className="mt-2 max-w-prose text-muted-foreground">
                Alle Seiten, die Sie mit Ihren Rechten öffnen können. Seiten
                ohne eigenen Menüpunkt sind gekennzeichnet, mit dem Weg dorthin.
            </p>
            {buildSitemap(auth).map((section) => (
                <section
                    key={section.id}
                    aria-labelledby={`sitemap-${section.id}`}
                    className="mt-8"
                >
                    <h2
                        id={`sitemap-${section.id}`}
                        className="text-lg font-semibold"
                    >
                        {section.label}
                    </h2>
                    <Baum nodes={section.nodes} />
                </section>
            ))}
        </>
    );
}

function Baum({ nodes }: { nodes: SitemapNode[] }) {
    return (
        <ul className="mt-2 space-y-2 border-l border-border pl-4">
            {nodes.map((node) => (
                <li key={node.id}>
                    <Seite node={node} />
                    {node.children.length > 0 ? (
                        <Baum nodes={node.children} />
                    ) : null}
                </li>
            ))}
        </ul>
    );
}

function Seite({ node }: { node: SitemapNode }) {
    // Seiten der API-Beschreibung sind kein Teil der Inertia-Oberfläche
    const Verweis = node.path.startsWith('/api/') ? 'a' : Link;

    return (
        <>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                {node.href ? (
                    <Verweis
                        href={node.href}
                        className="text-link underline underline-offset-4"
                    >
                        {node.label}
                    </Verweis>
                ) : (
                    <span>{node.label}</span>
                )}
                {node.reach === 'menu' ? null : (
                    <Badge variant="outline">
                        ohne Menüpunkt · {REACH_LABELS[node.reach]}
                    </Badge>
                )}
                <code
                    translate="no"
                    className="text-xs break-all text-muted-foreground"
                >
                    {node.path}
                </code>
            </div>
            {node.via ? (
                <p className="text-sm text-muted-foreground">Weg: {node.via}</p>
            ) : null}
        </>
    );
}
