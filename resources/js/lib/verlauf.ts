import { router } from '@inertiajs/react';

/**
 * Verlauf des Browsers nach dem Ende der Sitzung unlesbar machen (#973). Inertia legt Seiten verschlüsselt im Verlauf ab;
 * beim Abmelden verlangt der Server mit `clearHistory`, den Schlüssel zu verwerfen. Hier kommen die Fälle dazu, die der
 * Server nicht sieht: Die Sitzung endete in einem anderen Tab oder wurde beendet, und die nächste Seite ist öffentlich
 * oder gehört zu einem anderen Konto. Ausserdem liest Inertia beim Zurück von einer fremden Seite zuerst den Verlauf und
 * erst danach die Antwort des Servers.
 */
const SITZUNG = 'glossary.sitzung';
/** Schlüssel von Inertia (@inertiajs/core, encryption.ts); `router.clearHistory()` gibt es erst nach dem Start */
const SCHLUESSEL = ['historyKey', 'historyIv'];

type Seite = {
    clearHistory?: boolean;
    props?: { auth?: { sitzung?: string | null } };
};

/** Merkt sich je Tab die Kennung der Sitzung (zufällig, vom Server); wahr, wenn die vorherige Sitzung nicht mehr gilt. */
function sitzungBeendet(seite: Seite): boolean {
    const auth = seite.props?.auth;
    if (!auth) {
        return false; // Seite ohne Angaben zur Anmeldung, z. B. eine Fehlerseite
    }
    try {
        const vorher = sessionStorage.getItem(SITZUNG);
        if (auth.sitzung) {
            sessionStorage.setItem(SITZUNG, auth.sitzung);
        } else {
            sessionStorage.removeItem(SITZUNG);
        }

        return vorher !== null && vorher !== auth.sitzung;
    } catch {
        return false; // ohne sessionStorage legt auch Inertia keinen Schlüssel ab
    }
}

/** Vor dem Start der App: Inertia liest den Verlauf sonst, bevor die Antwort des Servers gilt. */
export function verlaufVorbereiten(): void {
    const text = document.querySelector(
        'script[data-page="app"][type="application/json"]',
    )?.textContent;
    if (!text) {
        return;
    }
    const seite = JSON.parse(text) as Seite;
    if (sitzungBeendet(seite) || seite.clearHistory) {
        SCHLUESSEL.forEach((name) => sessionStorage.removeItem(name));
    }
}

/**
 * Jede Antwort des Servers prüfen, bevor sie in den Verlauf kommt. Nicht über `navigate`: Das fehlt, wenn die Adresse
 * gleich bleibt, und kommt auch für Seiten aus dem Verlauf.
 */
export function verlaufUeberwachen(): void {
    router.on('beforeUpdate', (event) => {
        if (sitzungBeendet(event.detail.page as Seite)) {
            router.clearHistory();
        }
    });
    // Abmelden über EduKSX-Ident führt zuerst auf eine fremde Seite: nicht bis zur nächsten Seite des Glossary warten
    router.on('location', (event) => {
        if (!event.detail.versionChange) {
            router.clearHistory();
        }
    });
}
