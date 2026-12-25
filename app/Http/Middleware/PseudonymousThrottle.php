<?php

namespace App\Http\Middleware;

use EduKSX\Core\Security\PseudonymousKey;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * `throttle:n,m,<präfix>` mit pseudonymem Schlüssel (#763, Auflage 86): Laravel zählt Gäste unter `sha1(Domain|IP)`, für
 * IPv4 lässt sich das zurückrechnen. Hier steht im Cache nur ein HMAC mit dem App-Schlüssel, auch für die Routen aus
 * eduksx/core. Grenzwerte und Antwort 429 bleiben. Ersetzt in `bootstrap/app.php` den Alias `throttle`.
 */
final class PseudonymousThrottle extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $user = $request->user();

        return $user !== null
            ? PseudonymousKey::of('glossary-throttle-konto', (string) $user->getAuthIdentifier())
            : PseudonymousKey::of('glossary-throttle', $request->route()?->getDomain().'|'.$request->ip());
    }
}
