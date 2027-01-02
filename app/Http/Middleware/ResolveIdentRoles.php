<?php

namespace App\Http\Middleware;

use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentOrganizations;
use App\Access\Sso\IdentRoles;
use App\Models\User;
use Closure;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rollen aus Ident je Anfrage bereitstellen (#186): Der Core prüft und erneuert das Token. Die Bestätigung mit dem zweiten
 * Faktor zählt ab dem Zeitpunkt im Token, nicht ab einer eigenen Eingabe im Glossary.
 */
final class ResolveIdentRoles
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! IdentRoles::enabled()) {
            return $next($request);
        }
        $status = $request->isMethod('GET') ? 302 : 303;   // nach PUT, PATCH, DELETE folgt der Browser sonst mit derselben Methode
        IdentClaims::resolve($request);
        if (! Auth::check()) {
            // Der Core hat die Sitzung beendet (anderes Konto oder andere Organisation im neuen Token)
            return redirect('/anmelden', $status)->withErrors(['email' => $request->attributes->get(IdentClaims::ENDED) === 'organization_mismatch'
                ? (string) __('eduksx::auth.federation_organization_changed') : 'Die Anmeldung mit EduKSX-Ident ist nicht mehr gültig. Bitte neu anmelden.']);
        }
        $organization = IdentOrganizations::sessionId($request);
        if ($organization !== null && IdentOrganizations::served($organization) === null) {
            // seit der Anmeldung gesperrt oder nicht mehr zugeordnet (OA5, MX13)
            IdentLogin::forget($request);
            Auth::logout();
            Federation::invalidate($request->session());   // samt neuem Token; behält den Vermerk zu einer offenen Sitzung bei Ident (#895)
            Inertia::clearHistory();   // erst nach dem Ungültigmachen: «Zurück» zeigt keine Angaben zum Konto mehr (#973)

            return redirect('/anmelden', $status)->withErrors(['email' => IdentOrganizations::refused()]);
        }
        if (IdentRoles::session()) {
            $at = IdentRoles::secondFactorAt();
            StepUp::forget($request);
            if ($at !== null) {
                $request->session()->put(StepUp::SESSION, $at);
            }
        }
        $user->flushPermissions();
        if ($request->is('admin', 'admin/*') && IdentRoles::hint($request) !== null) {
            return redirect('/konto');   // dort steht, warum die Rechte fehlen, statt einer blossen Ablehnung (MX5)
        }

        return $next($request);
    }
}
