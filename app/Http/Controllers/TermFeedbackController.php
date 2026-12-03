<?php

namespace App\Http\Controllers;

use App\Glossary\PublicGlossary;
use App\Statistics\Usage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * «Hilfreich? ja/nein» auf der Begriffsseite (Konzept Einsammeln P5, O7, #437): nur ein Tageszähler je Begriff wie die
 * Statistik (#495), ohne Personenbezug; sichtbar nur für die Redaktion. Viele «nein» ergeben Prüfbedarf.
 */
class TermFeedbackController extends Controller
{
    public function store(Request $request, string $slug, PublicGlossary $glossary): RedirectResponse
    {
        $data = $request->validate(['hilfreich' => ['required', 'boolean']]);
        $term = $glossary->find($slug);
        abort_if($term === null, 404);
        Usage::hit('web', (bool) $data['hilfreich'] ? 'helpful_yes' : 'helpful_no', (string) ($term['code'] ?? $slug), $request);

        return back()->with('status', 'Danke für die Rückmeldung.');
    }
}
