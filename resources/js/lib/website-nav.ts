import type { LucideIcon } from '@eduksx/ui/lucide';
import {
    BookOpenText,
    CodeXml,
    LifeBuoy,
    RotateCcwClock,
    ScanText,
} from '@eduksx/ui/lucide';

/** Menüpunkte der Website: Flyout-Menü (#259) und Sitemap (#771). */
export const WEBSITE_NAV: { href: string; label: string; icon: LucideIcon }[] =
    [
        { href: '/', label: 'Begriffe', icon: BookOpenText },
        { href: '/text-pruefen', label: 'Text prüfen', icon: ScanText },
        { href: '/hilfe', label: 'Hilfe', icon: LifeBuoy },
        { href: '/entwickler', label: 'Entwickler', icon: CodeXml },
        { href: '/versionen', label: 'Versionen', icon: RotateCcwClock },
    ];
