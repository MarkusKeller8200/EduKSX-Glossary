import {
    APPEARANCE_OPEN_EVENT,
    AppearanceDialog,
    IconButton,
    useAppearance,
} from '@eduksx/ui';
import { Palette } from '@eduksx/ui/lucide';
import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';

/** Fenster «Erscheinungsbild» öffnen: Kopfzeile, Handy-Menü und Suche nutzen dasselbe Fenster. */
export function erscheinungsbildOeffnen() {
    window.dispatchEvent(new Event(APPEARANCE_OPEN_EVENT));
}

/** Knopf «Erscheinungsbild» für die Kopfzeile. */
export function ErscheinungsbildKnopf({
    onClick = erscheinungsbildOeffnen,
}: {
    onClick?: () => void;
}) {
    return (
        <IconButton
            label="Erscheinungsbild"
            icon={<Palette />}
            variant="ghost"
            tooltipSide="bottom"
            aria-haspopup="dialog"
            onClick={onClick}
        />
    );
}

/**
 * Fenster «Erscheinungsbild» aus `@eduksx/ui` (#915): Stil, Modul-Symbole, Theme, Dichte, Animationen und Transparenz.
 * Vorgabe ist Klassisch. Die Wahl bleibt im Browser (`localStorage`); vor dem ersten Zeichnen setzt sie das Skript in
 * `app.blade.php`. Einmal je Seite einsetzen. Eigenes Fenster statt `AppearanceButton`: Dessen Fenster läge im Teil
 * der Kopfzeile, der auf dem Handy ausgeblendet ist.
 */
export default function ErscheinungsbildFenster() {
    const [offen, setOffen] = useState(false);
    const [wert, setWert, zuruecksetzen] = useAppearance();

    useEffect(() => {
        const zeigen = () => setOffen(true);
        window.addEventListener(APPEARANCE_OPEN_EVENT, zeigen);

        return () => window.removeEventListener(APPEARANCE_OPEN_EVENT, zeigen);
    }, []);

    return createPortal(
        <AppearanceDialog
            open={offen}
            onOpenChange={setOffen}
            value={wert}
            onChange={setWert}
            onReset={zuruecksetzen}
        />,
        document.body,
    );
}
