<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Locale;
use App\Enums\RelationType;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Source;
use App\Models\Term;
use App\Models\TermRevision;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Zwei Revisionen eines Begriffs vergleichen (#529): Grundlage sind die unveränderlichen Abbilder
 * (`term_revisions.snapshot`), nicht die aufaddierten Änderungsjournale. Gleiche Rechte wie der Verlauf.
 */
class RevisionCompareController extends Controller
{
    /** Längere Texte: Wortunterschiede im Vergleich. */
    private const LONG = ['short_description', 'description', 'note'];

    /** Listen: hinzugefügt / entfernt. */
    private const LISTS = ['official_aliases', 'alternative_aliases', 'search_aliases', 'categories', 'sources', 'links', 'relations'];

    public function __invoke(Request $request, Term $term): Response
    {
        $term->load(['revisions', 'publishedRevision']);
        $revisions = $term->revisions->sortBy('revision')->values();
        $numbers = array_values($revisions->pluck('revision')->map(fn ($n): int => (int) $n)->all());
        [$defaultA, $defaultB] = $this->defaults($term, $numbers);
        $a = $this->pick($request->query('a'), $numbers, $defaultA);
        $b = $this->pick($request->query('b'), $numbers, $defaultB);

        /** @var TermRevision $revA */
        $revA = $revisions->firstWhere('revision', $a);
        /** @var TermRevision $revB */
        $revB = $revisions->firstWhere('revision', $b);
        $authors = User::query()->whereIn('id', $revisions->pluck('author_id')->filter()->unique()->all())->pluck('name', 'id')->map(fn ($n): string => (string) $n)->all();

        return Inertia::render('admin/term-compare', [
            'begriff' => [
                'id' => $term->id,
                'titel' => $term->title(),
                'revision' => $term->revision,
                'veroeffentlicht' => $term->publishedRevision?->revision,
                'zusammengefuehrt' => $term->merged_into_id !== null,
            ],
            'revisionen' => array_map(fn (int $n): array => [
                'revision' => $n,
                'veroeffentlicht' => $term->publishedRevision?->revision === $n,
            ], array_reverse($numbers)),
            'a' => $this->header($revA, $term, $authors),
            'b' => $this->header($revB, $term, $authors),
            'zeilen' => $this->rows($this->normalize($revA->snapshot), $this->normalize($revB->snapshot)),
        ]);
    }

    /**
     * Vorgabe: veröffentlicht ↔ neueste, wenn sie abweichen; sonst die beiden letzten.
     *
     * @param  list<int>  $numbers
     * @return array{int, int}
     */
    private function defaults(Term $term, array $numbers): array
    {
        $latest = $numbers === [] ? 1 : max($numbers);
        $published = $term->publishedRevision?->revision;
        if ($published !== null && $published !== $latest) {
            return [$published, $latest];
        }
        $before = array_values(array_filter($numbers, fn (int $n): bool => $n < $latest));

        return [$before === [] ? $latest : max($before), $latest];
    }

    /** @param  list<int>  $numbers */
    private function pick(mixed $value, array $numbers, int $default): int
    {
        return is_numeric($value) && in_array((int) $value, $numbers, true) ? (int) $value : $default;
    }

    /**
     * Kopfzeile: Revision, Datum, Autor/Rolle, Weg, veröffentlicht. Keine Personenangaben über den Verlauf hinaus;
     * gelöschte Konten neutral.
     *
     * @param  array<string, string>  $authors
     * @return array<string, mixed>
     */
    private function header(TermRevision $revision, Term $term, array $authors): array
    {
        $von = $revision->author_label;
        if ($von === null && $revision->author_id !== null) {
            $von = array_key_exists($revision->author_id, $authors) ? $authors[$revision->author_id] : 'Gelöschtes Konto';
        }

        return [
            'revision' => $revision->revision,
            'art' => $revision->change_type,
            'am' => $revision->created_at->toIso8601String(),
            'von' => $von,
            'rolle' => $revision->actor_type,
            'quelle' => is_string($revision->context['via'] ?? null) ? $revision->context['via'] : null,
            'veroeffentlicht_am' => $revision->published_at?->toIso8601String(),
            'ist_veroeffentlicht' => $term->published_revision_id === $revision->id,
            'ist_aktuell' => $term->revision === $revision->revision,
        ];
    }

    /**
     * Ältere Abbilder (vor 0.13: `lifecycle_status`) auf das heutige Format bringen.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function normalize(array $snapshot): array
    {
        if (! array_key_exists('status', $snapshot) && array_key_exists('lifecycle_status', $snapshot)) {
            $snapshot['status'] = $snapshot['lifecycle_status'];
        }

        return $snapshot;
    }

    /**
     * Zeilen je Feld: Art (text, liste, wert), beide Werte, geändert ja/nein.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<array{key: string, feld: string, art: string, a: string|list<string>, b: string|list<string>, geaendert: bool}>
     */
    private function rows(array $a, array $b): array
    {
        $labels = TermController::LABELS + ['search_aliases' => 'Suchbegriffe (Aliase)', 'links' => 'Weitere Links', 'relations' => 'Beziehungen'];
        $names = $this->listNames();
        $rows = [];
        foreach ($labels as $key => $label) {
            if (in_array($key, self::LISTS, true)) {
                $va = $this->listOf($key, $a[$key] ?? [], $names);
                $vb = $this->listOf($key, $b[$key] ?? [], $names);
                $rows[] = ['key' => $key, 'feld' => $label, 'art' => 'liste', 'a' => $va, 'b' => $vb, 'geaendert' => $va !== $vb];

                continue;
            }
            $va = $this->text($a[$key] ?? null);
            $vb = $this->text($b[$key] ?? null);
            $rows[] = ['key' => $key, 'feld' => $label, 'art' => in_array($key, self::LONG, true) ? 'text' : 'wert', 'a' => $va, 'b' => $vb, 'geaendert' => $va !== $vb];
        }
        // Übersetzungen je Sprache und Feld
        $ta = (array) ($a['translations'] ?? []);
        $tb = (array) ($b['translations'] ?? []);
        foreach (Locale::translated() as $locale) {
            $la = (array) ($ta[$locale] ?? []);
            $lb = (array) ($tb[$locale] ?? []);
            foreach (TermController::TRANSLATION_LABELS as $field => $label) {
                $va = $this->text($la[$field] ?? null);
                $vb = $this->text($lb[$field] ?? null);
                $rows[] = ['key' => "translations.{$locale}.{$field}", 'feld' => $label.' ('.strtoupper($locale).')',
                    'art' => in_array($field, ['short_description', 'description'], true) ? 'text' : 'wert', 'a' => $va, 'b' => $vb, 'geaendert' => $va !== $vb];
            }
        }

        return $rows;
    }

    /** @return array{categories: array<string, string>, sources: array<string, string>} */
    private function listNames(): array
    {
        return [
            'categories' => Category::query()->withTrashed()->pluck('name', 'key')->map(fn ($n): string => (string) $n)->all(),
            'sources' => Source::query()->withTrashed()->get()->mapWithKeys(fn (Source $s): array => [(string) $s->key => $s->displayLabel()])->all(),
        ];
    }

    /**
     * @param  array{categories: array<string, string>, sources: array<string, string>}  $names
     * @return list<string>
     */
    private function listOf(string $key, mixed $value, array $names): array
    {
        $out = [];
        foreach ((array) $value as $item) {
            $out[] = match ($key) {
                'categories', 'sources' => array_key_exists((string) $item, $names[$key]) ? $names[$key][(string) $item] : (string) $item,
                'links' => trim(((string) (((array) $item)['title'] ?? '')).' '.((string) (((array) $item)['url'] ?? ''))),
                'relations' => (RelationType::tryFrom((string) (((array) $item)['type'] ?? ''))?->label() ?? (string) (((array) $item)['type'] ?? ''))
                    .': '.(Term::query()->find((string) (((array) $item)['term_id'] ?? ''))?->title() ?? '?'),
                default => is_scalar($item) ? (string) $item : (string) json_encode($item),
            };
        }
        sort($out);

        return $out;
    }

    private function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'ja' : 'nein',
            is_array($value) => implode('; ', array_map(fn ($i): string => is_scalar($i) ? (string) $i : (string) json_encode($i), $value)),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }
}
