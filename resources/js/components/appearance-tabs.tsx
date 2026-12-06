import { ColorSchemeToggle, ContrastToggle, useContrast } from '@eduksx/ui';
import { useAppearance } from '@/hooks/use-appearance';

/**
 * Umschalter hell / dunkel / wie System mit dem Baustein `ColorSchemeToggle` aus `@eduksx/ui` (EduKSX-UI DS8/DS16):
 * gleiches Aussehen wie in allen Modulen. Zustand aus `useAppearance` (nur `localStorage`, kein Cookie).
 */
export default function AppearanceToggleTab({
    className = '',
}: {
    className?: string;
}) {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <ColorSchemeToggle
            value={appearance}
            onChange={updateAppearance}
            className={className}
        />
    );
}

/** Kontrastmodus (EduKSX-UI DS19): eigener Schalter neben hell/dunkel, gespeichert unter `eduksx:kontrast`. */
export function KontrastSchalter({ className = '' }: { className?: string }) {
    const [kontrast, setKontrast] = useContrast();

    return (
        <ContrastToggle
            value={kontrast}
            onChange={setKontrast}
            className={className}
        />
    );
}
