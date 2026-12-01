<?php

namespace App\Http\Controllers\Admin;

use App\Curation\FileText;
use App\Curation\QualityCheck;
use App\Curation\TextScanner;
use App\Http\Controllers\Controller;
use App\Search\SearchMisses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Einsammeln und Prüfen (Konzept docs/KONZEPT-EINSAMMELN.md, Stufe 1, Prototyp): Text prüfen (E1), Gesucht aus den
 * Suchen ohne Treffer (E3), Prüfbedarf nach Regeln (P1). Recht «edit-terms». Der geprüfte Text wird nicht gespeichert.
 */
class CurationController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->page(null, '');
    }

    public function scan(Request $request): Response
    {
        $data = $request->validate([
            'text' => ['nullable', 'required_without:datei', 'string', 'max:'.TextScanner::MAX_LENGTH],
            // Datei statt Text (#434): wird nur gelesen, nicht gespeichert
            'datei' => ['nullable', 'file', 'max:'.FileText::MAX_KB, 'extensions:'.implode(',', FileText::EXTENSIONS)],
        ], [
            'datei.extensions' => 'Unterstützt: '.implode(', ', FileText::EXTENSIONS).'. Text aus einem PDF bitte kopieren und einfügen.',
        ]);
        $text = (string) ($data['text'] ?? '');
        $hinweis = null;
        if ($request->hasFile('datei')) {
            $fromFile = FileText::extract($request->file('datei'));
            if ($fromFile === null || $fromFile === '') {
                throw ValidationException::withMessages(['datei' => 'Die Datei enthält keinen lesbaren Text.']);
            }
            if (mb_strlen($fromFile) > TextScanner::MAX_LENGTH) {
                $fromFile = mb_substr($fromFile, 0, TextScanner::MAX_LENGTH);
                $hinweis = 'Die Datei ist länger als '.number_format(TextScanner::MAX_LENGTH, 0, '.', '\'').' Zeichen; geprüft wurde der Anfang.';
            }
            $text = $fromFile;
        }

        return $this->page(TextScanner::scan($text), $text, $hinweis);
    }

    /** @param  array<string, mixed>|null  $result */
    private function page(?array $result, string $text, ?string $hinweis = null): Response
    {
        return Inertia::render('admin/curation', [
            'text' => $text,
            'hinweis' => $hinweis,
            'dateitypen' => FileText::EXTENSIONS,
            'ergebnis' => $result,
            // nur, was mehrmals gesucht wurde (#449): einzelne Eingaben könnten persönlich sein
            'gesucht' => DB::table('search_misses')->where('count', '>=', SearchMisses::MIN_SHOWN)->orderByDesc('count')->orderByDesc('last_seen_at')->limit(30)
                ->get(['query', 'count', 'last_seen_at'])
                ->map(function (object $row): array {
                    $m = (array) $row;

                    return ['suche' => (string) $m['query'], 'anzahl' => (int) $m['count'], 'zuletzt' => substr((string) $m['last_seen_at'], 0, 10)];
                })
                ->all(),
            'pruefbedarf' => QualityCheck::run(),
            'maxLaenge' => TextScanner::MAX_LENGTH,
        ]);
    }
}
