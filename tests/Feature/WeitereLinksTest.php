<?php

namespace Tests\Feature;

use App\Glossary\ExcelFormat;
use App\Glossary\GlossaryService;
use App\Models\Role;
use App\Models\Term;
use App\Proposals\ProposalService;
use Tests\TestCase;

/** Hauptlink und weitere Links je Begriff (#536). */
final class WeitereLinksTest extends TestCase
{
    private const ALT = 'http://www.zhlex.zh.ch/Erlass.html?Open&Ordnr=161';

    private const NEU = 'https://www.zh.ch/de/politik-staat/wahlen-abstimmungen/gemeindewahlen.html';

    private function begriff(): Term
    {
        return app(GlossaryService::class)->save(null, ['official_name' => 'Ersatzwahl', 'url' => self::ALT], null, true);
    }

    /** @return list<array{url: string, title: string|null}> */
    private function links(Term $term): array
    {
        return (array) (app(GlossaryService::class)->snapshot($term->refresh())['links'] ?? []);
    }

    public function test_ersetzter_hauptlink_bleibt_als_weiterer_link(): void
    {
        $term = app(GlossaryService::class)->save($this->begriff(), ['url' => self::NEU], null, true, null, 'updated', ['via' => 'excel']);

        $this->assertSame(self::NEU, $term->url);
        $this->assertSame([['url' => self::ALT, 'title' => null]], $this->links($term));
    }

    public function test_zum_hauptlink_machen_tauscht(): void
    {
        $glossary = app(GlossaryService::class);
        $term = $glossary->save($this->begriff(), ['links' => [['url' => self::NEU, 'title' => 'Gemeindewahlen']]], null, true);
        // Formular: neuer Hauptlink aus den weiteren Links, der bisherige rückt nach (explizit gesendet)
        $term = $glossary->save($term, ['url' => self::NEU, 'links' => [['url' => self::ALT, 'title' => '']]], null, true, null, 'updated', ['links_explicit' => true]);

        $this->assertSame(self::NEU, $term->url);
        $this->assertSame([['url' => self::ALT, 'title' => null]], $this->links($term));
    }

    public function test_ohne_links_bleibt_das_abbild_wie_bisher(): void
    {
        $this->assertArrayNotHasKey('links', app(GlossaryService::class)->snapshot($this->begriff()));
    }

    public function test_ungueltiger_link_wird_abgelehnt(): void
    {
        $this->expectExceptionMessage('http:// oder https://');
        app(GlossaryService::class)->save($this->begriff(), ['links' => [['url' => 'ftp://x', 'title' => null]]], null, true);
    }

    public function test_excel_spalte_weitere_links(): void
    {
        $links = ExcelFormat::links('Verordnung | https://a.example/x; https://b.example/y?a=1&b=2');
        $this->assertSame([
            ['url' => 'https://a.example/x', 'title' => 'Verordnung'],
            ['url' => 'https://b.example/y?a=1&b=2', 'title' => null],
        ], $links);
        $this->assertSame('Verordnung | https://a.example/x; https://b.example/y?a=1&b=2', ExcelFormat::linksText($links));

        $term = app(GlossaryService::class)->save($this->begriff(), ['links' => $links], null, true);
        $this->assertSame('Verordnung | https://a.example/x; https://b.example/y?a=1&b=2', ExcelFormat::row($term->refresh())['Weitere Links']);
    }

    public function test_api_liefert_links(): void
    {
        $glossary = app(GlossaryService::class);
        $term = $glossary->save($this->begriff(), ['links' => [['url' => self::NEU, 'title' => 'Gemeindewahlen']]], null, true);
        $glossary->publish($term, null);

        $this->getJson('/api/v1/terms/'.$term->slug)->assertOk()
            ->assertJsonPath('data.url', self::ALT)
            ->assertJsonPath('data.links', [['url' => self::NEU, 'title' => 'Gemeindewahlen']]);
    }

    public function test_vorschlag_mit_weiteren_links(): void
    {
        $glossary = app(GlossaryService::class);
        $term = $glossary->publish($this->begriff(), null);
        $user = $this->userWithRoles([Role::USER], 'vorschlag@example.org', twoFactor: false);
        $proposal = app(ProposalService::class)->submit($term->refresh(), ['links' => 'Gemeindewahlen | '.self::NEU], null, $user);
        $this->assertSame([['url' => self::NEU, 'title' => 'Gemeindewahlen']], $proposal->changes['links']);

        $this->actingAs($this->admin());
        $this->post("/admin/vorschlaege/{$proposal->id}/annehmen", ['felder' => ['links']])->assertRedirect();
        $this->assertSame([['url' => self::NEU, 'title' => 'Gemeindewahlen']], $this->links($term));
    }

    public function test_zusammenfuehren_behaelt_alle_links(): void
    {
        $glossary = app(GlossaryService::class);
        $a = $this->begriff();
        $b = $glossary->save(null, ['official_name' => 'Ersatzwahl (alt)', 'url' => self::NEU, 'links' => [['url' => 'https://c.example/z', 'title' => 'C']]], null, true);
        $merged = $glossary->merge($a, [$b], [], null, true);

        $this->assertSame(self::ALT, $merged->url);
        $this->assertSame([self::NEU, 'https://c.example/z'], array_column($this->links($merged), 'url'));
    }
}
