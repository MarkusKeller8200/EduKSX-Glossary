<?php

namespace App\Http\Middleware;

use App\Access\CoreAccess;
use App\Access\Sso\IdentRoles;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administration nur mit eingerichtetem zweitem Faktor (#11, KONZEPT-STACK): Ohne bestätigte 2FA führt jede Seite
 * der Administration zur Einrichtung unter «Mein Konto». Mit dem Rollenmodell aus Core (#682) führt eine abgelaufene
 * Bestätigung (Step-up, höchstens 10 Minuten) zur Bestätigungsseite des Core.
 */
final class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (IdentRoles::hint($request) !== null) {
            return redirect('/konto');   // dort steht, warum die Rechte fehlen und wo man sich anmeldet (#186, MX5)
        }
        // in einer Sitzung mit Rollen aus Ident gilt dessen zweiter Faktor (#186); fehlt er, führt der Weg unten zu Ident
        if ($user instanceof User && ! $user->hasTwoFactor() && ! IdentRoles::session($user)) {
            return redirect()->route('account.two-factor');
        }
        // Rollenmodell aus Core (#682, Auflage 74): Rechte gelten nur mit frischer Bestätigung des zweiten Faktors
        $stepUp = CoreAccess::stepUpResponse($request);
        if ($stepUp !== null) {
            return $stepUp;
        }

        return $next($request);
    }
}
