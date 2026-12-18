<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token der Messwerte an eduksx/core übergeben (#698). Core zählt Anfragen und Anmeldungen und liefert `GET /metrics`,
 * liest das Token aber nur aus `eduksx.metrics.token`. Das Glossary führt es weiter als Einstellung «Token für die
 * Metriken» (Administration oder GLOSSARY_METRICS_TOKEN, mindestens 32 Zeichen) und setzt es bei jeder Anfrage, damit
 * ein neu erzeugtes Token sofort gilt. Läuft vor dem Zähler von Core.
 */
class MetricsToken
{
    public function handle(Request $request, Closure $next): Response
    {
        config(['eduksx.metrics.token' => Settings::string('metrics.token')]);

        return $next($request);
    }
}
