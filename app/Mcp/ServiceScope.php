<?php

namespace App\Mcp;

use App\Access\Service\ServiceAccountManager;
use App\Models\ServiceAccountToken;
use Laravel\Mcp\Response;

/**
 * Token und Scopes des Servicekontos am MCP-Server (#491). Werkzeuge mit Scope erscheinen nur mit passendem Token und
 * prüfen den Scope beim Aufruf nochmals. Protokolliert wird nur, welches Werkzeug lief – nie die Eingaben (M9).
 */
final class ServiceScope
{
    public static function token(): ?ServiceAccountToken
    {
        $token = request()->attributes->get('service_token');

        return $token instanceof ServiceAccountToken ? $token : null;
    }

    public static function has(string $scope): bool
    {
        $token = self::token();

        return $token !== null && $token->account->isActive() && $token->account->hasScope($scope);
    }

    /** Fehlerantwort, wenn der Scope fehlt; sonst null. */
    public static function deny(string $scope, string $tool): ?Response
    {
        $token = self::token();
        if (self::has($scope) && $token !== null) {
            return null;
        }
        if ($token !== null) {
            app(ServiceAccountManager::class)->logUse($token, 'mcp.'.$tool, ['scope' => $scope], 'denied');
        }

        return Response::error("Dieses Werkzeug braucht das Token eines Servicekontos mit dem Scope «{$scope}».");
    }

    /** @param  array<string, mixed>  $details */
    public static function log(string $tool, array $details = []): void
    {
        $token = self::token();
        if ($token !== null) {
            app(ServiceAccountManager::class)->logUse($token, 'mcp.'.$tool, $details);
        }
    }
}
