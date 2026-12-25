import type { ComponentProps } from 'react';

import { cn } from '@/lib/utils';

/**
 * Label in einer Farbe aus der Palette (`lib/colors.ts`), in Form und Grösse wie `Badge` aus `@eduksx/ui` (#866). Die
 * Farbe kommt immer über `className`. Der `ValueBadge` aus dem Paket (0.13.0) kennt weder die CI-Farben noch die
 * Statusfarben und nimmt kein `title` an, deshalb bleibt dieser Baustein. Labels ohne eigene Farbe nehmen `Badge` aus
 * dem Paket.
 */
function ColorBadge({ className, ...props }: ComponentProps<'span'>) {
    return (
        <span
            data-slot="badge"
            className={cn(
                'inline-flex w-fit shrink-0 items-center gap-1 rounded-md border border-border px-2 py-0.5 text-xs font-medium whitespace-nowrap [&_svg]:size-3',
                className,
            )}
            {...props}
        />
    );
}

export { ColorBadge };
