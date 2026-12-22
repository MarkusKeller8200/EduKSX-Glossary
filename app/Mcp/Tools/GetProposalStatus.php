<?php

namespace App\Mcp\Tools;

use App\Mcp\ProposalView;
use App\Mcp\ServiceScope;
use App\Mcp\Untrusted;
use App\Models\Proposal;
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

/** Stand eines eigenen Vorschlags (#491): nur mit Scope «glossary:proposals.read». */
#[Name('glossary_get_proposal_status')]
#[Title('Stand eines Vorschlags')]
#[Description('Stand eines Vorschlags dieses Servicekontos (eingereicht, Rückfrage, angenommen, abgelehnt) nach seiner ID.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class GetProposalStatus extends Tool
{
    public const SCOPE = 'glossary:proposals.read';

    public function shouldRegister(): bool
    {
        return ServiceScope::has(self::SCOPE);
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $token = ServiceScope::token();
        $deny = ServiceScope::deny(self::SCOPE, 'get_proposal_status');
        if ($deny !== null || $token === null) {
            return $deny ?? Response::error('Token fehlt.');
        }
        $data = $request->validate(['id' => ['required', 'uuid']]);
        $proposal = Proposal::query()->whereKey((string) $data['id'])->where('service_account_id', $token->account->id)->first();
        if ($proposal === null) {
            return Response::error('Vorschlag nicht gefunden (nur Vorschläge dieses Servicekontos).');
        }
        ServiceScope::log('get_proposal_status');

        return Response::make(Response::text("Vorschlag Nr. {$proposal->number}: ".(Proposal::STATUS[$proposal->status] ?? $proposal->status).'.'))
            ->withStructuredContent(Untrusted::mark(['proposal' => ProposalView::of($proposal)], ['proposal.changes']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->description('ID des Vorschlags')->required()];
    }
}
