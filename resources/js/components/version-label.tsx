import { StageBadge } from '@eduksx/ui';

import type { AppVersion } from '@/types';

/**
 * Release «0.13.0», Beta «0.13.0-beta.1», Developer «0.13.0-dev.5» (docs/KONZEPT-VERSIONIERUNG.md, #308). Seit #649
 * kommt die Bezeichnung aus dem Build (APP_VERSION ohne Build-Info nach «+»), sonst wie bisher.
 */
export function versionLabel(v: AppVersion): string {
    return v.label || (v.dev ? v.dev.label : v.version);
}

/** Kurzform für das Handy (#233): dieselbe Bezeichnung, sie ist bereits kurz. */
export function versionLabelShort(v: AppVersion): string {
    return versionLabel(v);
}

/** Bezeichnung mit Stufe und Commit für Texte (z. B. Issue-Formular): «0.22.0-dev.57 (DEV, a1b2c3d)». */
export function versionLabelLong(v: AppVersion): string {
    const teile = [
        v.stufe && v.stufe !== 'stabil' ? v.stufe.toUpperCase() : '',
        v.commit ?? '',
    ].filter(Boolean);

    return teile.length > 0
        ? `${versionLabel(v)} (${teile.join(', ')})`
        : versionLabel(v);
}

/**
 * Stempel hinter der Version (#649, Blueprint «Stufe in der Anwendung anzeigen»): DEV, Beta oder RC; bei «stabil»
 * nichts. Der Commit steht im Tooltip und für Bildschirmleser.
 */
export function VersionStamp({
    appVersion,
    className,
}: {
    appVersion: AppVersion;
    className?: string;
}) {
    return (
        <StageBadge
            stage={appVersion.stufe ?? 'dev'}
            build={appVersion.commit ?? undefined}
            className={className}
        />
    );
}
