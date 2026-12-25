import { buttonClasses } from '@eduksx/ui';
import type { ButtonSize, ButtonVariant } from '@eduksx/ui';
import { Slot } from '@radix-ui/react-slot';
import type { ComponentProps } from 'react';

import { cn } from '@/lib/utils';

/**
 * Knopf im Aussehen von `@eduksx/ui` (#866): Farben, Grössen und Zustände kommen aus `buttonClasses`, hier steht kein
 * eigenes Aussehen mehr. Zwei Dinge kann der `Button` aus dem Paket (0.13.0) nicht, deshalb diese Hülle:
 * `asChild` (Link von Inertia im Aussehen eines Knopfs) und eigene Klassen, die eine Vorgabe ersetzen (`cn` mit
 * tailwind-merge). Ohne `type` sendet der Knopf wie bisher das Formular, in dem er steht.
 */
function Button({
    className,
    variant = 'default',
    size = 'default',
    asChild = false,
    ...props
}: ComponentProps<'button'> & {
    variant?: ButtonVariant;
    size?: ButtonSize;
    asChild?: boolean;
}) {
    const Comp = asChild ? Slot : 'button';

    return (
        <Comp
            data-slot="button"
            data-variant={variant}
            className={cn(buttonClasses({ variant, size }), className)}
            {...props}
        />
    );
}

export { Button };
