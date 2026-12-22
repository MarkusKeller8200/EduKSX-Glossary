<?php

namespace App\Mcp\Tools;

use App\Access\Service\ServiceAccountManager;
use App\Glossary\ApiPresenter;
use App\Glossary\PublicGlossary;
use App\Mcp\ServiceScope;
use App\Mcp\Untrusted;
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

/** Begriff in der Darstellung der eigenen Organisation (#491): nur mit Scope «glossary:terms.read». */
#[Name('glossary_get_term_for_organization')]
#[Title('Begriff in der Darstellung der Organisation')]
#[Description('Veröffentlichter Begriff mit den Anpassungen der Organisation dieses Servicekontos (eigene Abkürzung, Bezeichnung, Beschreibung, Aliase), wie /api/v1/org/terms/{id}.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class GetTermForOrganization extends Tool
{
    public function shouldRegister(): bool
    {
        return ServiceScope::has(ServiceAccountManager::ORG_SCOPE);
    }

    public function handle(Request $request, ApiPresenter $presenter, PublicGlossary $public): Response|ResponseFactory
    {
        $token = ServiceScope::token();
        $deny = ServiceScope::deny(ServiceAccountManager::ORG_SCOPE, 'get_term_for_organization');
        if ($deny !== null || $token === null) {
            return $deny ?? Response::error('Token fehlt.');
        }
        $organization = $token->account->organization;
        if ($organization === null) {
            return Response::error('Dieses Servicekonto gehört zu keiner Organisation.');
        }
        $data = $request->validate(['reference' => ['required', 'string', 'max:200']]);
        $term = $presenter->find((string) $data['reference']);
        if ($term === null) {
            return Response::error('Begriff «'.$data['reference'].'» ist nicht veröffentlicht oder existiert nicht.');
        }
        $o = $public->organizationOverrides($organization, (string) $term['id'])[(string) $term['id']] ?? null;
        ServiceScope::log('get_term_for_organization');
        $display = $o === null ? null : [
            'abbreviation' => $o->abbreviation_override,
            'name' => $o->name_override,
            'short_description' => $o->short_description_override,
            'description' => $o->description_override,
            'aliases' => $o->aliases_override ?? [],
        ];

        return Response::make(Response::text($display === null ? Format::detail($term) : Untrusted::text(Format::detail($term)."\n\nAnpassung der Organisation «{$organization->name}»: ".(string) json_encode(array_filter($display), JSON_UNESCAPED_UNICODE))))
            ->withStructuredContent(Untrusted::mark(['organization' => ['id' => $organization->id, 'name' => $organization->name], 'term' => $term, 'organization_display' => $display], ['organization.name', 'organization_display']));
    }

    /** @return array<string, mixed> */
    public function schema(JsonSchema $schema): array
    {
        return ['reference' => $schema->string()->description('ID, Slug oder Code des Permalinks')->required()];
    }
}
