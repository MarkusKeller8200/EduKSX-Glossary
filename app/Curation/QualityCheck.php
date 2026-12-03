<?php

namespace App\Curation;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Prüfbedarf bestehender Begriffe (Konzept Einsammeln P1 und P2, #436): feste Regeln über veröffentlichte, nicht
 * zusammengeführte Begriffe. Nichts wird gespeichert; die Liste entsteht bei jedem Aufruf.
 */
final class QualityCheck
{
    public const MONTHS = 24;

    public const SHORT_MAX = 200;

    public const LIMIT = 50;

    /**
     * @return list<array{key: string, label: string, hint: string, count: int, items: list<array{id: string, title: string, detail: string|null}>}>
     */
    public static function run(): array
    {
        $old = now()->subMonths(self::MONTHS);
        $rules = [
            // Prüfintervall (#436): nächste Prüfung erreicht; ohne Datum 24 Monate nach der letzten Prüfung bzw. Änderung
            ['faellig', 'Prüfung fällig', 'Inhalt prüfen: ist er noch richtig, genügt «Geprüft, unverändert»; sonst bearbeiten (setzt die nächste Prüfung ebenfalls).',
                fn (Builder $q) => ReviewSchedule::whereDue($q), 'review_due_at'],
            ['ohne-kurzbeschreibung', 'Ohne Kurzbeschreibung', 'Die Kurzbeschreibung erscheint in Suche, Einbindung und Tooltip.',
                fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('t.short_description')->orWhere('t.short_description', '')), null],
            ['kurzbeschreibung-lang', 'Kurzbeschreibung länger als '.self::SHORT_MAX.' Zeichen', 'Für Tooltips kürzen, Details in die Beschreibung.',
                fn (Builder $q) => $q->whereRaw('length(t.short_description) > ?', [self::SHORT_MAX]), null],
            ['ohne-herkunft', 'Ohne Herkunft', 'Jeder Begriff braucht eine nachvollziehbare Quelle.',
                fn (Builder $q) => $q->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from('term_sources as ts')->whereColumn('ts.term_id', 't.id')), null],
            ['herkunft-alt', 'Herkunft vor mehr als '.self::MONTHS.' Monaten abgerufen', 'Quelle erneut prüfen und «abgerufen am» nachführen.',
                fn (Builder $q) => $q->whereExists(fn (Builder $s) => $s->selectRaw('1')->from('term_sources as ts')->whereColumn('ts.term_id', 't.id')
                    ->whereNotNull('ts.retrieved_on')->where('ts.retrieved_on', '<', $old->toDateString()))
                    ->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from('term_sources as ts2')->whereColumn('ts2.term_id', 't.id')
                        ->where('ts2.retrieved_on', '>=', $old->toDateString())), null],
            ['abgelaufen', 'Gültig bis überschritten, aber aktiv', 'Begriff zurückziehen oder Gültigkeit verlängern.',
                fn (Builder $q) => $q->where('t.is_active', true)->whereNotNull('t.valid_until')->where('t.valid_until', '<', now()->toDateString()),
                'valid_until'],
            // Rückmeldung der Lesenden (#437, P5): mindestens 3 «nein» in 180 Tagen und mehr «nein» als «ja»
            ['rueckmeldung-negativ', 'Oft «nicht hilfreich»', 'Lesende fanden die Erklärung wiederholt nicht hilfreich – Inhalt und Verständlichkeit prüfen.',
                fn (Builder $q) => $q->whereIn('t.code', self::unhelpful()), null],
            // Quellen beobachten (#438): Herkunft beim letzten Abruf nicht erreichbar
            ['quelle-nicht-erreichbar', 'Beobachtete Quelle nicht erreichbar', 'Adresse der Herkunft prüfen (verschoben, umbenannt?) und unter Listen › Herkunft nachführen.',
                fn (Builder $q) => $q->whereIn('t.id', DB::table('term_sources as ts')->join('sources as s', 's.id', '=', 'ts.source_id')
                    ->where('s.is_watched', true)->where('s.watch_status', 'unreachable')->select('ts.term_id')), null],
            ['ohne-kategorie', 'Ohne Kategorie', 'Kategorien helfen beim Filtern und bei der Zuständigkeit (Paten).',
                fn (Builder $q) => $q->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from('term_categories as tc')->whereColumn('tc.term_id', 't.id')), null],
        ];

        $out = [];
        foreach ($rules as [$key, $label, $hint, $where, $detail]) {
            $query = DB::table('terms as t')->whereNotNull('t.published_revision_id')->whereNull('t.merged_into_id');
            $where($query);
            $count = (clone $query)->count();
            $items = $query->orderBy('t.official_abbreviation')->orderBy('t.official_name')->limit(self::LIMIT)
                ->get(['t.id', 't.official_abbreviation', 't.official_name', 't.valid_until', 't.updated_at', 't.review_due_at']);
            $out[] = [
                'key' => $key,
                'label' => $label,
                'hint' => $hint,
                'count' => $count,
                'items' => array_values($items->map(function (object $row) use ($detail): array {
                    $t = (array) $row;
                    $abbreviation = (string) ($t['official_abbreviation'] ?? '');

                    return [
                        'id' => (string) $t['id'],
                        'title' => trim(($abbreviation !== '' ? $abbreviation.' – ' : '').(string) $t['official_name'], ' –'),
                        'detail' => $detail === null || ($t[$detail] ?? null) === null ? null : substr((string) $t[$detail], 0, 10),
                    ];
                })->all()),
            ];
        }

        return $out;
    }

    /** Codes der Begriffe mit überwiegend «nicht hilfreich» (#437). */
    private static function unhelpful(): Builder
    {
        return DB::table('usage_counts')->select('subject')->whereIn('metric', ['helpful_yes', 'helpful_no'])
            ->where('day', '>=', now()->subDays(180)->toDateString())->groupBy('subject')
            ->havingRaw("sum(case when metric = 'helpful_no' then usage_counts.count else 0 end) >= 3")
            ->havingRaw("sum(case when metric = 'helpful_no' then usage_counts.count else 0 end) > sum(case when metric = 'helpful_yes' then usage_counts.count else 0 end)");
    }
}
