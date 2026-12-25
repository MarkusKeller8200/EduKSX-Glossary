import { AppFooter } from '@eduksx/ui';
import { Link, usePage } from '@inertiajs/react';

import { versionLabel } from '@/components/version-label';
import { useViewWidth, widthClass } from '@/hooks/use-view-width';
import { hasAdminArea } from '@/lib/access';

/**
 * Fusszeile aus `@eduksx/ui` (EduKSX-UI GUIDELINE §4.1, Entscheid 24.12.2026 «Glossary-Stil, kompakt»): Version,
 * Pflichtlinks in fester Reihenfolge und Signatur, auf dem Handy eingeklappt. Ko-fi fehlt, weil es dafür im Glossary
 * keine Einstellung gibt.
 */
export default function SiteFooter({ narrow }: { narrow: string }) {
    const { appVersion, auth, links } = usePage().props;
    const { view } = useViewWidth();

    return (
        <AppFooter
            version={versionLabel(appVersion)}
            stage={appVersion.stufe ?? 'dev'}
            build={appVersion.commit ?? undefined}
            versionHref="/versionen"
            helpHref="/hilfe"
            privacyHref="/datenschutz"
            legalHref="/legals"
            imprintHref="/impressum"
            apiHref="/api/docs"
            developerHref="/entwickler"
            aiHref="/mit-ki-recherchieren"
            links={[
                { label: 'Text prüfen', href: '/text-pruefen' },
                {
                    label: 'Administration',
                    href: hasAdminArea(auth) ? '/admin' : '/anmelden',
                },
                { label: 'Sitemap', href: '/sitemap' },
            ]}
            dataLicense="Daten CC BY 4.0"
            dataLicenseUrl="https://creativecommons.org/licenses/by/4.0/deed.de"
            pagesUrl={links.pages ?? undefined}
            sourceUrl={links.quellcode}
            issuesUrl={
                links.githubRepo
                    ? `https://github.com/${links.githubRepo}/issues/new/choose`
                    : undefined
            }
            linkComponent={Link}
            widthClassName={widthClass(view, narrow)}
        />
    );
}
