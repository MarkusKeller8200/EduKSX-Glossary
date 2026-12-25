import { Tooltip } from '@eduksx/ui';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/**
 * Aktion als Symbol (#108): wenig Platz in Tabellen, `Tooltip` aus `@eduksx/ui` beim Zeigen bzw. Fokus und
 * `aria-label` für Bildschirmleser. Mit `href` als Link (Inertia), sonst als Knopf.
 */
export default function IconAction({
    icon: Icon,
    label,
    href,
    onClick,
    disabled,
    destructive,
}: {
    icon: LucideIcon;
    label: string;
    href?: string;
    onClick?: () => void;
    disabled?: boolean;
    destructive?: boolean;
}) {
    const cls = destructive ? 'text-destructive hover:text-destructive' : '';

    return (
        // Der Text wiederholt den Namen des Knopfs: für Bildschirmleser stumm
        <Tooltip content={label} describe={false}>
            {href && !disabled ? (
                <Button asChild variant="ghost" size="icon" className={cls}>
                    <Link href={href} aria-label={label}>
                        <Icon aria-hidden />
                    </Link>
                </Button>
            ) : (
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className={cls}
                    aria-label={label}
                    disabled={disabled}
                    onClick={onClick}
                >
                    <Icon aria-hidden />
                </Button>
            )}
        </Tooltip>
    );
}
