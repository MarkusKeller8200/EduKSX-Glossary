<?php

namespace Tests\Feature;

use App\Access\Service\ServiceAccountManager;
use App\Candidates\AiResearcher;
use App\Candidates\CandidateService;
use App\Curation\SourceWatcher;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TermCandidate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Kandidaten: Langform und Fundstelle (#603), Punkte und Rauschen (#604), KI-Recherche (#605). */
final class KandidatenKiTest extends TestCase
{
    private const URL = 'https://vsa.example/seite';

    private function fromSource(string $text): void
    {
        app(SourceWatcher::class)->collect($text, self::URL);
    }

    public function test_quelle_liefert_langform_und_fundstelle_text_pruefen_nicht(): void
    {
        $this->fromSource('An jeder Schule gibt es die Schulsozialarbeit (SSA). Auskunft gibt die SSA.');
        $ssa = TermCandidate::query()->where('word', 'SSA')->firstOrFail();
        $this->assertSame('Schulsozialarbeit', $ssa->long_form);
        $this->assertSame(self::URL, $ssa->evidence[0]['url'] ?? null);
        $this->assertSame(['source'], $ssa->channels);

        // öffentliches Text prüfen: nur das Kürzel, keine Langform, keine Fundstelle
        $this->post('/text-pruefen', ['text' => 'Die Begabtenförderung (BGF) startet.'])->assertOk();
        $bgf = TermCandidate::query()->where('word', 'BGF')->firstOrFail();
        $this->assertNull($bgf->long_form);
        $this->assertNull($bgf->evidence);
        $this->assertSame(['public'], $bgf->channels);
    }

    public function test_rauschen_wird_nicht_gesammelt(): void
    {
        $this->fromSource('Kosten in CHF, Kanton ZH, Termin im MÄR, als PDF. Neu: die DaZ-Lektion (DaZ).');
        $this->assertSame([], TermCandidate::query()->whereIn('word', ['CHF', 'ZH', 'MÄR', 'PDF'])->pluck('word')->all());
        $this->assertTrue(CandidateService::noise('chf'));
        $this->assertFalse(CandidateService::noise('SSA'));
    }

    public function test_punkte_ueber_kanaele_sortieren_die_liste(): void
    {
        $this->post('/text-pruefen', ['text' => 'Die ABC und die XYZ.'])->assertOk();
        $this->fromSource('Neu ist die XYZ.');
        DB::table('search_misses')->insert(['query' => 'xyz', 'count' => 3, 'first_seen_at' => now(), 'last_seen_at' => now()]);

        $this->actingAs($this->admin())->get('/admin/kandidaten')->assertInertia(fn (Assert $p) => $p
            ->where('kandidaten.0.wort', 'XYZ')
            ->where('kandidaten.0.gesucht', 3)
            ->where('kandidaten.0.kanaele', ['text', 'public', 'source']));
    }

    public function test_ki_recherche_aus_ohne_einrichtung(): void
    {
        $this->artisan('glossary:ki-recherche')->expectsOutputToContain('KI-Recherche ist aus')->assertSuccessful();
    }

    public function test_ki_recherche_reicht_belegte_vorschlaege_ein(): void
    {
        $owner = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $manager = app(ServiceAccountManager::class);
        $account = $manager->create($owner, 'KI-Recherche', 'Kandidaten', ['glossary:proposals.create']);
        config(['glossary.ai_research' => ['enabled' => true, 'base_url' => 'https://ki.example/v1', 'api_key' => 'test', 'model' => 'modell',
            'service_account' => $account->id, 'limit' => 10]]);
        $this->fromSource('An jeder Schule gibt es die Schulsozialarbeit (SSA).');
        $this->fromSource('Die QQQ ist neu.');

        Http::fake(['ki.example/*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => '{"belegt": true, "bezeichnung": "Schulsozialarbeit", "kurzbeschreibung": "Beratung an der Schule.", "quelle": "'.self::URL.'", "zitat": "die Schulsozialarbeit (SSA)", "begruendung": "Definition im Text"}']]]])
            ->push(['choices' => [['message' => ['content' => '{"belegt": false}']]]])]);

        $rows = app(AiResearcher::class)->run();
        $this->assertCount(2, $rows);
        $proposal = Proposal::query()->where('service_account_id', $account->id)->firstOrFail();
        $this->assertSame('SSA', $proposal->changes['official_abbreviation']);
        $this->assertSame('ai_assisted', $proposal->changes['research_basis']);
        $this->assertSame('submitted', $proposal->status);
        $this->assertSame(0, TermCandidate::query()->whereNull('researched_at')->count());

        // erneuter Lauf: nichts mehr zu tun
        $this->assertSame([], app(AiResearcher::class)->run());
    }

    public function test_ki_quelle_ausserhalb_der_fundstellen_wird_verworfen(): void
    {
        $owner = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $account = app(ServiceAccountManager::class)->create($owner, 'KI', 'K', ['glossary:proposals.create']);
        config(['glossary.ai_research' => ['enabled' => true, 'base_url' => 'https://ki.example/v1', 'api_key' => 'test', 'model' => 'm',
            'service_account' => $account->id, 'limit' => 10]]);
        $this->fromSource('An jeder Schule gibt es die Schulsozialarbeit (SSA).');
        Http::fake(['ki.example/*' => Http::response(['choices' => [['message' => ['content' => '{"belegt": true, "bezeichnung": "Erfunden", "kurzbeschreibung": "x", "quelle": "https://anders.example"}']]]])]);

        $this->assertSame('nicht belegt', app(AiResearcher::class)->run()[0]['ergebnis']);
        $this->assertSame(0, Proposal::query()->count());
    }
}
