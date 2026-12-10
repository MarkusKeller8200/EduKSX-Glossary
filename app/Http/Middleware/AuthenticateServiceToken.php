<?php

namespace App\Http\Middleware;

use App\Access\Service\ServiceAccountManager;
use Closure;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Schreibende API nur mit Token eines Servicekontos (#47): «Authorization: Bearer gls_…», optional mit Scope
 * (`service.token:propose`). Keine Sitzung, kein Cookie; das Token steht danach unter dem Attribut «service_token».
 */
class AuthenticateServiceToken
{
    public function __construct(private readonly ServiceAccountManager $manager) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $token = $this->manager->authenticate($request->bearerToken(), $scope);
        // gültiges Token ohne den nötigen Scope (#613, RFC 6750): 403 statt 401
        if ($token === null && $scope !== null && $this->manager->lacksScope($request->bearerToken(), $scope)) {
            throw ProblemException::common(403, 'forbidden', "Dem Token fehlt der Scope «{$scope}».", [
                'WWW-Authenticate' => 'Bearer realm="glossary", error="insufficient_scope", scope="'.$scope.'"',
                'Cache-Control' => 'no-store',
            ]);
        }
        if ($token === null) {
            // Fehlerformat nach API-Standard A6 (#320)
            throw ProblemException::common(401, 'unauthenticated', 'Gültiges Token eines Servicekontos nötig.', [
                'WWW-Authenticate' => 'Bearer realm="glossary"',
                'Cache-Control' => 'no-store',
            ]);
        }
        $request->attributes->set('service_token', $token);

        return $next($request);
    }
}
