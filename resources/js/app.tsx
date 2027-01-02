import { createInertiaApp } from '@inertiajs/react';
import { initializeTheme } from '@/hooks/use-appearance';
import AdminLayout from '@/layouts/admin-layout';
import PublicLayout from '@/layouts/public-layout';
import { installationVorbereiten } from '@/lib/install';
import { serviceWorkerUrl } from '@/lib/sw-url';
import { cspNonce, trustedTypesVorbereiten } from '@/lib/trusted-types';
import { navigationZaehlen } from '@/lib/navigation';
import { verlaufUeberwachen, verlaufVorbereiten } from '@/lib/verlauf';

const appName = import.meta.env.VITE_APP_NAME || 'EduKSX-Glossary';

const pages = import.meta.glob('./pages/**/*.tsx');

// Trusted Types und Nonce für Titel und Ladebalken von Inertia (#761), vor dem Start der App
trustedTypesVorbereiten();
// Nach dem Ende der Sitzung nichts aus dem Verlauf wiederherstellen (#973), ebenfalls vor dem Start
verlaufVorbereiten();
verlaufUeberwachen();

void createInertiaApp({
    resolve: async (name: string) => {
        const loader = pages[`./pages/${name}.tsx`];
        if (!loader) {
            throw new Error(`Page not found: ${name}`);
        }
        const module = (await loader()) as { default?: unknown };

        return (module.default ?? module) as never;
    },
    title: (title) => (title ? `${title} – ${appName}` : appName),
    layout: (name) => (name.startsWith('admin/') ? AdminLayout : PublicLayout),
    strictMode: true,
    nonce: cspNonce(),
    progress: {
        color: '#007EBB',
    },
});

navigationZaehlen();
installationVorbereiten();

// Hell/Dunkel beim Laden setzen (wie im Intranet)
initializeTheme();

// WebApp (#240): Service Worker nur für die Installation, ohne Zwischenspeicher
if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        void navigator.serviceWorker
            .register(serviceWorkerUrl())
            .catch(() => undefined);
    });
}
