import {
    APPEARANCE_COMMAND,
    COMMAND_PALETTE_EVENT,
    CommandPalette,
    IconButton,
    useCommandPaletteShortcut,
} from '@eduksx/ui';
import type { CommandItem } from '@eduksx/ui';
import {
    DEVELOPER_MODE_EVENT,
    DeveloperMode,
    developerModeCommands,
} from '@eduksx/ui/experimental';
import { BookOpenText, FileText, Search } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';
import { createPortal } from 'react-dom';

import { ADMIN_NAV } from '@/lib/admin-nav';
import { begriffZiele, seitenZiele } from '@/lib/site-search';
import type { IndexEintrag, SuchZiel } from '@/lib/site-search';
import { WEBSITE_NAV } from '@/lib/website-nav';

const ICONS = new Map<string, LucideIcon>(
    [...ADMIN_NAV, ...WEBSITE_NAV].map((i) => [i.href, i.icon]),
);

/** Adressen, die keine Seite der Anwendung (Inertia) sind */
const OHNE_INERTIA = ['/api/docs', '/api/swagger'];

function befehl({ href, pfad, ...ziel }: SuchZiel): CommandItem {
    const Icon = pfad ? (ICONS.get(pfad) ?? FileText) : BookOpenText;

    return {
        ...ziel,
        icon: <Icon />,
        onSelect: () =>
            OHNE_INERTIA.includes(href)
                ? window.location.assign(href)
                : router.visit(href),
    };
}

/** Suche öffnen, z. B. aus dem Menü auf dem Handy */
export function sucheOeffnen() {
    window.dispatchEvent(new Event(COMMAND_PALETTE_EVENT));
}

/** Entwicklermodus ein- oder ausschalten (#884), für den Menüpunkt; wirkt nur mit Freigabe des Servers */
export function entwicklermodusUmschalten() {
    window.dispatchEvent(new Event(DEVELOPER_MODE_EVENT));
}

/**
 * Suche und Befehle aus `@eduksx/ui` (#866): Lupe in der Kopfzeile, `Ctrl/⌘ K` oder `/`. Findet veröffentlichte
 * Begriffe und die Seiten der Sitemap. Die Begriffe lädt sie erst beim ersten Öffnen, aus demselben Index wie die
 * Browser-Erweiterung. Die Eingabe bleibt im Browser. Einmal je Seite einsetzen.
 */
export default function SiteSearch({ className }: { className?: string }) {
    const { auth, entwicklermodus } = usePage().props;
    const [offen, setOffen] = useState(false);
    const [index, setIndex] = useState<IndexEintrag[] | null>(null);
    const [fehler, setFehler] = useState(false);
    const [eingabe, setEingabe] = useState('');

    const oeffne = useCallback(() => {
        setOffen(true);
        setEingabe('');
        if (index !== null) {
            return;
        }
        setFehler(false);
        fetch('/api/v1/index?client=website', {
            headers: { Accept: 'application/json' },
        })
            .then(async (res) => {
                if (!res.ok) {
                    throw new Error(String(res.status));
                }
                setIndex(
                    ((await res.json()) as { terms: IndexEintrag[] }).terms,
                );
            })
            .catch(() => setFehler(true));
    }, [index]);
    useCommandPaletteShortcut(oeffne);

    const items = useMemo(
        () => [
            ...[
                ...begriffZiele(index ?? [], eingabe),
                ...seitenZiele(auth),
            ].map(befehl),
            APPEARANCE_COMMAND,
            ...developerModeCommands(entwicklermodus),
        ],
        [index, auth, eingabe, entwicklermodus],
    );

    return (
        <>
            <IconButton
                label="Suchen (Ctrl/⌘ K)"
                icon={<Search />}
                variant="ghost"
                tooltipSide="bottom"
                aria-haspopup="dialog"
                aria-keyshortcuts="Control+K Meta+K /"
                className={className}
                onClick={oeffne}
            />
            {/* am Ende der Seite: Auf dem Handy ist die Zeile mit der Lupe ausgeblendet */}
            {createPortal(
                // Eingabe mitlesen, um die Treffer zu ordnen (das Fenster gibt sie nicht weiter)
                <div
                    className="contents"
                    onInput={(e) => {
                        if (e.target instanceof HTMLInputElement) {
                            setEingabe(e.target.value);
                        }
                    }}
                >
                    <CommandPalette
                        open={offen}
                        onOpenChange={setOffen}
                        items={items}
                        placeholder="Begriff oder Seite suchen …"
                        emptyText={
                            fehler
                                ? 'Die Begriffe konnten nicht geladen werden. Schliessen Sie die Suche und öffnen Sie sie noch einmal.'
                                : index === null
                                  ? 'Begriffe werden geladen …'
                                  : 'Nichts gefunden.'
                        }
                    />
                </div>,
                document.body,
            )}
            {/* Entwicklermodus (#884): Bausteine der Seite zeigen, nur mit Freigabe des Servers */}
            <DeveloperMode allowed={entwicklermodus} />
        </>
    );
}
