import { AlertDialog } from '@eduksx/ui';
import { useSyncExternalStore } from 'react';

/**
 * Bestätigung als Dialog statt Browser-Fenster (#139): `await confirmAction('Frage?')` liefert true bzw. false.
 * Rückfrage aus `@eduksx/ui` (#866): Fokus zuerst auf «Abbrechen», Escape bricht ab, ein Klick daneben schliesst
 * nicht. Der Host steckt in beiden Layouts.
 */
type Request = {
    message: string;
    confirmLabel: string;
    destructive: boolean;
    resolve: (ok: boolean) => void;
};

let current: Request | null = null;
const listeners = new Set<() => void>();
const emit = () => listeners.forEach((l) => l());

export function confirmAction(
    message: string,
    options: { confirmLabel?: string; destructive?: boolean } = {},
): Promise<boolean> {
    current?.resolve(false);

    return new Promise((resolve) => {
        current = {
            message,
            confirmLabel: options.confirmLabel ?? 'Bestätigen',
            destructive: options.destructive ?? false,
            resolve,
        };
        emit();
    });
}

function close(ok: boolean) {
    current?.resolve(ok);
    current = null;
    emit();
}

export default function ConfirmHost() {
    const request = useSyncExternalStore(
        (cb) => {
            listeners.add(cb);

            return () => listeners.delete(cb);
        },
        () => current,
        () => null,
    );

    return (
        <AlertDialog
            open={request !== null}
            onOpenChange={(open) => !open && close(false)}
            title="Bitte bestätigen"
            description={request?.message}
            confirmLabel={request?.confirmLabel ?? 'Bestätigen'}
            tone={request?.destructive ? 'destructive' : 'default'}
            onConfirm={() => close(true)}
        />
    );
}
