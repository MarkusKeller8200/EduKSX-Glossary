<?php

namespace App\Http\Controllers;

use App\Access\BasicRightRefused;
use App\Access\BasicRights;
use App\Glossary\ApiPresenter;
use App\Glossary\ExcelFormat;
use App\Glossary\PrintRow;
use App\Glossary\TermExport;
use App\Models\User;
use App\Statistics\Usage;
use EduKSX\Core\Spreadsheet\Download;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Export veröffentlichter Daten ausserhalb der Administration (#111, Recht «export», ab Benutzer): nur veröffentlichte,
 * aktive Begriffe mit den öffentlichen Feldern (ExcelFormat::PUBLIC_COLUMNS) – keine Entwürfe, keine Notiz, keine
 * persönliche Darstellung. Als JSON (?format=json) die Zeilen für den PDF-Export (#112). Den Arbeitsstand exportiert die Redaktion unter /admin/export.
 */
class ExportController extends Controller
{
    /** Export-Menü (#131): sichtbare Zeilen (IDs oder Slugs) als Excel, CSV oder Markdown, Spalten sichtbar/vollständig. */
    public function selection(Request $request, TermExport $export): HttpResponse
    {
        $data = self::validateSelection($request);
        self::useRight($request);
        $table = $export->published($data['keys'], $data['umfang']);
        Usage::hit('web', 'export', $data['format'], $request);   // #495

        return $export->response($table, $data['format'], 'glossary-'.date('Y-m-d'), true);
    }

    /** Grundrecht «Exportieren»: abschaltbar, Mengengrenze je Konto (RO12 GK8, GK9). */
    private static function useRight(Request $request): void
    {
        $user = $request->user();
        try {
            BasicRights::use('export', $user instanceof User ? $user : null);
        } catch (BasicRightRefused $e) {
            abort($e->status, $e->getMessage());
        }
    }

    /**
     * @return array{keys: list<string>|null, format: string, umfang: string}
     */
    public static function validateSelection(Request $request): array
    {
        $data = $request->validate([
            'format' => ['required', 'string', 'in:'.implode(',', TermExport::FORMATS)],
            'umfang' => ['required', 'string', 'in:sichtbar,vollstaendig'],
            'keys' => ['nullable', 'array', 'max:10000'],
            'keys.*' => ['string', 'max:200'],
        ]);

        return [
            'keys' => isset($data['keys']) ? array_values(array_map('strval', (array) $data['keys'])) : null,
            'format' => (string) $data['format'],
            'umfang' => (string) $data['umfang'],
        ];
    }

    public function __invoke(Request $request, ApiPresenter $presenter): HttpResponse
    {
        self::useRight($request);
        $terms = $presenter->terms();

        // Zeilen für den PDF-Export (#112): Druckansicht im Browser
        if ($request->query('format') === 'json') {
            Usage::hit('web', 'export', 'pdf', $request);   // #495

            return response()->json(['zeilen' => array_map(fn (array $t): array => PrintRow::fromPublic($t), $terms)])
                ->header('Cache-Control', 'private, no-store');
        }

        Usage::hit('web', 'export', $request->query('format') === 'csv' ? 'csv' : 'xlsx', $request);   // #495
        $rows = array_map(fn (array $term): array => ExcelFormat::publicRow($term), $terms);
        $name = 'glossary-veroeffentlicht-'.date('Y-m-d');

        return Download::table($request->query('format') === 'csv' ? 'csv' : 'xlsx', ExcelFormat::PUBLIC_COLUMNS, $rows, $name);
    }
}
