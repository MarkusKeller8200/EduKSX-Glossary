import { Textarea as UiTextarea } from '@eduksx/ui';
import type { TextareaProps } from '@eduksx/ui';
import { cn } from '@/lib/utils';

/** Textbereich aus `@eduksx/ui` (EDX-UI:formularfelder); wächst wie bisher mit dem Text. */
export function Textarea({ className, ...props }: TextareaProps) {
    return (
        <UiTextarea className={cn('field-sizing-content', className)} {...props} />
    );
}
