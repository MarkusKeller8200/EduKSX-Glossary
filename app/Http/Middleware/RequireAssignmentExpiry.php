<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Auflage 72 (#682): Auf den Seiten «Rechte» des Core wird eine Zuweisung in der Organisation nur mit Ablaufdatum
 * angelegt bzw. ein Vorschlag aus der Übernahme nur mit Ablaufdatum bestätigt. Der Core lässt ein offenes Ende zu
 * und bietet dafür keinen Haken; das Glossary weist die Anfrage vorher ab. Plattformrollen verlangen ihr Ende im Core
 * selbst (höchstens 12 Monate, E41).
 */
final class RequireAssignmentExpiry
{
    /** Schritte des Core, die eine Zuweisung in der Organisation anlegen (Name der Route, Schritt oder null). */
    private const STEPS = [
        'eduksx.access.assignments.store' => null,
        'eduksx.access.proposal.decide' => 'bestaetigen',
    ];

    public const MESSAGE = 'Bitte ein Ablaufdatum angeben: Rechte in der Organisation gelten im Glossary nur befristet.';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && self::applies($request) && ! self::hasExpiry($request)) {
            return redirect()->back()->withErrors(['gueltig_bis' => self::MESSAGE]);
        }

        return $next($request);
    }

    private static function applies(Request $request): bool
    {
        $route = $request->route();
        $name = $route instanceof Route ? $route->getName() : null;
        if (! is_string($name) || ! array_key_exists($name, self::STEPS)) {
            return false;
        }
        $step = self::STEPS[$name];

        return $step === null || ($route instanceof Route && $route->parameter('step') === $step);
    }

    private static function hasExpiry(Request $request): bool
    {
        $until = $request->input('gueltig_bis');

        return is_string($until) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) === 1;
    }
}
