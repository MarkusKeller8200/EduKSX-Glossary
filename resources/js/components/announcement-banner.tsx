import { usePage } from '@inertiajs/react';
import { Banner } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { useViewWidth, type ViewWidth } from '@/hooks/use-view-width';
import { cn } from '@/lib/utils';

/** Längste Wartezeit von `setTimeout` (rund 24 Tage) */
const MAX_WARTEN = 2 ** 31 - 1;

/** Text auf der Linie des Inhalts, gleich breit wie `widthClass(view, 'max-w-6xl')`; der Banner selbst füllt die Seite */
const RAND: Record<ViewWidth, string> = {
    narrow: 'px-[max(1rem,calc(50%-35rem))]!',
    mobile: 'px-[max(1rem,calc(50%-11rem))]!',
    wide: 'px-[max(1rem,calc(50%-47rem))]!',
    full: '',
};

/** Banner zur Ankündigung einer Wartung (#907). In einer offenen Seite verschwindet er zum Ende ohne Neuladen. */
export default function AnnouncementBanner() {
    const { ankuendigung } = usePage().props;
    const { view } = useViewWidth();
    const bis = ankuendigung?.bis ?? null;
    const [abgelaufen, setAbgelaufen] = useState<string | null>(null);

    useEffect(() => {
        if (bis === null) {
            return;
        }
        const warten = new Date(bis).getTime() - Date.now();
        if (warten > MAX_WARTEN) {
            return;
        }
        const timer = setTimeout(() => setAbgelaufen(bis), Math.max(0, warten));

        return () => clearTimeout(timer);
    }, [bis]);

    if (ankuendigung === null || abgelaufen === bis) {
        return null;
    }

    return (
        <Banner
            variant="info"
            aria-label="Ankündigung"
            className={cn('break-words', RAND[view])}
        >
            {ankuendigung.text}
        </Banner>
    );
}
