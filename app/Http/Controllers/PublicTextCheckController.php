<?php

namespace App\Http\Controllers;

use App\Candidates\CandidateService;
use App\Glossary\PublicLookup;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Text prüfen öffentlich (Konzept Einsammeln E2, O2, #437): ohne Anmeldung, höchstens 10 Texte je Minute und 20 000
 * Zeichen. Erklärt veröffentlichte Begriffe; unbekannte Kürzel werden als Kandidaten gezählt – nur das Kürzel, nie der
 * Text. Der Text wird nur im Speicher verarbeitet.
 */
class PublicTextCheckController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('text-check', ['maxLaenge' => PublicLookup::MAX_TEXT, 'text' => '', 'ergebnis' => null]);
    }

    public function store(Request $request, PublicLookup $lookup, CandidateService $candidates): Response
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.PublicLookup::MAX_TEXT],
            'bezeichnungen' => ['nullable', 'boolean'],
        ], ['text.max' => 'Höchstens '.number_format(PublicLookup::MAX_TEXT, 0, '.', '\'').' Zeichen.']);
        $text = (string) $data['text'];
        $result = $lookup->explain($text, (bool) ($data['bezeichnungen'] ?? false));

        // Kandidaten (E2): nur das Kürzel zählen, bereits verworfene nicht mehr melden
        $words = array_map(fn (array $u): string => (string) $u['text'], $result['unknown']);
        $decided = CandidateService::decided($words);
        foreach ($words as $word) {
            if (($decided[CandidateService::normalize($word)] ?? 'new') !== 'rejected') {
                $candidates->collect($word, 'public');
            }
        }

        return Inertia::render('text-check', ['maxLaenge' => PublicLookup::MAX_TEXT, 'text' => $text, 'ergebnis' => $result]);
    }
}
