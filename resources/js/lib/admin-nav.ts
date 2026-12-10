import type { LucideIcon } from '@eduksx/ui/lucide';
import {
    ChartColumn,
    BookOpen,
    CodeXml,
    ClipboardCheck,
    Copy,
    FileUp,
    Flag,
    KeyRound,
    LayoutDashboard,
    RefreshCw,
    MessageSquarePlus,
    SearchX,
    Server,
    Settings,
    Sparkles,
    Tags,
    Trash,
    Users,
} from '@eduksx/ui/lucide';

/** Menü der Administration (#36, #90); Einträge nur mit dem nötigen Recht. Icons für das Flyout-Menü (#259). */
export const ADMIN_NAV: {
    href: string;
    label: string;
    recht: string | null;
    icon: LucideIcon;
}[] = [
    { href: '/admin', label: 'Übersicht', recht: null, icon: LayoutDashboard },
    {
        href: '/admin/begriffe',
        label: 'Begriffe',
        recht: 'edit-terms',
        icon: BookOpen,
    },
    {
        href: '/admin/vorschlaege',
        label: 'Vorschläge',
        recht: 'moderate',
        icon: MessageSquarePlus,
    },
    {
        href: '/admin/doppelte',
        label: 'Doppelte',
        recht: 'edit-terms',
        icon: Copy,
    },
    {
        href: '/admin/einsammeln',
        label: 'Einsammeln',
        recht: 'edit-terms',
        icon: Sparkles,
    },
    {
        href: '/admin/abgleich',
        label: 'Abgleich',
        recht: 'edit-terms',
        icon: RefreshCw,
    },
    {
        href: '/admin/kandidaten',
        label: 'Kandidaten',
        recht: 'edit-terms',
        icon: Flag,
    },
    {
        href: '/admin/statistik',
        label: 'Statistik',
        recht: 'edit-terms',
        icon: ChartColumn,
    },
    {
        href: '/admin/suchen-ohne-treffer',
        label: 'Ohne Treffer',
        recht: 'edit-terms',
        icon: SearchX,
    },
    {
        href: '/admin/pruefung',
        label: 'Prüfung',
        recht: 'edit-terms',
        icon: ClipboardCheck,
    },
    { href: '/admin/listen', label: 'Listen', recht: 'lists', icon: Tags },
    {
        href: '/admin/import',
        label: 'Excel-Import',
        recht: 'import',
        icon: FileUp,
    },
    {
        href: '/admin/benutzer',
        label: 'Benutzer',
        recht: 'manage-users',
        icon: Users,
    },
    {
        href: '/admin/servicekonten',
        label: 'Servicekonten',
        recht: 'service-tokens',
        icon: KeyRound,
    },
    {
        href: '/admin/einstellungen',
        label: 'Einstellungen',
        recht: 'settings',
        icon: Settings,
    },
    {
        href: '/admin/papierkorb',
        label: 'Papierkorb',
        recht: 'system',
        icon: Trash,
    },
    { href: '/admin/system', label: 'System', recht: 'system', icon: Server },
    // öffentliche Seite «Für Entwickler» (API, Einbindung, Datenmodell), für alle in der Administration (Chat 14.11.2026)
    { href: '/entwickler', label: 'Entwickler', recht: null, icon: CodeXml },
];
