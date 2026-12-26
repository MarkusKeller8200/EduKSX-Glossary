<?php

namespace App\Access\Sso;

use App\Access\CoreAccess;
use App\Models\User;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessSession;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Access\LocalStanding;
use EduKSX\Core\Access\PlatformClaim;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Federation\AuthMode;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;

/**
 * Rollen und zweiter Faktor aus EduKSX-Ident (#185, #186; EduKSX-Architektur KONZEPT-ROLLEN §8h MX1 bis MX20,
 * docs/plan/PLAN-185-ETAPPE-2-2026-12.md R1 bis R8). Schalter `GLOSSARY_IDENT_ROLLEN`, ab Werk aus.
 *
 * Eingeschaltet gelten in einer Sitzung über Ident nur die Rollen aus dem geprüften Token, in jeder anderen nur die
 * lokalen. Fehlt das Token, gelten keine Rollen, nie die lokalen. Ein verknüpftes Konto hat ausserhalb von Ident nur
 * Grundrechte.
 */
final class IdentRoles
{
    public static function enabled(): bool
    {
        return config('eduksx.access_state.local_with_ident') === true && AccessState::connected() && CoreAccess::active() && IdentLogin::issuesClaims();
    }

    /** Ist die laufende Sitzung des angemeldeten Kontos eine über Ident? Für andere Konten nie. */
    public static function session(?User $user = null): bool
    {
        $request = self::request();

        return $request !== null && self::enabled() && IdentLogin::session($request) && ($user === null || auth()->id() === $user->id);
    }

    /** Hat Ident für diese Sitzung den zweiten Faktor belegt? */
    public static function factorProven(): bool
    {
        return self::session() && self::claim()?->secondFactor === true;
    }

    /** Zeitpunkt der letzten Anmeldung bei Ident mit belegtem zweitem Faktor; null ohne. */
    public static function secondFactorAt(): ?int
    {
        return self::factorProven() ? self::claim()?->authenticatedAt : null;
    }

    /** Warum fehlen Funktionen? `linked` (lokal angemeldet, verknüpft), `renew` (neu bei Ident anmelden) oder null. */
    public static function hint(Request $request): ?string
    {
        return self::enabled() ? AccessSession::hint($request) : null;
    }

    /**
     * Verknüpftes Konto? Welche Rechte es über Ident hat, ist ohne seine Sitzung nicht bekannt; Schutzregeln für Konten
     * mit erhöhten Rechten gelten darum immer (MX14).
     */
    public static function linked(User $user): bool
    {
        return self::enabled() && LocalStanding::isLinked((string) $user->id);
    }

    /** Lokale Anmeldung (Passwort, Microsoft) abgeschlossen: bei einem verknüpften Konto ins Sicherheitsprotokoll (MX16), bei einem Notfallkonto samt Meldung (#893). */
    public static function signedInLocally(User $user): void
    {
        if ($user->isEmergency() || (self::linked($user) && ! self::session($user))) {
            AuthMode::localLoginSucceeded($user);
        }
    }

    /** Lässt sich die Bestätigung bei Ident für diese Sitzung verlangen? */
    public static function canConfirm(Request $request): bool
    {
        $provider = Federation::provider(IdentLogin::PROVIDER);

        return $provider !== null && IdentClaims::active($request, $provider);
    }

    private static function claim(): RoleClaim|PlatformClaim|null
    {
        $attributes = self::request()?->attributes;
        $claim = $attributes?->get(AccessGates::ROLE_CLAIM) ?? $attributes?->get(AccessGates::PLATFORM_CLAIM);

        return $claim instanceof RoleClaim || $claim instanceof PlatformClaim ? $claim : null;
    }

    private static function request(): ?Request
    {
        $request = app()->bound('request') ? request() : null;

        return $request instanceof Request && $request->hasSession() ? $request : null;
    }
}
