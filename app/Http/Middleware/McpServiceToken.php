<?php

namespace App\Http\Middleware;

use App\Access\Service\ServiceAccountManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MCP-Server Phase 2 (#491, DEC-029 M6): Token eines Servicekontos ist freiwillig. Ohne Token bleiben die lesenden
 * Werkzeuge (Phase 1); mit gültigem Token steht es unter «service_token» und die Werkzeuge der Scopes erscheinen. Ein
 * angegebenes, aber ungültiges Token ergibt 401 – nie still ohne Anmeldung weiter.
 */
class McpServiceToken
{
    public function __construct(private readonly ServiceAccountManager $manager) {}

    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        if ($plain !== null && $plain !== '') {
            $token = $this->manager->authenticate($plain);
            if ($token === null) {
                return response()->json(['error' => 'Ungültiges oder abgelaufenes Token eines Servicekontos.'], 401, [
                    'WWW-Authenticate' => 'Bearer realm="glossary"',
                    'Cache-Control' => 'no-store',
                ]);
            }
            // Servicekonto einer durch die Plattform gesperrten Organisation (RO14 SG6, P9 Auflage 48)
            if ($this->manager->rejectIfOrganizationLocked($token)) {
                return response()->json(['error' => 'Die Organisation dieses Servicekontos ist durch die Plattform gesperrt.'], 403, [
                    'Cache-Control' => 'no-store',
                ]);
            }
            $request->attributes->set('service_token', $token);
        }

        return $next($request);
    }
}
