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

/** Zugang zur Administration: irgendein Recht ausser den Grundrechten (wie `administration.access` auf dem Server). */
export function hasAdminArea(auth: Auth): boolean {
    return Object.keys(auth.can).some((p) => !GRUNDRECHTE.includes(p));
}
