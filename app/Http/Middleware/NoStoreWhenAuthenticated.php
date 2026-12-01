<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Angemeldete Seiten nicht zwischenspeichern (#537, Befund B-01, ASVS 8.2.1): Mit Anmeldung trägt jede Antwort der
 * Web-Routen «Cache-Control: no-store, private», damit auch der Browser (z. B. auf einem geteilten Schul-PC) sie nicht
 * aufbewahrt. Antworten, die ausdrücklich `public` sind (Sitemap, OpenSearch), und anonyme Aufrufe bleiben unverändert.
 */
class NoStoreWhenAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->user() === null) {
            return $response;
        }
        $cache = (string) $response->headers->get('Cache-Control', '');
        if (! str_contains($cache, 'public') && ! str_contains($cache, 'no-store')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
