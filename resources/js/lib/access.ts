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

/** Ergänzende Rechte (App\Access\Permission::SUPPLEMENTARY): öffnen die Administration allein nicht (#901, #766). */
const ERGAENZEND = ['system.develop', 'logs.read_persons'];

/** Zugang zur Administration (wie `administration.access` auf dem Server, App\Access\Permission::opensAdministration). */
export function hasAdminArea(auth: Auth): boolean {
    return Object.keys(auth.can).some(
        (p) => !ERGAENZEND.includes(p) && !GRUNDRECHTE.includes(p),
    );
}
