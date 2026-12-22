<?php

namespace App\Http\Controllers\Auth;

use App\Access\DokuZugang;
use App\Access\Sso\IdentLogin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Anmeldung der Testkonten für die Bildschirmfotos (#671, E7): POST mit Kopfzeile X-Doku-Token und Feld «rolle».
 * Ohne gesetzten Token, mit falschem Token oder unbekannter Rolle immer 404 (gibt nichts über die Instanz preis).
 */
class DokuLoginController extends Controller
{
    public function store(Request $request): Response
    {
        abort_unless(DokuZugang::check($request->header('X-Doku-Token')), 404);
        $user = DokuZugang::account((string) $request->input('rolle'));
        abort_if($user === null, 404);

        IdentLogin::forget($request);
        Auth::login($user);
        $request->session()->regenerate();

        return response()->noContent();
    }
}
