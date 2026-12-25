import { Link, router, usePage } from '@inertiajs/react';
import type { LucideIcon } from '@eduksx/ui/lucide';
import {
    Download,
    Globe,
    LogIn,
    LogOut,
    Search,
    Share,
    ShieldCheck,
    UserRound,
} from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import AppearanceToggleTab, {
    KontrastSchalter,
} from '@/components/appearance-tabs';
import { sucheOeffnen } from '@/components/site-search';
import { Button } from '@/components/ui/button';
import { can, hasAdminArea } from '@/lib/access';
import { ADMIN_NAV } from '@/lib/admin-nav';
import {
    installieren,
    installiert,
    ios,
    useInstallierbar,
} from '@/lib/install';
import { cn } from '@/lib/utils';
import { WEBSITE_NAV } from '@/lib/website-nav';

/**
 * Inhalt des Menüs für das Handy, hoch und quer (#259), im Seitenpanel von `AppHeader` aus `@eduksx/ui`: angemeldete Person mit Ab-/Anmelden, Suche, Wechsel zwischen
 * Website und Administration, die Menüpunkte (in der Administration alle mit Recht), «App installieren» (#263) und
 * das Farbschema.
 */
export default function MobileMenu({
    area,
    rolle,
}: {
    area: 'website' | 'admin';
    rolle: string;
}) {
    const { auth } = usePage().props;
    const path = usePage().url.split('?')[0];
    const admin = hasAdminArea(auth);
    const menue = useRef<HTMLElement>(null);
    // Links schliessen das Menü von selbst (`AppHeader`), Knöpfe über das Fenster, in dem sie stehen
    const zu = () => menue.current?.closest('dialog')?.close();
    // «App installieren» (#263): nicht in der installierten App
    const kann = useInstallierbar();
    const [app, setApp] = useState(false);
    const [anleitung, setAnleitung] = useState(false);
    useEffect(() => setApp(!installiert()), []);
    const appKlick = async () => {
        if (kann) {
            if (await installieren()) {
                setApp(false);
                zu();
            }
        } else {
            setAnleitung(!anleitung);
        }
    };

    const eintrag = (
        href: string,
        label: string,
        Icon: LucideIcon,
        aktiv: boolean,
    ) => (
        <Link
            key={href}
            href={href}
            aria-current={aktiv ? 'page' : undefined}
            className={cn(
                'flex items-center gap-3 rounded-md px-3 py-2 hover:bg-accent hover:text-accent-foreground',
                aktiv && 'bg-secondary font-medium text-secondary-foreground',
            )}
        >
            <Icon className="size-4 shrink-0" aria-hidden />
            {label}
        </Link>
    );

    return (
        <>
            <nav ref={menue} aria-label="Menü" className="-mx-3 text-sm">
                {/* Person mit Ab-/Anmelden */}
                <div className="flex items-center gap-2 px-1 pb-2">
                    {auth.user ? (
                        <>
                            <Link
                                href="/konto"
                                className="flex min-w-0 flex-1 items-center gap-3 rounded-md px-2 py-2 hover:bg-accent"
                                title="Mein Konto"
                            >
                                <UserRound
                                    className="size-4 shrink-0"
                                    aria-hidden
                                />
                                <span className="min-w-0">
                                    <span className="block truncate font-medium">
                                        {auth.user.name}
                                    </span>
                                    <span className="block text-xs text-muted-foreground">
                                        {rolle}
                                    </span>
                                </span>
                            </Link>
                            <Button
                                variant="outline"
                                size="icon"
                                className="size-9 shrink-0"
                                onClick={() => {
                                    zu();
                                    router.post('/abmelden');
                                }}
                                aria-label="Abmelden"
                                title="Abmelden"
                            >
                                <LogOut aria-hidden />
                            </Button>
                        </>
                    ) : (
                        <>
                            <span className="flex flex-1 items-center gap-3 px-2 py-2 text-muted-foreground">
                                <UserRound className="size-4" aria-hidden />
                                Gast
                            </span>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/anmelden">
                                    <LogIn aria-hidden /> Anmelden
                                </Link>
                            </Button>
                        </>
                    )}
                </div>

                <button
                    type="button"
                    onClick={() => {
                        zu();
                        window.setTimeout(sucheOeffnen);
                    }}
                    aria-haspopup="dialog"
                    className="flex w-full items-center gap-3 rounded-md px-3 py-2 text-left hover:bg-accent hover:text-accent-foreground"
                >
                    <Search className="size-4 shrink-0" aria-hidden />
                    Suchen
                </button>

                {/* Wechsel Website / Administration */}
                {area === 'admin'
                    ? eintrag('/', 'Website', Globe, false)
                    : admin
                      ? eintrag('/admin', 'Administration', ShieldCheck, false)
                      : null}

                <div className="my-2 border-t border-border" />

                {area === 'admin'
                    ? ADMIN_NAV.filter(
                          (i) => i.recht === null || can(auth, i.recht),
                      ).map((i) =>
                          eintrag(i.href, i.label, i.icon, path === i.href),
                      )
                    : WEBSITE_NAV.map((i) =>
                          eintrag(i.href, i.label, i.icon, path === i.href),
                      )}

                {app ? (
                    <>
                        <div className="my-2 border-t border-border" />
                        <button
                            type="button"
                            onClick={() => void appKlick()}
                            aria-expanded={kann ? undefined : anleitung}
                            className="flex w-full items-center gap-3 rounded-md px-3 py-2 text-left hover:bg-accent hover:text-accent-foreground"
                        >
                            <Download className="size-4 shrink-0" aria-hidden />
                            App installieren
                        </button>
                        {anleitung ? (
                            <p className="mx-3 mt-1 rounded-md bg-muted p-3 text-xs text-muted-foreground">
                                {ios() ? (
                                    <>
                                        In Safari{' '}
                                        <Share
                                            className="inline size-3.5 align-text-bottom"
                                            aria-label="Teilen"
                                        />{' '}
                                        antippen, dann «Zum Home-Bildschirm».
                                    </>
                                ) : (
                                    'Im Menü des Browsers «App installieren» bzw. «Zum Startbildschirm hinzufügen» wählen.'
                                )}
                            </p>
                        ) : null}
                    </>
                ) : null}
            </nav>
            <div className="flex items-center gap-2 border-t border-border pt-3">
                <AppearanceToggleTab />
                <KontrastSchalter />
            </div>
        </>
    );
}
