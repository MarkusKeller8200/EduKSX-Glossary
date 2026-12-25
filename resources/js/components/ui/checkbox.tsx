import { Checkbox as UiCheckbox } from '@eduksx/ui';
import type { CheckboxProps as UiCheckboxProps } from '@eduksx/ui';
import type { ReactNode } from 'react';

type CheckboxProps = Omit<
    UiCheckboxProps,
    'label' | 'onChange' | 'aria-label'
> & {
    onCheckedChange: (checked: boolean) => void;
} & (
        | { label: ReactNode; 'aria-label'?: never }
        | { label?: never; 'aria-label': string }
    );

/**
 * Kontrollkästchen aus `@eduksx/ui` (EDX-UI:formularfelder). In Tabellen steht die Beschriftung nur für
 * Bildschirmleser: dort `aria-label` statt `label`.
 */
export function Checkbox({
    label,
    'aria-label': ariaLabel,
    onCheckedChange,
    ...props
}: CheckboxProps) {
    return (
        <UiCheckbox
            label={label ?? <span className="sr-only">{ariaLabel}</span>}
            onChange={(e) => onCheckedChange(e.target.checked)}
            {...props}
        />
    );
}
