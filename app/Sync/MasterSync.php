<?php

namespace App\Sync;

use App\Access\Audit;
use App\Glossary\GlossaryService;
use App\Models\Category;
use App\Models\Source;
use App\Models\Term;
use App\Models\User;
use App\Support\Settings;
use Closure;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Abgleich mit dem öffentlichen Glossary (Master, #180, docs/KONZEPT-ABGLEICH.md A1–A11).
 *
 * Holt über die öffentliche API v1 des Masters beim ersten Mal den Vollstand (`/exports`), danach den Change-Feed
 * (`/changes?since=`); dazu bei jedem Lauf Kategorien und Herkunft mit Reihenfolge und Farbe (A8). Master-Begriffe
 * behalten UUID und Permalink-Code (A2), sind hier schreibgeschützt (A3) und lassen sich ausblenden (A4): ausgeblendet
 * heisst lokal nicht veröffentlicht – damit gelten alle bestehenden Regeln für Website, Suche, API, Export, Index und
 * Permalink (A5). Ein Lauf ist eine Transaktion (A11); scheitert er, bleibt die Datenbank unverändert und der nächste
 * Lauf setzt beim letzten Cursor fort. Ein einzelner Begriff mit ungültigen Werten wird übersprungen und gemeldet.
 */
final class MasterSync
{
    /** Stand des Abgleichs (Cursor, letzter Lauf, Ergebnis) als interner Eintrag in `settings` (ohne Definition). */
    public const STATE_KEY = 'abgleich.state';

    /** Grösste Antwort des Masters (Vollstand). */
    public const MAX_BYTES = 50 * 1024 * 1024;

    /** Seiten des Change-Feeds je Lauf (je 500 Ereignisse); der Rest folgt im nächsten Lauf. */
    public const MAX_PAGES = 100;

    /** Eigene Listeneinträge stehen nach denen des Masters (A8). */
    public const LOCAL_LIST_OFFSET = 1000;

    /** @var array<string, true> im Lauf übernommene Begriffe (zum Veröffentlichen am Ende) */
    private array $touched = [];

    /** @var array{neu: int, geaendert: int, zurueckgezogen: int, zusammengefuehrt: int, listen: int, uebersprungen: int} */
    private array $counts = ['neu' => 0, 'geaendert' => 0, 'zurueckgezogen' => 0, 'zusammengefuehrt' => 0, 'listen' => 0, 'uebersprungen' => 0];

    /** @var list<string> */
    private array $problems = [];

    public function __construct(private readonly GlossaryService $glossary) {}

    /** Abgleich möglich? Nur mit der Rolle «Instanz»; Master und eigene Umgebungen gleichen nie ab (A1). */
    public static function available(): bool
    {
        return SyncRole::current() === SyncRole::INSTANCE;
    }

    public static function enabled(): bool
    {
        return self::available() && Settings::bool('abgleich.enabled');
    }

    /**
     * @return array{cursor: int|null, last_run_at: string|null, ok: bool|null, message: string|null, counts: array<string, int>}
     */
    public static function state(): array
    {
        $raw = DB::table('settings')->where('key', self::STATE_KEY)->value('value');
        $value = is_string($raw) ? json_decode($raw, true) : null;
        $value = is_array($value) ? $value : [];

        return [
            'cursor' => isset($value['cursor']) ? (int) $value['cursor'] : null,
            'last_run_at' => isset($value['last_run_at']) ? (string) $value['last_run_at'] : null,
            'ok' => isset($value['ok']) ? (bool) $value['ok'] : null,
            'message' => isset($value['message']) ? (string) $value['message'] : null,
            'counts' => array_map('intval', (array) ($value['counts'] ?? [])),
        ];
    }

    /** Beim nächsten Lauf wieder mit dem Vollstand beginnen (z. B. nach einem Wechsel des Masters). */
    public static function reset(): void
    {
        self::saveState(['cursor' => null] + self::state());
    }

    /**
     * Einen Lauf ausführen. $fetch holt einen Pfad (ab /api/v1/…) und liefert das JSON (Tests); sonst HTTP.
     *
     * @param  (Closure(string): array<mixed>)|null  $fetch
     * @return array{ok: bool, message: string, counts: array<string, int>}
     */
    public function run(?User $actor, ?Closure $fetch = null): array
    {
        if (! self::available()) {
            throw new RuntimeException('Den Abgleich mit dem Master gibt es nur mit der Rolle «Instanz».');
        }
        $state = self::state();
        $this->touched = [];
        $this->problems = [];
        try {
            $fetch ??= self::http(Settings::string('abgleich.master_url'));
            $cursor = $this->glossary->asMasterSync(fn (): int => DB::transaction(fn (): int => $this->apply($fetch, $state['cursor'])));
            $message = $this->summary();
            self::saveState(['cursor' => $cursor, 'last_run_at' => now()->toIso8601String(), 'ok' => true, 'message' => $message, 'counts' => $this->counts]);
            Audit::log($actor, null, 'abgleich.run', $this->counts + ['problems' => array_slice($this->problems, 0, 20)], 'ok', $actor === null ? 'Abgleich' : null);

            return ['ok' => true, 'message' => $message, 'counts' => $this->counts];
        } catch (Throwable $e) {
            $message = 'Abgleich fehlgeschlagen: '.self::describe($e).' Nichts übernommen; der nächste Lauf setzt beim letzten Stand fort.';
            self::saveState(['cursor' => $state['cursor'], 'last_run_at' => now()->toIso8601String(), 'ok' => false, 'message' => $message, 'counts' => []]);
            // fester Grund statt Meldungstext im Protokoll (#733); die Meldung steht im Stand des Abgleichs
            Audit::log($actor, null, 'abgleich.run', ['reason' => 'abgleich_failed', 'art' => class_basename($e)], 'failed', $actor === null ? 'Abgleich' : null);
            if (! $e instanceof RuntimeException && ! $e instanceof InvalidArgumentException) {
                report($e);
            }

            return ['ok' => false, 'message' => $message, 'counts' => []];
        }
    }

    /**
     * Master-Begriffe aus- bzw. einblenden (A4): Wahl der Instanz, mit wer/wann im Änderungsprotokoll. Ausgeblendet =
     * lokal nicht veröffentlicht; eingeblendet wird nur, was im Master veröffentlicht ist.
     *
     * @param  iterable<Term>  $terms
     * @return int Anzahl geänderter Begriffe
     */
    public function setHidden(iterable $terms, bool $hidden, ?User $actor): int
    {
        return $this->glossary->asMasterSync(fn (): int => DB::transaction(function () use ($terms, $hidden, $actor): int {
            $changed = 0;
            $publish = [];
            foreach ($terms as $term) {
                if (! $term->isFromMaster() || $term->merged_into_id !== null || $term->is_hidden === $hidden) {
                    continue;
                }
                $term->is_hidden = $hidden;
                $term->save();
                DataChanges::write('terms', $term->id, 'updated', ['is_hidden' => ['old' => ! $hidden, 'new' => $hidden]]);
                $changed++;
                if ($hidden) {
                    $this->glossary->unpublish($term, $actor);
                } elseif ($term->master_revision !== null) {
                    $publish[] = $term;
                }
            }
            if ($publish !== []) {
                $this->glossary->publishMany($publish, $actor);
            }

            return $changed;
        }));
    }

    /**
     * @param  Closure(string): array<mixed>  $fetch
     * @return int neuer Cursor
     */
    private function apply(Closure $fetch, ?int $cursor): int
    {
        $this->lists(Category::class, self::items($fetch('/api/v1/categories'), 'data'));
        $this->lists(Source::class, self::items($fetch('/api/v1/sources'), 'data'));

        if ($cursor === null) {
            $export = $fetch('/api/v1/exports?format=json');
            if (! isset($export['cursor'], $export['terms'])) {
                throw new RuntimeException('Vollstand des Masters ist unvollständig.');
            }
            $terms = self::items($export, 'terms');
            $ids = [];
            foreach ($terms as $t) {
                if ($this->upsert($t, false)) {
                    $ids[(string) $t['id']] = true;
                }
            }
            // Beziehungen erst, wenn alle Begriffe da sind
            foreach ($terms as $t) {
                if (isset($ids[(string) $t['id']]) && ((array) ($t['relations'] ?? [])) !== []) {
                    $this->upsert($t, true);
                }
            }
            // im Master nicht mehr veröffentlicht: hier zurückziehen (A7)
            foreach (Term::query()->where('origin', 'master')->current()->whereNotIn('id', array_keys($ids))->get() as $term) {
                $this->withdraw($term);
            }
            $cursor = (int) $export['cursor'];
        }

        $cursor = $this->changes($fetch, $cursor);

        // Übernommene und nicht ausgeblendete Begriffe in einem Datenstand veröffentlichen
        $publish = Term::query()->whereIn('id', array_keys($this->touched))->where('is_hidden', false)
            ->whereNotNull('master_revision')->whereNull('merged_into_id')->get();
        if ($publish->isNotEmpty()) {
            $this->glossary->publishMany($publish, null);
        }

        return $cursor;
    }

    /** @param  Closure(string): array<mixed>  $fetch */
    private function changes(Closure $fetch, int $since): int
    {
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $json = $fetch('/api/v1/changes?since='.$since.'&limit=500');
            foreach (self::items($json, 'data') as $event) {
                $id = (string) ($event['term_id'] ?? '');
                $action = (string) ($event['action'] ?? '');
                if ($action === 'published' && is_array($event['term'] ?? null)) {
                    $this->upsert((array) $event['term'], false);
                } elseif ($action === 'unpublished' && ($term = $this->masterTerm($id)) !== null) {
                    $this->withdraw($term);
                } elseif ($action === 'merged') {
                    $this->merged($id, (string) ($event['merged_into'] ?? ''));
                }
            }
            $meta = (array) ($json['meta'] ?? []);
            $since = max($since, (int) ($meta['next_cursor'] ?? $since));
            if (! (bool) ($meta['has_more'] ?? false)) {
                break;
            }
        }

        return $since;
    }

    /**
     * Begriff aus dem Master anlegen bzw. nachführen. Ohne $withRelations bleiben die Beziehungen, wie sie sind (der
     * Change-Feed liefert keine).
     *
     * @param  array<mixed>  $t
     */
    private function upsert(array $t, bool $withRelations): bool
    {
        $id = (string) ($t['id'] ?? '');
        if (! Str::isUuid($id)) {
            return false;
        }
        $term = Term::query()->find($id);
        if ($term !== null && ! $term->isFromMaster()) {
            // eigener Begriff mit derselben UUID (A9: sollte nicht vorkommen) – nie überschreiben
            $this->problem($t, 'eigener Begriff mit derselben ID');

            return false;
        }
        if ($term?->merged_into_id !== null) {
            return false;
        }
        $str = fn (string $key): ?string => isset($t[$key]) && is_scalar($t[$key]) && (string) $t[$key] !== '' ? (string) $t[$key] : null;
        $keys = fn (mixed $list): array => array_values(array_filter(array_map(fn (mixed $i): string => is_array($i) ? (string) ($i['key'] ?? '') : (string) $i, (array) $list)));
        $strings = fn (mixed $list): array => array_values(array_filter(array_map('strval', array_filter((array) $list, 'is_scalar'))));
        $values = [
            'official_abbreviation' => $str('official_abbreviation'),
            'official_name' => $str('official_name'),
            'short_description' => $str('short_description'),
            'description' => $str('description'),
            'url' => $str('url'),
            'official_aliases' => $strings($t['official_aliases'] ?? []),
            'alternative_aliases' => $strings($t['alternative_aliases'] ?? []),
            'search_terms' => implode('; ', $strings($t['search_terms'] ?? [])),
            'categories' => $keys($t['categories'] ?? []),
            'sources' => $keys($t['sources'] ?? []),
            'status' => $str('status') ?? 'current',
            'is_active' => (bool) ($t['is_active'] ?? true),
            'valid_from' => $str('valid_from'),
            'valid_until' => $str('valid_until'),
            'translations' => self::translations($t['translations'] ?? []),
            'links' => array_values(array_filter(array_map(fn (mixed $l): ?array => is_array($l) && is_string($l['url'] ?? null)
                ? ['url' => $l['url'], 'title' => is_string($l['title'] ?? null) ? $l['title'] : null] : null, (array) ($t['links'] ?? [])))),
        ];
        if ($withRelations) {
            $values['relations'] = [];
            foreach ((array) ($t['relations'] ?? []) as $r) {
                $target = is_array($r) ? (string) ($r['id'] ?? $r['term_id'] ?? '') : '';
                if (Str::isUuid($target) && Term::query()->whereKey($target)->exists()) {
                    $values['relations'][] = ['type' => (string) ($r['type'] ?? ''), 'term_id' => $target];
                }
            }
        }
        if ($term === null) {
            $values['id'] = $id;
            $values['code'] = $str('code') ?? '';
        }
        $before = $term?->revision;
        try {
            $saved = DB::transaction(fn (): Term => $this->glossary->save($term, $values, null, true, 'Abgleich', 'updated', ['via' => 'abgleich', 'links_explicit' => true]));
        } catch (InvalidArgumentException $e) {
            $this->problem($t, $e->getMessage());

            return false;
        }
        $research = $str('research_basis');
        $saved->forceFill([
            'origin' => 'master',
            'master_revision' => isset($t['revision']) ? (int) $t['revision'] : null,
            'synced_at' => now(),
            'research_basis' => in_array($research, ['ai_assisted', 'human_reviewed'], true) ? $research : null,
            'reviewed_at' => $research === 'human_reviewed' && $str('reviewed_at') !== null ? $str('reviewed_at') : null,
            'reviewed_by_id' => null,
        ]);
        if ($term === null) {
            // neu: je nach Art der Übernahme zuerst ausgeblendet (A6)
            $saved->is_hidden = Settings::string('abgleich.mode') !== 'show_new';
            $this->counts['neu']++;
        } elseif (! $withRelations && $saved->revision !== $before) {
            $this->counts['geaendert']++;
        }
        $saved->save();
        $this->touched[$id] = true;

        return true;
    }

    /** Im Master zurückgezogen: hier ebenfalls (A7); «ausgeblendet» bleibt, wie es ist. */
    private function withdraw(Term $term): void
    {
        $term->forceFill(['master_revision' => null, 'synced_at' => now()])->save();
        if ($term->published_revision_id !== null) {
            $this->glossary->unpublish($term, null);
            $this->counts['zurueckgezogen']++;
        }
    }

    /** Im Master zusammengeführt: Weiterleitung auf das Ziel, wenn es hier ist; sonst zurückziehen (A7). */
    private function merged(string $id, string $targetId): void
    {
        $term = $this->masterTerm($id);
        if ($term === null) {
            return;
        }
        $target = Str::isUuid($targetId) ? Term::query()->find($targetId) : null;
        if ($target === null || $target->id === $term->id) {
            $this->withdraw($term);

            return;
        }
        $this->glossary->followMerge($term, $target);
        $this->counts['zusammengefuehrt']++;
    }

    private function masterTerm(string $id): ?Term
    {
        if (! Str::isUuid($id)) {
            return null;
        }
        $term = Term::query()->find($id);

        return $term !== null && $term->isFromMaster() && $term->merged_into_id === null ? $term : null;
    }

    /**
     * Kategorien bzw. Herkunft des Masters mit Reihenfolge und Farbe (A8); eigene Einträge stehen danach.
     *
     * @param  class-string<Category|Source>  $model
     * @param  list<array<mixed>>  $items
     */
    private function lists(string $model, array $items): void
    {
        $position = 0;
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if (preg_match('/^[A-Za-z0-9_.-]{1,50}$/', $key) !== 1) {
                continue;
            }
            $position++;
            /** @var Category|Source $row */
            $row = $model::withTrashed()->firstOrNew(['key' => $key]);
            $text = fn (string $field, int $max): ?string => isset($item[$field]) && is_scalar($item[$field]) && (string) $item[$field] !== ''
                ? mb_substr((string) $item[$field], 0, $max) : null;
            $row->fill([
                'abbreviation' => $text('abbreviation', 30),
                'name' => $text('name', 255) ?? $key,
                'label' => $text('label', 60),
                'description' => $text('description', 2000),
                'url' => $text('url', 500),
                'color' => $text('color', 20),
                'sort_order' => min($position, self::LOCAL_LIST_OFFSET - 1),
            ]);
            $row->origin = 'master';
            if ($row->trashed()) {
                $row->restoreFromTrash();
            }
            if (! $row->exists || $row->isDirty()) {
                $row->save();
                $this->counts['listen']++;
            }
        }
        $model::query()->where('origin', 'local')->where('sort_order', '<', self::LOCAL_LIST_OFFSET)->increment('sort_order', self::LOCAL_LIST_OFFSET);
    }

    /**
     * Übersetzungen aus der API (nur bekannte Felder, leere weg).
     *
     * @return array<string, array<string, string|null>>
     */
    private static function translations(mixed $translations): array
    {
        $out = [];
        foreach ((array) $translations as $locale => $row) {
            if (! is_string($locale) || ! is_array($row)) {
                continue;
            }
            $fields = [];
            foreach (['abbreviation', 'name', 'short_description', 'description'] as $field) {
                $value = $row[$field] ?? null;
                $fields[$field] = is_scalar($value) && (string) $value !== '' ? (string) $value : null;
            }
            if (array_filter($fields) !== []) {
                $out[$locale] = $fields;
            }
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $json
     * @return list<array<mixed>>
     */
    private static function items(array $json, string $key): array
    {
        return array_values(array_filter((array) ($json[$key] ?? []), 'is_array'));
    }

    /** @param  array<mixed>  $t */
    private function problem(array $t, string $reason): void
    {
        $this->counts['uebersprungen']++;
        $label = (string) ($t['display_label'] ?? $t['abbreviation'] ?? $t['name'] ?? $t['id'] ?? '?');
        $this->problems[] = mb_substr($label, 0, 80).': '.mb_substr($reason, 0, 200);
    }

    private function summary(): string
    {
        $c = $this->counts;
        $text = "{$c['neu']} neu, {$c['geaendert']} geändert, {$c['zurueckgezogen']} zurückgezogen, {$c['zusammengefuehrt']} zusammengeführt, {$c['listen']} Listeneinträge nachgeführt";
        if ($this->problems !== []) {
            $text .= '; '.count($this->problems).' übersprungen ('.implode('; ', array_slice($this->problems, 0, 3)).')';
        }

        return $text.'.';
    }

    /** @return Closure(string): array<mixed> */
    private static function http(string $base): Closure
    {
        $base = rtrim($base, '/');
        if ($base === '' || ! PeerClient::validUrl($base) || (parse_url($base, PHP_URL_PATH) ?? '') !== '') {
            throw new RuntimeException('Adresse des Masters ist nicht erlaubt (https, ohne Pfad).');
        }
        if (parse_url($base, PHP_URL_HOST) === parse_url((string) config('app.url'), PHP_URL_HOST)) {
            throw new RuntimeException('Die Instanz kann nicht mit sich selbst abgleichen.');
        }

        return function (string $path) use ($base): array {
            $response = Http::acceptJson()->timeout(60)->withoutRedirecting()
                ->withHeaders(['User-Agent' => 'EduKSX-Glossary-Abgleich/'.config('glossary.version')])
                ->get($base.$path);
            if (! $response->successful()) {
                throw new RuntimeException('Master antwortet mit '.$response->status().'.');
            }
            if (strlen($response->body()) > self::MAX_BYTES) {
                throw new RuntimeException('Antwort des Masters ist grösser als 50 MB.');
            }
            $json = $response->json();
            if (! is_array($json)) {
                throw new RuntimeException('Antwort des Masters ist kein JSON.');
            }

            return $json;
        };
    }

    private static function describe(Throwable $e): string
    {
        return $e instanceof RuntimeException || $e instanceof InvalidArgumentException
            ? mb_substr($e->getMessage(), 0, 300)
            : PeerClient::describe($e);
    }

    /** @param  array<string, mixed>  $state */
    private static function saveState(array $state): void
    {
        DB::table('settings')->updateOrInsert(['key' => self::STATE_KEY], [
            'value' => json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => now(),
        ]);
    }
}
