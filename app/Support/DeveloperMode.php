<?php

namespace App\Support;

use App\Access\CoreAccess;
use App\Models\User;
use App\Sync\SyncRole;

/**
 * Entwicklermodus (#884, EduKSX-Architektur KONZEPT-DESIGN DS39): zeigt, welche Bausteine aus `@eduksx/ui` eine Seite
 * nutzt. Er liest nur Namen von Bausteinen, keine Daten. Die Freigabe entscheidet allein der Server.
 */
final class DeveloperMode
{
    public const PERMISSION = 'system.develop';

    /**
     * Nur dev, test und lokal (Liste statt Ausschluss). Lokal in Docker setzt `docker/compose.lokal.yaml` `APP_ENV=local`.
     * test läuft wie prod mit `APP_ENV=production` und ist nur an `GLOSSARY_SYNC_ROLE=test` zu erkennen. Es zählt die
     * Umgebung, nicht die Einstellung in der Administration: Sonst liesse sich der Modus auf prod über die Oberfläche
     * einschalten.
     */
    public static function available(): bool
    {
        return DatabaseDump::isDevelopment() || config('glossary.sync_role') === SyncRole::TEST;
    }

    /** Für die Anzeige, ohne frische Bestätigung und ohne Eintrag im Protokoll; verlangt den zweiten Faktor. */
    public static function allowed(?User $user): bool
    {
        return $user !== null && self::available() && $user->isActive()
            && $user->hasPermission(self::PERMISSION) && CoreAccess::hasFactor($user);
    }
}
