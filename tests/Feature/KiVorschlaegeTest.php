<?php

namespace Tests\Feature;

use App\Access\Service\ServiceAccountManager;
use App\Enums\ResearchBasis;
use App\Glossary\GlossaryService;
use App\Models\Category;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\Source;
use App\Models\Term;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** KI-Recherche als Vorschläge (#588): alle Felder, Entwürfe, Kennzeichen KI, gesammelt übernehmen. */
final class KiVorschlaegeTest extends TestCase
{
    private GlossaryService $glossary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->glossary = app(GlossaryService::class);
        Category::query()->create(['key' => 'per', 'abbreviation' => 'PER', 'name' => 'Personal', 'label' => 'Personal']);
        Source::query()->create(['key' => 'vsa', 'abbreviation' => 'VSA', 'name' => 'Volksschulamt', 'label' => 'VSA']);
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        $manager = app(ServiceAccountManager::class);
        $owner = $this->userWithRoles([Role::ORG_ADMIN], 'org@example.org');
        $account = $manager->create($owner, 'KI', 'Recherche', ['glossary:proposals.create', 'glossary:proposals.read']);
        ['plain' => $plain] = $manager->createToken($owner, $account, 'Agent', 30);

        return ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json'];
    }

    public function test_neuer_begriff_mit_allen_feldern(): void
    {
        $id = (string) $this->postJson('/api/v1/proposals', ['changes' => [
            'official_abbreviation' => 'SSA', 'official_name' => 'Schulsozialarbeit', 'official_aliases' => 'SozA',
            'sources' => ['vsa'], 'categories' => ['per'], 'search_terms' => 'Sozialarbeit', 'note' => 'intern',
            'status' => 'current', 'valid_from' => '2026-08-01', 'is_active' => true,
            'translations' => ['fr' => ['name' => 'Travail social scolaire']], 'research_basis' => 'ai_assisted',
        ], 'reason' => 'Quelle: zh.ch'], $this->headers())->assertCreated()->json('id');

        $proposal = Proposal::query()->findOrFail($id);
        $this->assertSame(['SozA'], $proposal->changes['official_aliases']);
        $this->assertSame(['fr' => ['name' => 'Travail social scolaire']], $proposal->changes['translations']);

        $this->actingAs($this->admin());
        $this->post("/admin/vorschlaege/{$id}/annehmen", ['felder' => array_keys($proposal->changes)])->assertSessionHasNoErrors();
        $term = Term::query()->where('official_name', 'Schulsozialarbeit')->firstOrFail();
        $this->assertSame(ResearchBasis::AiAssisted->value, $term->research_basis);
        $this->assertSame('2026-08-01', $term->valid_from?->toDateString());
        $this->assertSame(['vsa'], $term->sources->pluck('key')->all());
        $this->assertSame('Travail social scolaire', $term->translations->firstWhere('locale', 'fr')?->name);
    }

    public function test_ungueltige_werte_werden_abgelehnt(): void
    {
        $headers = $this->headers();
        foreach ([
            ['sources' => ['gibtsnicht']],
            ['valid_from' => '01.08.2026'],
            ['status' => 'irgendwas'],
            ['translations' => ['xx' => ['name' => 'X']]],
            ['research_basis' => 'human_reviewed'],
        ] as $changes) {
            $this->postJson('/api/v1/proposals', ['changes' => ['official_name' => 'Test'] + $changes], $headers)->assertStatus(422);
        }
    }

    public function test_korrektur_an_entwurf_nur_ueber_id_und_uebersetzung_ergaenzt(): void
    {
        $draft = $this->glossary->save(null, ['official_abbreviation' => 'KLP', 'official_name' => 'Klassenlehrperson',
            'translations' => ['fr' => ['name' => 'Maître de classe']]], null, true);
        $headers = $this->headers();
        $this->postJson('/api/v1/proposals', ['term' => $draft->slug, 'changes' => ['url' => 'https://www.zh.ch/klp']], $headers)->assertNotFound();
        $id = (string) $this->postJson('/api/v1/proposals', ['term' => $draft->id, 'changes' => [
            'url' => 'https://www.zh.ch/klp', 'translations' => ['fr' => ['short_description' => 'Responsable de la classe']],
        ]], $headers)->assertCreated()->json('id');

        $this->actingAs($this->admin());
        $this->post("/admin/vorschlaege/{$id}/annehmen", ['felder' => ['url', 'translations']])->assertSessionHasNoErrors();
        $fr = $draft->refresh()->translations->firstWhere('locale', 'fr');
        $this->assertSame('Maître de classe', $fr?->name);   // bestehendes Feld bleibt
        $this->assertSame('Responsable de la classe', $fr?->short_description);
        $this->assertSame('https://www.zh.ch/klp', $draft->url);
    }

    public function test_nur_kennzeichen_ohne_aenderung_ist_kein_vorschlag(): void
    {
        $term = $this->glossary->publish($this->glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung'], null, true), null);
        $this->postJson('/api/v1/proposals', ['term' => $term->slug, 'changes' => ['official_name' => 'Schulleitung', 'research_basis' => 'ai_assisted']], $this->headers())
            ->assertStatus(422);
    }

    public function test_gesammelt_annehmen_und_ablehnen(): void
    {
        $headers = $this->headers();
        $ids = [];
        foreach (['Hauswart', 'Schulpflege', 'Lehrperson'] as $name) {
            $ids[] = (string) $this->postJson('/api/v1/proposals', ['changes' => ['official_name' => $name, 'short_description' => "Über {$name}"]], $headers)
                ->assertCreated()->json('id');
        }

        $this->actingAs($this->admin());
        $this->get('/admin/vorschlaege/sammeln')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('admin/proposals-bulk')->has('vorschlaege', 3)->has('konten', 1));

        $this->post('/admin/vorschlaege/sammeln', ['ids' => [$ids[0], $ids[1]], 'aktion' => 'annehmen', 'felder_aus' => [$ids[1] => ['short_description']]])
            ->assertSessionHasNoErrors();
        $this->assertSame('Über Hauswart', Term::query()->where('official_name', 'Hauswart')->value('short_description'));
        $this->assertSame('', (string) Term::query()->where('official_name', 'Schulpflege')->value('short_description'));
        $this->assertSame(0, Term::query()->whereNotNull('published_revision_id')->count());

        $this->post('/admin/vorschlaege/sammeln', ['ids' => [$ids[2]], 'aktion' => 'ablehnen'])->assertSessionHasErrors('begruendung');
        $this->post('/admin/vorschlaege/sammeln', ['ids' => [$ids[2]], 'aktion' => 'ablehnen', 'begruendung' => 'Gibt es schon.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', Proposal::query()->whereKey($ids[2])->value('status'));
    }

    public function test_moderator_ohne_recht_kein_zugriff(): void
    {
        $this->actingAs($this->userWithRoles([Role::USER], 'u@example.org'));
        $this->get('/admin/vorschlaege/sammeln')->assertForbidden();
    }
}
