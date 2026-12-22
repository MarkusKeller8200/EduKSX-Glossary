<?php

namespace App\Mcp\Tools;

use App\Glossary\GlossaryService;
use App\Mcp\ServiceScope;
use App\Mcp\Untrusted;
use App\Models\Term;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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
 * Arbeitsstand eines Begriffs lesen, auch Entwürfe (#491): nur mit Scope «glossary:term-drafts.read», damit eine KI
 * bestehende Einträge vervollständigen kann. Ohne Personendaten (Autor:innen fehlen im Abbild).
 */
#[Name('glossary_get_draft')]
#[Title('Arbeitsstand eines Begriffs')]
#[Description('Aktueller Arbeitsstand eines Begriffs mit allen Feldern, auch für Entwürfe und interne Notiz – nach ID oder Slug. Zum Vervollständigen über glossary_propose_term_change.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class GetDraft extends Tool
{
    public const SCOPE = 'glossary:term-drafts.read';   // bis 0.22 «glossary:terms.drafts», gilt bis 1.0 weiter (#725)

    public function shouldRegister(): bool
    {
        return ServiceScope::has(self::SCOPE);
    }

    public function handle(Request $request, GlossaryService $glossary): Response|ResponseFactory
    {
        $deny = ServiceScope::deny(self::SCOPE, 'get_draft');
        if ($deny !== null) {
            return $deny;
        }
        $data = $request->validate(['reference' => ['required', 'string', 'max:200']]);
        $term = Term::query()->whereNull('merged_into_id')->idOrSlug((string) $data['reference'])->first();
        if ($term === null) {
            return Response::error('Begriff «'.$data['reference'].'» nicht gefunden.');
        }
        ServiceScope::log('get_draft');
        $snapshot = $glossary->snapshot($term);
        $state = $term->published_revision_id === null ? 'Entwurf' : 'veröffentlicht, Revision '.$term->revision;

        return Response::make(Response::text(Untrusted::text("«{$term->title()}» ({$state}), ID {$term->id}.")))
            ->withStructuredContent(Untrusted::mark(['term' => $snapshot, 'published' => $term->published_revision_id !== null, 'research_basis' => $term->research_basis], ['term']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['reference' => $schema->string()->description('ID oder Slug')->required()];
    }
}
