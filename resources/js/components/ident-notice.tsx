import { usePage } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/**
 * Warum fehlen Rechte? (#186) Rollen aus EduKSX-Ident gelten nur nach einer Anmeldung dort. Nach einer Anmeldung mit
 * Passwort steht der Hinweis nur in «Mein Konto»; ist die Anmeldung bei EduKSX-Ident abgelaufen, auf jeder Seite.
 */
export default function IdentNotice() {
    const { identHinweis } = usePage().props;
    const { component } = usePage();
    if (
        !identHinweis ||
        (identHinweis !== 'renew' && component !== 'account/show')
    ) {
        return null;
    }

    return (
        <Alert className="mb-6" role="status">
            <AlertTitle>
                {identHinweis === 'renew'
                    ? 'Anmeldung bei EduKSX-Ident erneuern'
                    : 'Ihre Rollen kommen von EduKSX-Ident'}
            </AlertTitle>
            <AlertDescription>
                <p>
                    {identHinweis === 'renew'
                        ? 'Ihre Rollen gelten zurzeit nicht. Melden Sie sich neu an, mit dem zweiten Faktor von EduKSX-Ident.'
                        : 'Sie sind mit dem Passwort vom Glossary angemeldet und haben darum nur die Grundrechte.'}{' '}
                    {/* führt zu Ident, kein Teil der Inertia-Oberfläche */}
                    <a
                        href="/anmelden/extern/ident"
                        className="text-link underline underline-offset-4"
                    >
                        Mit EduKSX-Ident anmelden
                    </a>
                </p>
            </AlertDescription>
        </Alert>
    );
}
