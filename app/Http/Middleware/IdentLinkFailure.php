<?php

namespace App\Http\Middleware;

use App\Access\Sso\IdentLogin;
use App\Access\Sso\LinkCheck;
use App\Models\User;
use Closure;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        if ($request->routeIs('eduksx.federation.callback') && is_string($request->query('state'))) {
            $request->attributes->set(LinkCheck::RETURN, $request->query('state'));   // nur im Speicher dieser Anfrage (#808)
        }
        $confirming = IdentLogin::trial() && $request->user() instanceof User && $request->routeIs('eduksx.federation.callback')
            ? $request->session()->pull(IdentLogin::SESSION_CONFIRMING) : null;
        $response = $next($request);
        if ($confirming === true && Auth::check()) {
            // Erprobung auf test (Core #402, #405): Ergebnis immer in «Mein Konto» zeigen
            // gelungen, zählt aber nie als eigener zweiter Faktor (Auflage 119, `step_up.own_factor`)
            if ($request->session()->get('status') === __('eduksx::auth.step_up_required')) {
                $request->session()->put(IdentLogin::SESSION_CONFIRMED, now()->getTimestamp());

                return redirect('/konto')->with('status', 'Bei EduKSX-Ident mit zweitem Faktor bestätigt.');
            }

            return redirect('/konto')->withErrors(['ident' => 'Die Bestätigung bei EduKSX-Ident hat nicht geklappt oder enthielt keinen zweiten Faktor. Die Sitzung läuft unverändert weiter.']);
        }
        if ($request->user() instanceof User && $request->attributes->has(Federation::FAILURE)) {
            IdentLogin::dropLink($request);   // die Bestätigung gilt nur für einen Versuch

            return redirect('/konto')->withErrors(['ident' => 'Die Verknüpfung mit EduKSX-Ident hat nicht geklappt. Bitte später nochmals versuchen.']);
        }

        return $response;
    }
}
