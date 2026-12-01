<?php

namespace Tests\Feature;

use App\Glossary\GlossaryService;
use App\Search\SearchMisses;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Suchen ohne Treffer (X4, #285): ohne Personenbezug, Zähler, Auswertung, Löschfrist 90 Tage. */
class SucheOhneTrefferTest extends TestCase
{
    public function test_website_meldet_ohne_personenbezug(): void
    {
        $this->postJson('/suche/ohne-treffer', ['q' => '  Neue   Abkürzung '])->assertNoContent();
        $this->postJson('/suche/ohne-treffer', ['q' => 'neue abkürzung'])->assertNoContent();
        $this->postJson('/suche/ohne-treffer', ['q' => 'x'])->assertNoContent();   // zu kurz

        $rows = DB::table('search_misses')->get();
        $this->assertCount(1, $rows);
        $row = (array) $rows[0];
        $this->assertSame('neue abkürzung', $row['query']);
        $this->assertSame(2, (int) $row['count']);
        $this->assertSame(['id', 'query', 'count', 'first_seen_at', 'last_seen_at'], array_keys($row));   // keine Person, keine IP
    }

    public function test_api_meldet_nur_suchtext_ohne_filter(): void
    {
        $glossary = app(GlossaryService::class);
        $glossary->publish($glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung'], null, true), null);

        $this->getJson('/api/v1/terms?q=schulleitung&with_total=1')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/terms?q=xyz-fehlt&with_total=1')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/terms?q=abc-fehlt&status=historical&with_total=1')->assertJsonPath('meta.total', 0);

        $this->assertSame(['xyz-fehlt'], DB::table('search_misses')->pluck('query')->all());
    }

    public function test_auswertung_und_frist(): void
    {
        SearchMisses::record('alt');
        DB::table('search_misses')->update(['last_seen_at' => now()->subDays(91)]);
        SearchMisses::record('neu');

        $this->actingAs($this->admin())->get('/admin/suchen-ohne-treffer')
            ->assertInertia(fn (Assert $p) => $p->component('admin/search-misses')->has('eintraege', 2));
        $this->get('/admin/suchen-ohne-treffer')->assertOk();

        Artisan::call('glossary:loeschfristen');
        $this->assertSame(['neu'], DB::table('search_misses')->pluck('query')->all());

        $id = (int) DB::table('search_misses')->value('id');
        $this->delete("/admin/suchen-ohne-treffer/{$id}")->assertRedirect();
        $this->assertSame(0, DB::table('search_misses')->count());
    }

    public function test_keine_moeglichen_personendaten(): void
    {
        // #449: Mailadressen, Nummern und ganze Sätze werden nicht gespeichert
        foreach (['max.muster@schule.ch', '079 123 45 67', 'AHV 756.1234.5678.97', 'warum hat mein kind heute frei'] as $q) {
            $this->postJson('/suche/ohne-treffer', ['q' => $q])->assertNoContent();
        }
        $this->assertSame(0, DB::table('search_misses')->count());

        // Fachbegriffe mit wenigen Ziffern bleiben erlaubt
        $this->postJson('/suche/ohne-treffer', ['q' => 'Gemeinden 2030'])->assertNoContent();
        $this->postJson('/suche/ohne-treffer', ['q' => 'LP21 Modullehrplan'])->assertNoContent();
        $this->assertSame(['gemeinden 2030', 'lp21 modullehrplan'], DB::table('search_misses')->orderBy('query')->pluck('query')->all());
    }

    public function test_gesucht_erst_ab_mehreren_suchen(): void
    {
        SearchMisses::record('einmal');
        SearchMisses::record('zweimal');
        SearchMisses::record('zweimal');

        $this->actingAs($this->admin())->get('/admin/einsammeln')
            ->assertInertia(fn (Assert $p) => $p->component('admin/curation')
                ->has('gesucht', 1)->where('gesucht.0.suche', 'zweimal'));
    }

    public function test_auswertung_nur_mit_recht(): void
    {
        $this->actingAs($this->userWithRoles(['user'], 'u@example.org'))->get('/admin/suchen-ohne-treffer')->assertForbidden();
    }
}
