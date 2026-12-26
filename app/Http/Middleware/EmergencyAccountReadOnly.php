<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Ein Notfallkonto gehört keiner Person (#893): Es meldet sich an und ab, ändert über die Oberfläche aber nichts, auch nicht sich selbst. */
final class EmergencyAccountReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_if($user instanceof User && $user->isEmergency() && ! $request->isMethodSafe() && ! $request->routeIs('logout'), 403,
            'Mit einem Notfallkonto lässt sich hier nichts ändern.');

        return $next($request);
    }
}
