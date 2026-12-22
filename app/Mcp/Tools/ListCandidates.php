<?php

namespace App\Mcp\Tools;

use App\Candidates\CandidateService;
use App\Candidates\PersonalHints;
use App\Mcp\ServiceScope;
use App\Mcp\Untrusted;
use App\Models\TermCandidate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Kandidaten auflisten (#605, Variante B): für eine geplante KI-Aufgabe ausserhalb des Glossary, nur mit Scope
 * «glossary:candidates.read». Ohne Kommentare und Adressen der Meldenden – nur Wort, Punkte, Langform und Fundstellen
 * aus öffentlichen Quellen, ohne solche mit Anzeichen für Personendaten (#776).
 */
#[Name('glossary_list_candidates')]
#[Title('Kandidaten auflisten')]
#[Description('Fehlende Begriffe (Kandidaten), nach Punkten sortiert: Kürzel, Häufigkeit, Kanäle, Langform und Fundstellen aus öffentlichen Quellen. Zum Recherchieren und Vorschlagen über glossary_propose_term.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ListCandidates extends Tool
{
    public const SCOPE = 'glossary:candidates.read';

    public function shouldRegister(): bool
    {
        return ServiceScope::has(self::SCOPE);
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $deny = ServiceScope::deny(self::SCOPE, 'list_candidates');
        if ($deny !== null) {
            return $deny;
        }
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:50'], 'nur_mit_fundstelle' => ['nullable', 'boolean']]);
        $list = TermCandidate::query()->where('status', 'new')->where('kind', 'missing')->whereNull('term_id')
            ->when((bool) ($data['nur_mit_fundstelle'] ?? false), fn ($q) => $q->whereNotNull('evidence'))
            ->limit(1000)->get()->reject(fn (TermCandidate $c): bool => CandidateService::noise($c->word) || PersonalHints::in($c->word));
        $misses = DB::table('search_misses')->whereIn('query', $list->pluck('normalized')->unique()->values()->all())->pluck('count', 'query');
        $rows = $list->map(fn (TermCandidate $c): array => [
            'abbreviation' => $c->word,
            'score' => CandidateService::score($c, (int) ($misses[$c->normalized] ?? 0)),
            'count' => $c->count,
            'channels' => array_values(array_unique([$c->channel, ...($c->channels ?? [])])),
            'long_form' => $c->long_form !== null && PersonalHints::in($c->long_form) ? null : $c->long_form,
            'evidence' => PersonalHints::clean($c->evidence),
            'researched' => $c->researched_at !== null,
        ])->sortByDesc('score')->take((int) ($data['limit'] ?? 20))->values()->all();
        ServiceScope::log('list_candidates');

        return Response::make(Response::text(Untrusted::text(count($rows).' Kandidaten: '.implode(', ', array_column($rows, 'abbreviation')))))
            ->withStructuredContent(Untrusted::mark(['candidates' => $rows], ['candidates.*.abbreviation', 'candidates.*.long_form', 'candidates.*.evidence']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()->description('höchstens so viele (1–50, Vorgabe 20)'),
            'nur_mit_fundstelle' => $schema->boolean()->description('nur Kandidaten mit Fundstelle aus einer Quelle'),
        ];
    }
}
