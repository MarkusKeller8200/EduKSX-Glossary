import { NativeSelect as UiNativeSelect } from '@eduksx/ui';
import type { NativeSelectProps } from '@eduksx/ui';
import { cn } from '@/lib/utils';

/**
 * Auswahlfeld des Browsers aus `@eduksx/ui` (EDX-UI:formularfelder). `className` gilt für den Rahmen, damit der Pfeil
 * bei schmalen Feldern am Feld bleibt.
 */
export function NativeSelect({ className, ...props }: NativeSelectProps) {
    return (
        <div className={cn('w-full', className)}>
            <UiNativeSelect {...props} />
        </div>
    );
}
