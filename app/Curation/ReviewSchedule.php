<?php

namespace App\Curation;

use App\Models\Term;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Prüfintervall (#436, Konzept Einsammeln P2): Begriffe werden planbar geprüft. Die nächste Prüfung (`review_due_at`)
 * setzen «geprüft, unverändert» und jede neue Revision: heute plus das kürzeste Intervall der Kategorien des Begriffs,
 * sonst die Vorgabe von 24 Monaten. Begriffe ohne Datum (vor 0.19.0 angelegt) gelten 24 Monate nach der letzten
 * Prüfung bzw. Änderung als fällig.
 */
final class ReviewSchedule
{
    public const DEFAULT_MONTHS = 24;

    public const MAX_MONTHS = 120;

    /** Intervall in Monaten: kürzestes der Kategorien, sonst die Vorgabe. */
    public static function months(Term $term): int
    {
        $months = DB::table('term_categories as tc')->join('categories as c', 'c.id', '=', 'tc.category_id')
            ->where('tc.term_id', $term->id)->whereNotNull('c.review_interval_months')->min('c.review_interval_months');

        return is_numeric($months) ? max(1, (int) $months) : self::DEFAULT_MONTHS;
    }

    public static function nextDue(Term $term, ?CarbonImmutable $from = null): CarbonImmutable
    {
        return ($from ?? CarbonImmutable::today())->startOfDay()->addMonthsNoOverflow(self::months($term));
    }

    /** Nächste Prüfung neu setzen, ohne Revision und ohne Zeitstempel zu ändern. */
    public static function schedule(Term $term): void
    {
        $due = self::nextDue($term);
        DB::table('terms')->where('id', $term->id)->update(['review_due_at' => $due->toDateString()]);
        $term->setRawAttributes(['review_due_at' => $due->toDateString()] + $term->getAttributes(), true);
    }

    /** Bedingung «fällig» auf eine Abfrage über `terms as t` anwenden. */
    public static function whereDue(Builder $query, ?CarbonImmutable $today = null): Builder
    {
        $today ??= CarbonImmutable::today();
        $fallback = $today->subMonthsNoOverflow(self::DEFAULT_MONTHS)->toDateString();

        return $query->where(fn (Builder $w) => $w->where('t.review_due_at', '<=', $today->toDateString())
            ->orWhere(fn (Builder $n) => $n->whereNull('t.review_due_at')
                ->whereRaw('coalesce(t.reviewed_at, t.updated_at) < ?', [$fallback])));
    }
}
