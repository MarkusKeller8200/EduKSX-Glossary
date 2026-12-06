import { ColorSchemeToggle } from '@eduksx/ui';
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
