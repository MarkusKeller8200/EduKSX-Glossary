import { AppHeader } from '@eduksx/ui';
import { DevicePreview } from '@eduksx/ui/experimental';
import { Link, router, usePage } from '@inertiajs/react';
import { CircleHelp, LogIn, LogOut, UserRound } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import AppearanceToggleTab, {
    KontrastSchalter,
} from '@/components/appearance-tabs';
import ErscheinungsbildFenster, {
    ErscheinungsbildKnopf,
    erscheinungsbildOeffnen,
} from '@/components/erscheinungsbild';
import MobileMenu from '@/components/mobile-menu';
import SiteSearch from '@/components/site-search';
import { Button } from '@/components/ui/button';
import ViewWidthTabs from '@/components/view-width-tabs';
import { useViewWidth, widthClass } from '@/hooks/use-view-width';
import { hasAdminArea } from '@/lib/access';

/**
 * Kopfzeile für Website und Administration, überall gleich (#146), mit `AppHeader` aus `@eduksx/ui`
 * (EDX-UI:app-header; bleibt stehen und setzt --kopf-hoehe, #238): Titel, Wechsel Website/Administration, Ansicht,
 * Farbschema, Erscheinungsbild, angemeldete Person mit Rolle bzw. «Gast», Anmelden/Abmelden. Die Administration ergänzt darunter ihr
 * Menü (`children`). Auf dem Handy (#227, #259) eine Zeile: Flyout-Menü, Titel, Person und Ab-/Anmelde-Icon;
 * Farbschema und Wechsel stehen im Flyout-Menü.
 */
export default function SiteHeader({
    area,
    children,
}: {
    area: 'website' | 'admin';
    children?: ReactNode;
}) {
    const { auth, entwicklermodus, hilfeKapitel, identOrganisation } =
        usePage().props;
    // Hilfe zur aktuellen Seite (#671): Kapitel der Anleitung als Sprungmarke
    const hilfe = `/hilfe/anleitung${hilfeKapitel ? `#${hilfeKapitel}` : ''}`;
    const { view } = useViewWidth();
    const admin = hasAdminArea(auth);
    const rolle = auth.rolle;

    // Menü der Administration und Organisation der Sitzung (#186, OA9); die Organisation auch auf dem Handy
    const zweiteZeile =
        children || identOrganisation ? (
            <div className="grid w-full gap-2">
                {identOrganisation ? (
                    <p className="text-xs text-muted-foreground">
                        Angemeldet für{' '}
                        <span className="font-medium text-foreground">
                            {identOrganisation}
                        </span>
                    </p>
                ) : null}
                {children}
            </div>
        ) : undefined;

    return (
        <AppHeader
            product="Glossary"
            area={area === 'admin' ? 'Administration' : undefined}
            // Gerätevorschau (#922): Freigabe des Servers wie beim Entwicklermodus, auf prod nie
            brandActions={
                entwicklermodus ? <DevicePreview allowed /> : undefined
            }
            homeUrl={area === 'admin' ? '/admin' : '/'}
            linkComponent={Link}
            sticky
            widthClassName={widthClass(view, 'max-w-6xl')}
            mobileMenu={(close) => (
                <MobileMenu area={area} rolle={rolle} close={close} />
            )}
            mobileMenuFooter={(close) => (
                <div className="flex items-center gap-2">
                    <AppearanceToggleTab />
                    <KontrastSchalter />
                    <ErscheinungsbildKnopf
                        onClick={() => close(erscheinungsbildOeffnen)}
                    />
                </div>
            )}
            mobileActions={
                <>
                    <Button
                        asChild
                        variant="ghost"
                        size="icon"
                        className="size-8 shrink-0"
                    >
                        <Link
                            href={hilfe}
                            aria-label="Hilfe zu dieser Seite"
                            title="Hilfe zu dieser Seite"
                        >
                            <CircleHelp aria-hidden />
                        </Link>
                    </Button>
                    {auth.user ? (
                        <>
                            <Link
                                href="/konto"
                                className="flex min-w-0 items-center gap-1.5 rounded-md px-2 py-1 text-sm hover:bg-accent"
                                title={`Mein Konto (${rolle})`}
                            >
                                <UserRound
                                    className="size-4 shrink-0"
                                    aria-hidden
                                />
                                <span className="truncate">
                                    {auth.user.name}
                                </span>
                            </Link>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-8 shrink-0"
                                onClick={() => router.post('/abmelden')}
                                aria-label="Abmelden"
                                title="Abmelden"
                            >
                                <LogOut aria-hidden />
                            </Button>
                        </>
                    ) : (
                        <>
                            <span className="flex items-center gap-1.5 px-2 py-1 text-sm text-muted-foreground">
                                <UserRound className="size-4" aria-hidden />
                                Gast
                            </span>
                            <Button
                                asChild
                                variant="ghost"
                                size="icon"
                                className="size-8 shrink-0"
                            >
                                <Link
                                    href="/anmelden"
                                    aria-label="Anmelden"
                                    title="Anmelden"
                                >
                                    <LogIn aria-hidden />
                                </Link>
                            </Button>
                        </>
                    )}
                </>
            }
            secondRow={zweiteZeile}
        >
            {area === 'admin' ? (
                <Button asChild size="default" variant="ghost">
                    <Link href="/">Website</Link>
                </Button>
            ) : admin ? (
                <Button asChild size="default" variant="ghost">
                    <Link href="/admin">Administration</Link>
                </Button>
            ) : null}

            <ViewWidthTabs />
            <AppearanceToggleTab />
            <KontrastSchalter />
            <ErscheinungsbildKnopf />
            <ErscheinungsbildFenster />
            {/* Auch auf dem Handy geladen (Ctrl+K, Menüpunkt «Suchen»); der Knopf selbst nur hier */}
            <SiteSearch />
            <Button asChild variant="ghost" size="icon">
                <Link
                    href={hilfe}
                    aria-label="Hilfe zu dieser Seite"
                    title="Hilfe zu dieser Seite"
                >
                    <CircleHelp aria-hidden />
                </Link>
            </Button>
            {auth.user ? (
                <>
                    <Link
                        href="/konto"
                        className="flex items-center gap-1.5 rounded-md px-2 py-1 text-sm hover:bg-accent"
                        title="Mein Konto"
                    >
                        <UserRound className="size-4" aria-hidden />
                        <span>{auth.user.name}</span>
                        <span className="text-xs text-muted-foreground">
                            ({rolle})
                        </span>
                    </Link>
                    <Button
                        variant="outline"
                        size="default"

                        onClick={() => router.post('/abmelden')}
                    >
                        <LogOut aria-hidden /> Abmelden
                    </Button>
                </>
            ) : (
                <>
                    <span className="flex items-center gap-1.5 px-2 py-1 text-sm text-muted-foreground">
                        <UserRound className="size-4" aria-hidden />
                        Gast
                    </span>
                    <Button asChild variant="outline" size="default">
                        <Link href="/anmelden">
                            <LogIn aria-hidden /> Anmelden
                        </Link>
                    </Button>
                </>
            )}
        </AppHeader>
    );
}
