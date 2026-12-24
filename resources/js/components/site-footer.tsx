import { AppFooter } from '@eduksx/ui';
import type { FooterLink } from '@eduksx/ui';
import { router, usePage } from '@inertiajs/react';
import type { MouseEvent } from 'react';

import { versionLabel } from '@/components/version-label';
import { useViewWidth, widthClass } from '@/hooks/use-view-width';
import { hasAdminArea } from '@/lib/access';

/** Eigene Adressen, die keine Seite der Anwendung (Inertia) sind und normal geladen werden. */
const OHNE_INERTIA = ['/api/docs'];

/**
 * Links der Fusszeile ohne Neuladen öffnen: `AppFooter` setzt gewöhnliche Links. Neuer Tab, Zusatztasten und fremde
 * Adressen bleiben beim Browser.
 */
function ohneNeuladen(e: MouseEvent<HTMLElement>) {
    const link =
        e.target instanceof Element ? e.target.closest('a[href]') : null;
    if (
        !(link instanceof HTMLAnchorElement) ||
        e.defaultPrevented ||
        e.button !== 0 ||
        e.metaKey ||
        e.ctrlKey ||
        e.shiftKey ||
        e.altKey ||
        link.target === '_blank' ||
        link.origin !== window.location.origin ||
        OHNE_INERTIA.includes(link.pathname)
    ) {
        return;
    }
    e.preventDefault();
    router.visit(link.href);
}

/**
 * Fusszeile aus `@eduksx/ui` (#866) mit Version, Links und Signatur (CI-Manual Abschnitt 9), auf der Website (#28) und
 * in der Administration (#102). Bleibt bei langen Listen sichtbar, auf dem Handy eingeklappt (#226). Reihenfolge der
 * Pflichtlinks aus dem Paket (Hilfe, Datenschutz, Rechtliches … Quellcode, Fehler melden), dazwischen die eigenen.
 */
export default function SiteFooter({ narrow }: { narrow: string }) {
    const { appVersion, auth, links } = usePage().props;
    const { view } = useViewWidth();
    const eigene: FooterLink[] = [
        { label: 'Impressum', href: '/impressum' },
        { label: 'API', href: '/api/docs' },
        { label: 'Entwickler', href: '/entwickler' },
        { label: 'Mit KI recherchieren', href: '/mit-ki-recherchieren' },
        { label: 'Text prüfen', href: '/text-pruefen' },
        {
            label: 'Administration',
            href: hasAdminArea(auth) ? '/admin' : '/anmelden',
        },
        { label: 'Sitemap', href: '/sitemap' },
        {
            label: 'Daten CC BY 4.0',
            href: 'https://creativecommons.org/licenses/by/4.0/deed.de',
            external: true,
        },
    ];
    if (links.pages) {
        eigene.push({
            label: 'GitHub Pages',
            href: links.pages,
            external: true,
        });
    }

    return (
        // `contents`: ohne eigenen Kasten, sonst bliebe die Fusszeile nicht unten stehen
        <div className="contents" onClick={ohneNeuladen}>
            <AppFooter
                version={versionLabel(appVersion)}
                stage={appVersion.stufe ?? 'dev'}
                build={appVersion.commit ?? undefined}
                versionHref="/versionen"
                helpHref="/hilfe"
                privacyHref="/datenschutz"
                legalHref="/legals"
                sourceUrl={links.quellcode}
                issuesUrl={
                    links.githubRepo
                        ? `https://github.com/${links.githubRepo}/issues/new/choose`
                        : undefined
                }
                links={eigene}
                widthClassName={widthClass(view, narrow)}
                // über den stehenden Spalten der Tabellen (z-20); Links mindestens 24 px hoch, Stempel mindestens 12 px
                className="z-20! [&_[data-slot=stage-badge]]:text-xs [&_a]:inline-flex [&_a]:min-h-[24px] [&_a]:min-w-[24px] [&_a]:items-center"
            />
        </div>
    );
}
