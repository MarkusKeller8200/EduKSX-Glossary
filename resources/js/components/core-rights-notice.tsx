import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

export type CoreRights = {
    /** Seite «Rechte», die das eigene Konto öffnen kann; null ohne eine solche */
    pfad: string | null;
    /** Rollen kommen auch aus EduKSX-Ident */
    ident: boolean;
};

/**
 * Hinweis, wenn die Rechte aus dem Rollenmodell des Core kommen (#682): Die Rollen des Glossary sind dann nur Anzeige.
 * Einen Link gibt es nur zu einer Seite, die das eigene Konto öffnen kann. Ohne Rollenmodell nichts anzeigen.
 */
export default function CoreRightsNotice({
    rechte,
}: {
    rechte: CoreRights | null;
}) {
    if (rechte === null) {
        return null;
    }

    return (
        <Alert className="mt-4" role="status">
            <AlertTitle>Diese Rollen sind nur noch Anzeige</AlertTitle>
            <AlertDescription>
                <p>
                    {rechte.pfad ? (
                        <>
                            Rechte ausser den Grundrechten vergeben und
                            bestätigen Sie auf der Seite{' '}
                            {/* Seite aus dem Core, kein Teil der Inertia-Oberfläche */}
                            <a
                                href={rechte.pfad}
                                className="text-link underline underline-offset-4"
                            >
                                «Rechte»
                            </a>
                            .
                        </>
                    ) : (
                        'Rechte ausser den Grundrechten vergibt der Plattformbetrieb.'
                    )}
                </p>
                {rechte.ident ? (
                    <p>
                        Für Personen, die sich mit EduKSX-Ident anmelden, werden
                        sie dort vergeben. Das Glossary kennt diese Rollen nur,
                        solange die Person angemeldet ist, und zeigt sie hier
                        nicht.
                    </p>
                ) : null}
            </AlertDescription>
        </Alert>
    );
}
