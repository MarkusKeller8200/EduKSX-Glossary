<?php

namespace App\Http\Middleware;

use App\Access\Sso\IdentLogin;
use App\Models\User;
use Closure;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routen von eduksx/core für die Anmeldung mit Ident, wenn schon jemand angemeldet ist (#185).
 *
 * Die Bestätigungsseite der Anmeldung ist dann gesperrt: Sonst wechselte die Sitzung auf das dort bestätigte Konto.
 *
 * Scheitert das Verknüpfen mit Ident aus «Mein Konto» (#185), führt Core auf die Anmeldeseite; dorthin kommt eine
 * angemeldete Person nicht, der Hinweis ginge verloren. Darum zurück auf «Mein Konto», mit dem Hinweis dort.
 */
final class IdentLinkFailure
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() instanceof User && $request->routeIs('eduksx.federation.link', 'eduksx.federation.link.confirm')) {
            IdentLogin::dropLink($request);

            return redirect('/konto');
        }
        $response = $next($request);
        if ($request->user() instanceof User && $request->attributes->has(Federation::FAILURE)) {
            IdentLogin::dropLink($request);   // die Bestätigung gilt nur für einen Versuch

            return redirect('/konto')->withErrors(['ident' => 'Die Verknüpfung mit EduKSX-Ident hat nicht geklappt. Bitte später nochmals versuchen.']);
        }

        return $response;
    }
}
