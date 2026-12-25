<?php

namespace App\Http\Middleware;

use App\Access\Service\ServiceAccountManager;
use Closure;
use EduKSX\Core\Http\Middleware\AuthenticateServiceToken as CoreServiceToken;
use EduKSX\Core\Problem\ProblemException;
use EduKSX\Core\Service\IdentServiceTokens;
use EduKSX\Core\Service\ServiceAccessLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Schreibende API nur mit Token eines Servicekontos (#47): «Authorization: Bearer gls_…», optional mit Scope
 * (`service.token:propose`). Keine Sitzung, kein Cookie; das Token steht danach unter dem Attribut «service_token».
 * Tokens von Servicekonten einer gesperrten Organisation weist sie mit 403 `organization_locked` ab.
 *
 * Auf den Routen in {@see IDENT_ROUTES} gilt zusätzlich ein Zugriffstoken von EduKSX-Ident (#188, KONZEPT-ROLLEN RO26), wenn
 * `EDUKSX_IDENT_SERVICE_TOKENS` es einschaltet. Der Core prüft es; der Dienst steht dann unter «service_caller».
 */
class AuthenticateServiceToken
{
    /** Nur lesende Endpunkte: Vorschläge brauchen ein Konto des Glossary, der Entwicklungs-Sync bleibt den eigenen Umgebungen. */
    public const IDENT_ROUTES = ['api.v1.org.terms', 'api.v1.org.term'];

    public function __construct(private readonly ServiceAccountManager $manager) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        if (IdentServiceTokens::supports($request->bearerToken()) && $request->routeIs(...self::IDENT_ROUTES)) {
            return app(CoreServiceToken::class)->handle($request, $next, $scope);
        }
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
        // Servicekonto einer durch die Plattform gesperrten Organisation (RO14 SG6, P9 Auflage 48)
        if ($this->manager->rejectIfOrganizationLocked($token)) {
            throw new ProblemException(403, 'organization_locked', 'Die Organisation dieses Servicekontos ist durch die Plattform gesperrt.', [
                'Cache-Control' => 'no-store',
            ]);
        }
        // jeder Zugriff mit einem Fachrecht einzeln, gleich wie bei Diensten von EduKSX-Ident (#852); lässt er sich nicht
        // festhalten, gibt es keinen Zugriff. Der Entwicklungs-Sync ist technisch und führt je Lauf einen eigenen Eintrag
        if ($scope !== null && ! str_starts_with($scope, 'glossary:sync.')) {
            $this->manager->logUse($token, ServiceAccessLog::ACCESS, array_filter(['organization' => $token->account->organization_id ?? null, 'scopes' => [$scope]]));
        }
        $request->attributes->set('service_token', $token);

        return $next($request);
    }
}
