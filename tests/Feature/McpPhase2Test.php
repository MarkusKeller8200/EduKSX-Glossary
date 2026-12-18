<?php

namespace Tests\Feature;

use App\Access\Service\ServiceAccountManager;
use App\Glossary\GlossaryService;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\ServiceAccountAudit;
use App\Models\Term;
use App\Support\Settings;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** MCP-Server Phase 2 (#491): Token eines Servicekontos, Vorschläge, Stand, Arbeitsstand. */
final class McpPhase2Test extends TestCase
{
    private int $accounts = 0;

    private const HEADERS = ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-11-25'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['glossary.mcp_enabled' => true]);
        Settings::flush();
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes): string
    {
        $manager = app(ServiceAccountManager::class);
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev'.(++$this->accounts).'@example.org');
        $account = $manager->create($dev, 'KI '.implode(',', $scopes), 'Recherche', $scopes);

        return $manager->createToken($dev, $account, 'Agent', 30)['plain'];
    }

    /** @param  array<string, mixed>  $params */
    private function rpc(string $method, array $params = [], ?string $token = null): TestResponse
    {
        $headers = self::HEADERS + ($token === null ? [] : ['Authorization' => 'Bearer '.$token]);

        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], $headers);
    }

    /** @return list<string> */
    private function tools(?string $token = null): array
    {
        return collect($this->rpc('tools/list', [], $token)->assertOk()->json('result.tools'))->pluck('name')->sort()->values()->all();
    }

    public function test_werkzeuge_je_nach_token_und_scope(): void
    {
        $this->assertNotContains('glossary_propose_term', $this->tools());
        $tools = $this->tools($this->token(['glossary:proposals.create', 'glossary:proposals.read']));
        $this->assertContains('glossary_propose_term', $tools);
        $this->assertContains('glossary_propose_term_change', $tools);
        $this->assertContains('glossary_get_proposal_status', $tools);
        $this->assertNotContains('glossary_get_draft', $tools);
        $this->assertContains('glossary_get_draft', $this->tools($this->token(['glossary:term-drafts.read'])));

        $this->rpc('tools/list', [], 'glossary_sa_ungueltig')->assertStatus(401);
    }

    public function test_vorschlag_ueber_mcp_landet_in_der_moderation(): void
    {
        $token = $this->token(['glossary:proposals.create', 'glossary:proposals.read']);
        $this->rpc('tools/call', ['name' => 'glossary_propose_term', 'arguments' => [
            'changes' => ['official_abbreviation' => 'SSA', 'official_name' => 'Schulsozialarbeit', 'research_basis' => 'ai_assisted'],
            'reason' => 'Quelle: zh.ch',
        ]], $token)->assertOk()->assertJsonPath('result.isError', false);

        $proposal = Proposal::query()->firstOrFail();
        $this->assertSame('submitted', $proposal->status);
        $this->assertSame(0, Term::query()->count());

        $this->rpc('tools/call', ['name' => 'glossary_get_proposal_status', 'arguments' => ['id' => $proposal->id]], $token)
            ->assertOk()->assertJsonPath('result.structuredContent.proposal.status', 'submitted');

        // Protokoll ohne Eingaben (M9)
        $log = ServiceAccountAudit::query()->where('action', 'mcp.propose_term')->firstOrFail();
        $this->assertSame(['proposal_id' => $proposal->id], $log->details);
    }

    public function test_aenderung_an_entwurf_und_arbeitsstand_lesen(): void
    {
        $draft = app(GlossaryService::class)->save(null, ['official_abbreviation' => 'KLP', 'official_name' => 'Klassenlehrperson', 'note' => 'intern'], null, true);
        $reader = $this->token(['glossary:term-drafts.read']);
        $this->rpc('tools/call', ['name' => 'glossary_get_draft', 'arguments' => ['reference' => $draft->id]], $reader)
            ->assertOk()->assertJsonPath('result.structuredContent.term.note', 'intern')->assertJsonPath('result.structuredContent.published', false);

        $writer = $this->token(['glossary:proposals.create']);
        $this->rpc('tools/call', ['name' => 'glossary_propose_term_change', 'arguments' => [
            'term' => $draft->id, 'changes' => ['url' => 'https://www.zh.ch/klp'],
        ]], $writer)->assertOk()->assertJsonPath('result.isError', false);
        $this->assertSame($draft->id, Proposal::query()->value('term_id'));

        // ohne Scope: Werkzeug verweigert
        $denied = $this->rpc('tools/call', ['name' => 'glossary_get_draft', 'arguments' => ['reference' => $draft->id]], $writer);
        $this->assertNull($denied->json('result.structuredContent.term'));
    }
}
