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

/** Änderung an einem Begriff vorschlagen (#491): nur mit Scope «glossary:proposals.write». */
#[Name('glossary_propose_term_change')]
#[Title('Änderung vorschlagen')]
#[Description('Änderung oder Ergänzung eines bestehenden Begriffs vorschlagen (z. B. fehlender Hauptlink, Kurzbeschreibung, Beschreibung, Übersetzung). «term» = ID oder Slug eines veröffentlichten Begriffs, Entwürfe nur über die ID. Nur geänderte Felder angeben; landet in der Moderation.')]
#[IsReadOnly(false)]
#[IsIdempotent(false)]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class ProposeTermChange extends Tool
{
    public function shouldRegister(): bool
    {
        return ServiceScope::has(ProposeTerm::SCOPE);
    }

    public function handle(Request $request, ProposalService $proposals): Response|ResponseFactory
    {
        $token = ServiceScope::token();
        $deny = ServiceScope::deny(ProposeTerm::SCOPE, 'propose_term_change');
        if ($deny !== null || $token === null) {
            return $deny ?? Response::error('Token fehlt.');
        }
        $data = $request->validate(['term' => ['required', 'string', 'max:200'], 'changes' => ['required', 'array'], 'reason' => ['nullable', 'string', 'max:2000']]);
        $term = ProposalView::findForChange((string) $data['term']);
        if ($term === null) {
            return Response::error('Begriff «'.$data['term'].'» nicht gefunden.');
        }
        try {
            $proposal = $proposals->submit($term, (array) $data['changes'], isset($data['reason']) ? (string) $data['reason'] : null, null, $token->account, 'mcp');
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }
        ServiceScope::log('propose_term_change', ['proposal_id' => $proposal->id]);

        return Response::make(Response::text("Vorschlag Nr. {$proposal->number} zu «{$term->title()}» eingereicht (ID {$proposal->id}) – die Redaktion prüft ihn."))
            ->withStructuredContent(Untrusted::mark(['proposal' => ProposalView::of($proposal)], ['proposal.changes']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'term' => $schema->string()->description('ID oder Slug des Begriffs (Entwürfe nur ID)')->required(),
            'changes' => $schema->object()->description('Nur die Felder, die sich ändern')->required(),
            'reason' => $schema->string()->description('Begründung mit Quellen und Abrufdatum'),
        ];
    }
}
