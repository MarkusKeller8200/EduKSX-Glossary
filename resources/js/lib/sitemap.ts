import { can, hasAdminArea } from '@/lib/access';
import { ADMIN_NAV } from '@/lib/admin-nav';
import { WEBSITE_NAV } from '@/lib/website-nav';
import type { SharedData } from '@/types';

/**
 * Sitemap (#771, EduKSX-Architektur KONZEPT-MODULVORLAGE §4.5, S1–S7): entsteht aus denselben Menüdaten wie die Menüs
 * (`WEBSITE_NAV`, `ADMIN_NAV`). Von Hand gepflegt sind nur die Seiten ohne eigenen Menüpunkt, hier. Neue Seite? Hier
 * eintragen, sonst scheitert tests/Feature/SitemapTest.php. Knoten und Abschnitte haben dieselbe Form wie beim Baustein
 * `EDX-UI:sitemap`, der sie anzeigt.
 */

type Auth = SharedData['auth'];

/** Wie man hinkommt: Menüpunkt, Link auf einer Seite, Ablauf, Link aus einer Mail */
export type SitemapReach = 'menu' | 'link' | 'flow' | 'mail';

type SitemapPage = {
    /** Adresse wie in routes/web.php, mit Platzhaltern */
    path: string;
    label: string;
    reach: Exclude<SitemapReach, 'menu'>;
    /** Weg dorthin */
    via: string;
    /** strengeres bzw. eigenes Recht (wie auf der Route) */
    recht?: string;
};

export type SitemapNode = {
    id: string;
    label: string;
    /** Link; fehlt bei Adressen mit Platzhalter und bei Seiten aus Abläufen und Mails */
    href?: string;
    path: string;
    reach: SitemapReach;
    via?: string;
    children: SitemapNode[];
};

export type SitemapSection = {
    id: string;
    label: string;
    nodes: SitemapNode[];
};

/** Seiten ohne eigenen Menüpunkt, je Adresse des Menüpunkts, unter dem sie liegen */
const UNTERSEITEN: Record<string, SitemapPage[]> = {
    '/': [
        {
            path: '/begriffe/{slug}',
            label: 'Begriff',
            reach: 'link',
            via: 'Begriffe › Begriff',
        },
    ],
    '/hilfe': [
        {
            path: '/hilfe/anleitung',
            label: 'Anleitung',
            reach: 'link',
            via: 'Hilfe › Anleitung oder Fragezeichen oben',
        },
    ],
    '/entwickler': [
        {
            path: '/api/docs',
            label: 'Beschreibung der API',
            reach: 'link',
            via: 'Fusszeile › API',
        },
        {
            path: '/api/swagger',
            label: 'API ausprobieren (Swagger)',
            reach: 'link',
            via: 'Entwickler › Swagger',
        },
    ],
    '/konto': [
        {
            path: '/konto/zwei-faktor',
            label: 'Zweiter Faktor',
            reach: 'link',
            via: 'Mein Konto › Zweiter Faktor',
        },
        {
            path: '/datenschutz/kenntnisnahme',
            label: 'Kenntnisnahme der Datenschutzerklärung',
            reach: 'flow',
            via: 'nach der Anmeldung, wenn die Erklärung neu ist',
        },
        {
            path: '/konto/loeschen/bestaetigen/{user}/{hash}',
            label: 'Löschen des Kontos bestätigen',
            reach: 'mail',
            via: 'Link aus der Mail zur Kontolöschung',
        },
    ],
    '/vorschlaege': [
        {
            path: '/vorschlaege/neu',
            label: 'Begriff vorschlagen',
            reach: 'link',
            via: 'Meine Vorschläge › Begriff vorschlagen',
            recht: 'propose',
        },
        {
            path: '/vorschlaege/{proposal}',
            label: 'Eigener Vorschlag',
            reach: 'link',
            via: 'Meine Vorschläge › Vorschlag',
        },
    ],
    '/admin/begriffe': [
        {
            path: '/admin/begriffe/neu',
            label: 'Neuer Begriff',
            reach: 'link',
            via: 'Begriffe › Neuer Begriff',
        },
        {
            path: '/admin/begriffe/{term}',
            label: 'Begriff (Redaktion)',
            reach: 'link',
            via: 'Begriffe › Begriff',
        },
        {
            path: '/admin/begriffe/{term}/bearbeiten',
            label: 'Begriff bearbeiten',
            reach: 'link',
            via: 'Begriff › Bearbeiten',
        },
        {
            path: '/admin/begriffe/{term}/vergleich',
            label: 'Zwei Revisionen vergleichen',
            reach: 'link',
            via: 'Begriff › Verlauf › Vergleichen',
        },
    ],
    '/admin/vorschlaege': [
        {
            path: '/admin/vorschlaege/sammeln',
            label: 'Vorschläge gesammelt prüfen',
            reach: 'link',
            via: 'Vorschläge › Gesammelt prüfen',
        },
        {
            path: '/admin/vorschlaege/{proposal}',
            label: 'Vorschlag prüfen',
            reach: 'link',
            via: 'Vorschläge › Vorschlag',
        },
    ],
    '/admin/doppelte': [
        {
            path: '/admin/doppelte/zusammenfuehren',
            label: 'Doppelte zusammenführen',
            reach: 'flow',
            via: 'Doppelte › Zusammenführen',
        },
    ],
    '/admin/benutzer': [
        {
            path: '/admin/benutzer/{user}',
            label: 'Benutzer (Detail)',
            reach: 'link',
            via: 'Benutzer › Person',
        },
        {
            path: '/admin/organisationen',
            label: 'Organisationen',
            reach: 'link',
            via: 'Benutzer › Reiter Organisationen',
        },
        {
            path: '/admin/organisationen/{organization}',
            label: 'Organisation (Detail)',
            reach: 'link',
            via: 'Organisationen › Organisation',
        },
        {
            path: '/admin/anfragen',
            label: 'Anfragen für eine Rolle',
            reach: 'link',
            via: 'Benutzer › Reiter Anfragen',
        },
        {
            path: '/admin/rollen',
            label: 'Rollen und Rechte',
            reach: 'link',
            via: 'Benutzer › Rollen und Rechte',
        },
    ],
    '/admin/servicekonten': [
        {
            path: '/admin/servicekonten/dienste',
            label: 'Zugriffe von Diensten',
            reach: 'link',
            via: 'Servicekonten › Zugriffe von Diensten mit EduKSX-Ident ansehen',
        },
        {
            path: '/admin/servicekonten/{account}',
            label: 'Servicekonto (Detail)',
            reach: 'link',
            via: 'Servicekonten › Servicekonto',
        },
    ],
    '/admin/system': [
        {
            path: '/admin/system/sync',
            label: 'Sync zwischen Umgebungen',
            reach: 'link',
            via: 'System › Entwicklungs-Sync',
        },
        {
            path: '/admin/system/sync/gegenstellen/{peer}',
            label: 'Vergleich mit einer Gegenstelle',
            reach: 'link',
            via: 'Sync › Gegenstelle',
        },
    ],
};

/** Öffentliche Seiten der Fusszeile ohne Menüpunkt */
const INFORMATION: SitemapPage[] = [
    {
        path: '/mit-ki-recherchieren',
        label: 'Mit KI recherchieren',
        reach: 'link',
        via: 'Fusszeile',
    },
    {
        path: '/datenschutz',
        label: 'Datenschutz',
        reach: 'link',
        via: 'Fusszeile',
    },
    { path: '/legals', label: 'Rechtliches', reach: 'link', via: 'Fusszeile' },
    { path: '/impressum', label: 'Impressum', reach: 'link', via: 'Fusszeile' },
    { path: '/sitemap', label: 'Sitemap', reach: 'link', via: 'Fusszeile' },
];

/** Nur für Gäste (angemeldet leiten diese Seiten weiter) */
const ANMELDUNG: SitemapPage[] = [
    {
        path: '/anmelden',
        label: 'Anmelden',
        reach: 'link',
        via: 'Kopfzeile › Anmelden',
    },
    {
        path: '/anmelden/code',
        label: 'Code des zweiten Faktors',
        reach: 'flow',
        via: 'nach E-Mail und Passwort',
    },
    {
        path: '/registrieren',
        label: 'Registrieren',
        reach: 'flow',
        via: 'Anmelden › Registrieren, wenn die Registrierung offen ist',
    },
    {
        path: '/passwort-vergessen',
        label: 'Passwort vergessen',
        reach: 'flow',
        via: 'Anmelden › Passwort vergessen',
    },
    {
        path: '/passwort-zuruecksetzen/{token}',
        label: 'Neues Passwort setzen',
        reach: 'mail',
        via: 'Link aus der Mail',
    },
    {
        path: '/zwei-faktor-zuruecksetzen/{user}/{hash}',
        label: 'Zweiten Faktor zurücksetzen',
        reach: 'mail',
        via: 'Link aus der Mail',
    },
    {
        path: '/konto/zweiter-faktor/{token}',
        label: 'Neuen zweiten Faktor einrichten',
        reach: 'mail',
        via: 'Link aus der Mail, nachdem die Benutzerverwaltung ihn zurückgesetzt hat',
    },
    {
        path: '/konto/zweiter-faktor',
        label: 'Zweiter Faktor eingerichtet',
        reach: 'flow',
        via: 'nach dem Einrichten über den Link',
    },
];

function seite(page: SitemapPage): SitemapNode {
    const link = page.reach === 'link' && !page.path.includes('{');

    return {
        id: page.path,
        label: page.label,
        href: link ? page.path : undefined,
        path: page.path,
        reach: page.reach,
        via: page.via,
        children: [],
    };
}

function menuepunkt(
    item: { href: string; label: string },
    auth: Auth,
): SitemapNode {
    return {
        id: item.href,
        label: item.label,
        href: item.href,
        path: item.href,
        reach: 'menu',
        children: (UNTERSEITEN[item.href] ?? [])
            .filter((p) => p.recht === undefined || can(auth, p.recht))
            .map(seite),
    };
}

/** Abschnitte der Sitemap für diese Person: nur Seiten, die sie mit ihren Rechten öffnen darf (S3). */
export function buildSitemap(auth: Auth): SitemapSection[] {
    const sections: SitemapSection[] = [
        {
            id: 'website',
            label: 'Website',
            nodes: WEBSITE_NAV.map((item) => menuepunkt(item, auth)),
        },
        {
            id: 'information',
            label: 'Information und Rechtliches',
            nodes: INFORMATION.map(seite),
        },
    ];
    if (auth.user === null) {
        sections.push({
            id: 'anmeldung',
            label: 'Anmeldung',
            nodes: ANMELDUNG.map(seite),
        });

        return sections;
    }
    sections.push({
        id: 'konto',
        label: 'Mein Bereich',
        nodes: [
            menuepunkt({ href: '/konto', label: 'Mein Konto' }, auth),
            {
                ...menuepunkt(
                    { href: '/vorschlaege', label: 'Meine Vorschläge' },
                    auth,
                ),
                reach: 'link',
                via: 'Mein Konto › Meine Vorschläge',
            },
            {
                ...menuepunkt(
                    { href: '/organisation', label: 'Meine Organisation' },
                    auth,
                ),
                reach: 'link',
                via: 'Mein Konto › Meine Organisation',
            },
        ],
    });
    if (hasAdminArea(auth)) {
        sections.push({
            id: 'administration',
            label: 'Administration',
            // «Entwickler» steht im Menü der Administration und schon unter «Website»
            nodes: ADMIN_NAV.filter(
                (item) =>
                    item.href.startsWith('/admin') &&
                    (item.recht === null || can(auth, item.recht)),
            ).map((item) => menuepunkt(item, auth)),
        });
    }

    return sections;
}
