<?php

namespace App\Mcp\Tools;

use App\Mcp\ProposalView;
use App\Mcp\ServiceScope;
use App\Mcp\Untrusted;
use App\Proposals\ProposalService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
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

/** Neuen Begriff vorschlagen (#491): nur mit Scope «glossary:proposals.write»; landet in der Moderation. */
#[Name('glossary_propose_term')]
#[Title('Neuen Begriff vorschlagen')]
#[Description('Neuen Begriff als Vorschlag einreichen. Er landet in der Moderation und wird nie direkt sichtbar. Felder in «changes» wie POST /api/v1/proposals (z. B. official_abbreviation, official_name, short_description, description, url, categories, sources, translations, research_basis = ai_assisted). Quellen in «reason».')]
#[IsReadOnly(false)]
#[IsIdempotent(false)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeTerm extends Tool
{
    public const SCOPE = 'glossary:proposals.write';

    public function shouldRegister(): bool
    {
        return ServiceScope::has(self::SCOPE);
    }

    public function handle(Request $request, ProposalService $proposals): Response|ResponseFactory
    {
        $token = ServiceScope::token();
        $deny = ServiceScope::deny(self::SCOPE, 'propose_term');
        if ($deny !== null || $token === null) {
            return $deny ?? Response::error('Token fehlt.');
        }
        $data = $request->validate(['changes' => ['required', 'array'], 'reason' => ['nullable', 'string', 'max:2000']]);
        try {
            $proposal = $proposals->submit(null, (array) $data['changes'], isset($data['reason']) ? (string) $data['reason'] : null, null, $token->account, 'mcp');
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }
        ServiceScope::log('propose_term', ['proposal_id' => $proposal->id]);

        return Response::make(Response::text("Vorschlag Nr. {$proposal->number} eingereicht (ID {$proposal->id}) – die Redaktion prüft ihn."))
            ->withStructuredContent(Untrusted::mark(['proposal' => ProposalView::of($proposal)], ['proposal.changes']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'changes' => $schema->object()->description('Felder des neuen Begriffs; mindestens Abkürzung oder Bezeichnung')->required(),
            'reason' => $schema->string()->description('Begründung mit Quellen und Abrufdatum'),
        ];
    }
}
