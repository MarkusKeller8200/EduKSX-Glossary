<?php

namespace App\Curation;

use App\Candidates\CandidateService;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Quellen beobachten (Konzept Einsammeln E5/P4, O6, #438): lädt die Adresse jeder beobachteten Herkunft und vergleicht
 * eine Prüfsumme des sichtbaren Textes. Nicht erreichbar → Prüfbedarf; Inhalt geändert → Begriffe dieser Herkunft sind
 * fällig und neue Kürzel werden Kandidaten. Beim ersten Lauf wird nur die Prüfsumme gemerkt. Geschrieben wird ohne
 * Model-Ereignisse, damit die tägliche Prüfung keine Einträge in der Änderungshistorie erzeugt.
 */
final class SourceWatcher
{
    public const TIMEOUT = 20;

    public const MAX_BYTES = 5_000_000;

    public function __construct(private readonly CandidateService $candidates) {}

    /** @return array{geprueft: int, geaendert: int, nicht_erreichbar: int, faellig: int, kandidaten: int} */
    public function run(): array
    {
        $stats = ['geprueft' => 0, 'geaendert' => 0, 'nicht_erreichbar' => 0, 'faellig' => 0, 'kandidaten' => 0];
        foreach (Source::query()->where('is_watched', true)->whereNotNull('url')->where('url', '!=', '')->get() as $source) {
            $stats['geprueft']++;
            $text = $this->fetch((string) $source->url);
            if ($text === null) {
                $this->store($source, ['watch_status' => 'unreachable', 'watch_checked_at' => now()]);
                $stats['nicht_erreichbar']++;

                continue;
            }
            $hash = hash('sha256', $text);
            if ($source->watch_hash === null || $source->watch_hash === $hash) {
                $this->store($source, ['watch_hash' => $hash, 'watch_status' => 'ok', 'watch_checked_at' => now()]);

                continue;
            }
            $this->store($source, ['watch_hash' => $hash, 'watch_status' => 'changed', 'watch_checked_at' => now(), 'watch_changed_at' => now()]);
            $stats['geaendert']++;
            $stats['faellig'] += $this->markDue($source);
            $stats['kandidaten'] += $this->collect($text, (string) $source->url);
        }

        return $stats;
    }

    /** Sichtbarer Text der Seite, Leerraum vereinheitlicht; null, wenn nicht erreichbar. */
    public function fetch(string $url): ?string
    {
        try {
            $response = Http::timeout(self::TIMEOUT)->withHeaders(['User-Agent' => 'EduKSX-Glossary Quellenbeobachtung (+https://glossary.eduksx.ch)'])
                ->get($url);
        } catch (Throwable) {
            return null;
        }
        if (! $response->successful()) {
            return null;
        }
        $html = substr($response->body(), 0, self::MAX_BYTES);
        $html = (string) preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Veröffentlichte Begriffe dieser Herkunft heute fällig setzen (Prüfintervall #436). */
    private function markDue(Source $source): int
    {
        $today = now()->toDateString();

        return DB::table('terms')->whereNull('merged_into_id')->whereNotNull('published_revision_id')
            ->whereIn('id', DB::table('term_sources')->where('source_id', $source->id)->select('term_id'))
            ->where(fn ($q) => $q->whereNull('review_due_at')->orWhere('review_due_at', '>', $today))
            ->update(['review_due_at' => $today]);
    }

    /**
     * Unbekannte Kürzel der Seite als Kandidaten (verworfene nicht erneut), mit Langform aus «Langform (ABK)» bzw.
     * «ABK (Langform)» und dem Satz als Fundstelle (#603) – öffentliche Quelle, darum zulässig.
     */
    public function collect(string $text, string $url): int
    {
        $found = TextScanner::scan($text)['candidates'];
        $decided = CandidateService::decided(array_map(fn (array $c): string => (string) $c['abbreviation'], $found));
        $count = 0;
        foreach ($found as $c) {
            $word = (string) $c['abbreviation'];
            if (($decided[CandidateService::normalize($word)] ?? 'new') === 'rejected') {
                continue;
            }
            if ($this->candidates->collect($word, 'source', $c['long_form'], ['url' => $url, 'text' => (string) $c['context']]) !== null) {
                $count++;
            }
        }

        return $count;
    }

    /** @param  array<string, mixed>  $values */
    private function store(Source $source, array $values): void
    {
        Source::query()->whereKey($source->id)->toBase()->update($values);
    }
}
