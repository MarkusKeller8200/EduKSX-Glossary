import type { ReactNode } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/**
 * Hinweis, wenn die Rechte aus dem Rollenmodell des Core kommen (#682): Die Rollen des Glossary sind dann nur Anzeige,
 * vergeben wird auf den Seiten «Rechte». Ohne Pfad nichts anzeigen.
 */
export default function CoreRightsNotice({
    pfad,
    children,
}: {
    pfad: string | null;
    children?: ReactNode;
}) {
    if (pfad === null) {
        return null;
    }

    return (
        <Alert className="mt-4" role="status">
            <AlertTitle>Rechte werden unter «Rechte» vergeben</AlertTitle>
            <AlertDescription>
                <p>
                    Diese Rollen sind nur noch Anzeige. Rechte ausser den
                    Grundrechten vergeben und bestätigen Sie auf den Seiten{' '}
                    {/* Seiten aus dem Core, kein Teil der Inertia-Oberfläche */}
                    <a
                        href={pfad}
                        className="text-link underline underline-offset-4"
                    >
                        «Rechte»
                    </a>
                    .
                </p>
                {children ? <p>{children}</p> : null}
            </AlertDescription>
        </Alert>
    );
}
