<?php

namespace App\Access;

use App\Access\Schema2\Manifest;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Grundrechte des Kontos (EduKSX-Architektur KONZEPT-ROLLEN §8b RO12; Liste {@see Manifest::BASIC_RIGHTS}).
 *
 * - GK8: Jedes Grundrecht lässt sich für alle Konten abschalten (Einstellung `rights.<recht>`, nur mit Recht
 *   «settings», im Änderungsverlauf). Abgeschaltet fehlt es in {@see User::permissions()}; das wirkt bei jedem Aufruf,
 *   auch in laufenden Sitzungen, und für Servicekonten, die Vorschläge einreichen.
 * - GK9: Mengengrenzen je Konto (`limits.proposals_per_day`, `limits.exports_per_day`). Abweisung und Überschreitung
 *   stehen im Sicherheitsprotokoll (`rights.refused`, `rights.limit_exceeded`), die gewöhnliche Nutzung nicht.
 */
final class BasicRights
{
    /** Grundrecht → Einstellung der Mengengrenze je Tag (GK9); ohne Eintrag keine Grenze. */
    public const LIMITS = ['propose' => 'limits.proposals_per_day', 'export' => 'limits.exports_per_day'];

    public static function setting(string $right): string
    {
        return 'rights.'.str_replace('-', '_', $right);   // Schlüssel der Einstellungen ohne Bindestrich
    }

    public static function enabled(string $right): bool
    {
        return ! array_key_exists($right, Manifest::BASIC_RIGHTS) || Settings::bool(self::setting($right));
    }

    /**
     * Grundrecht jetzt nutzen: abgeschaltet → 403, Grenze erreicht → 429; beides mit Eintrag im Sicherheitsprotokoll.
     * Nur Personen zählen; Servicekonten haben ihre eigene Drosselung je Token.
     *
     * @throws BasicRightRefused
     */
    public static function use(string $right, ?User $user): void
    {
        if (! self::enabled($right)) {
            Audit::log($user, $user, 'rights.refused', ['right' => $right], 'denied');
            throw new BasicRightRefused('Diese Funktion ist zurzeit für alle Konten abgeschaltet.', 403);
        }
        $setting = self::LIMITS[$right] ?? null;
        if ($user === null || $setting === null) {
            return;
        }
        // Schlüssel der Drosselung ohne Kennung im Klartext (P9 Auflage 53, wie Core #305)
        $key = 'grundrecht:'.$right.':'.hash_hmac('sha256', $user->id, (string) config('app.key'));
        $max = max(1, (int) Settings::get($setting));
        if (RateLimiter::tooManyAttempts($key, $max)) {
            // nur der erste Treffer im Zeitraum ins Protokoll, sonst füllt ein Skript das Protokoll
            if (RateLimiter::attempts($key) === $max) {
                Audit::log($user, $user, 'rights.limit_exceeded', ['right' => $right, 'count' => $max], 'denied');
            }
            RateLimiter::hit($key, 86400);
            throw new BasicRightRefused('Die Höchstzahl für heute ist erreicht. Bitte morgen wieder versuchen.', 429);
        }
        RateLimiter::hit($key, 86400);
    }
}
