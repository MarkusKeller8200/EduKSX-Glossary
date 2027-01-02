<?php

namespace App\Http\Middleware;

use App\Access\Sso\IdentLogin;
use App\Models\User;
use Closure;
use EduKSX\Core\Federation\Federation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gesperrte Konten verlieren sofort den Zugang (#37), auch mit noch offener Sitzung oder «angemeldet bleiben».
 */
final class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && ! $user->maySignIn()) {
            IdentLogin::forget($request);
            Auth::guard('web')->logout();
            Federation::invalidate($request->session());   // samt neuem Token; behält den Vermerk zu einer offenen Sitzung bei Ident (#895)
            Inertia::clearHistory();   // erst nach dem Ungültigmachen: «Zurück» zeigt keine Angaben zum Konto mehr (#973)

            return redirect('/anmelden')->withErrors(['email' => 'Anmeldung nicht möglich. Bitte an die Administration wenden.']);
        }

        return $next($request);
    }
}
