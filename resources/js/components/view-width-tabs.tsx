import { FullscreenButton, ViewWidthToggle } from '@eduksx/ui';
import type { ViewWidth as UiViewWidth } from '@eduksx/ui';
import type { ViewWidth } from '@/hooks/use-view-width';
import { useViewWidth } from '@/hooks/use-view-width';
import { cn } from '@/lib/utils';

/** Interne Stufe `narrow` = «Darstellungsoptimiert» (`optimized`) im Baustein. */
const TO_UI: Record<ViewWidth, UiViewWidth> = {
    narrow: 'optimized',
    wide: 'wide',
    full: 'full',
};
const FROM_UI: Record<UiViewWidth, ViewWidth> = {
    // von `@eduksx/ui` nicht mehr angeboten
    mobile: 'narrow',
    optimized: 'narrow',
    wide: 'wide',
    full: 'full',
};

/**
 * Umschalter der Ansicht (#76, #142, #144) mit den Bausteinen `ViewWidthToggle` und `FullscreenButton` aus
 * `@eduksx/ui` (EduKSX-UI DS9/DS15): Darstellungsoptimiert, Breit, Voll und Vollbild – gleiches Aussehen wie in
 * allen Modulen. Zustand weiter aus `useViewWidth`.
 */
export default function ViewWidthTabs({
    className = '',
}: {
    className?: string;
}) {
    const { view, setView } = useViewWidth();

    return (
        <div className={cn('inline-flex items-center gap-2', className)}>
            <ViewWidthToggle
                value={TO_UI[view]}
                onChange={(next) => setView(FROM_UI[next])}
            />
            <FullscreenButton />
        </div>
    );
}
