<?php

namespace App\Http\Middleware;

use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentRoles;
use Closure;
use EduKSX\Core\Auth\StepUp;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bestätigungsseite des Core in einer Sitzung über Ident (#186): Bestätigt wird bei Ident, ein eigener Code zählt dort nie.
 * Misslingt es, führt der Core mit einer Meldung hierher zurück; dann nicht nochmals zu Ident, sonst entstünde ein Kreis.
 */
final class ConfirmWithIdent
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! IdentRoles::session()) {
            return $next($request);
        }
        if (StepUp::isFresh($request)) {
            return redirect()->intended('/admin');
        }
        if ($request->session()->has('status')) {
            return redirect('/konto')->withErrors(['ident' => 'Die Bestätigung bei EduKSX-Ident hat nicht geklappt oder enthielt keinen zweiten Faktor. Sie bleiben angemeldet.']);
        }
        if (! IdentRoles::canConfirm($request)) {
            return redirect('/konto')->withErrors(['ident' => 'Bitte melden Sie sich neu mit EduKSX-Ident an.']);
        }

        return redirect()->route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]);
    }
}
