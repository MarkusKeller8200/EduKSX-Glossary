import type { SharedData } from '@/types';

type Auth = SharedData['auth'];

/** Recht des angemeldeten Kontos (nur für die Anzeige; geprüft wird serverseitig, #36). */
export function can(auth: Auth, permission: string): boolean {
    return auth.can[permission] === true;
}

/** Grundrechte (App\Access\Permission::BASIC): geben keinen Zugang zur Administration. */
const GRUNDRECHTE = [
    'propose',
    'export',
    'personal-display',
    'create-organization',
];

/** Entwicklermodus (#901): zeigt nur Namen von Bausteinen und öffnet die Administration nicht. */
const ENTWICKLERMODUS = 'system.develop';

/** Zugang zur Administration (wie `administration.access` auf dem Server, App\Access\Permission::opensAdministration). */
export function hasAdminArea(auth: Auth): boolean {
    return Object.keys(auth.can).some(
        (p) => p !== ENTWICKLERMODUS && !GRUNDRECHTE.includes(p),
    );
}
