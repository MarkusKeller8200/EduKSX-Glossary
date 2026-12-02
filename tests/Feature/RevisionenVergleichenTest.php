<?php

namespace Tests\Feature;

use App\Glossary\GlossaryService;
use App\Models\Category;
use App\Models\Role;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Zwei Revisionen eines Begriffs vergleichen (#529). */
final class RevisionenVergleichenTest extends TestCase
{
    private function begriff(?User $author = null): Term
    {
        $glossary = app(GlossaryService::class);
        Category::query()->create(['key' => 'fueh', 'name' => 'Führung']);
        Category::query()->create(['key' => 'pers', 'name' => 'Personal']);
        $term = $glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung',
            'description' => 'Leitet die Schule im Alltag.', 'categories' => ['fueh']], $author, true);
        $term = $glossary->publish($term, $author);                                               // V1 veröffentlicht
        $term = $glossary->save($term, ['description' => 'Leitet die Schule im pädagogischen Alltag.'], $author, true); // V2
        $term = $glossary->save($term, ['categories' => ['fueh', 'pers'], 'translations' => ['fr' => ['description' => 'Dirige l’école.']]], $author, true); // V3

        return $term;
    }

    /** @return array<string, array<string, mixed>> */
    private static function byKey(array $rows): array
    {
        return collect($rows)->keyBy('key')->all();
    }

    public function test_vorgabe_veroeffentlicht_gegen_entwurf_mit_unterschieden(): void
    {
        $editor = $this->userWithRoles([Role::MODERATOR], 'mod@example.org');
        $term = $this->begriff($editor);
        $response = $this->actingAs($editor)->get("/admin/begriffe/{$term->id}/vergleich")->assertOk();
        $page = $response->viewData('page');
        $this->assertNotFalse(json_encode($page), 'JSON: '.json_last_error_msg().' / '.substr((string) $response->getContent(), 0, 300));
        $response
            ->assertInertia(fn (Assert $p) => $p->component('admin/term-compare')
                ->where('a.revision', 1)->where('a.ist_veroeffentlicht', true)
                ->where('b.revision', 3)->where('b.ist_aktuell', true)
                ->has('revisionen', 3)
                ->where('zeilen', function ($zeilen): bool {
                    $z = self::byKey(collect($zeilen)->all());
                    $this->assertTrue($z['description']['geaendert']);
                    $this->assertSame('text', $z['description']['art']);
                    $this->assertSame(['Führung'], $z['categories']['a']);
                    $this->assertSame(['Führung', 'Personal'], $z['categories']['b']);
                    $this->assertTrue($z['translations.fr.description']['geaendert']);
                    $this->assertFalse($z['official_abbreviation']['geaendert']);

                    return true;
                }));
    }

    public function test_beliebige_revisionen_und_ohne_entwurf_die_beiden_letzten(): void
    {
        $editor = $this->userWithRoles([Role::MODERATOR], 'mod@example.org');
        $term = $this->begriff($editor);
        $this->actingAs($editor)->get("/admin/begriffe/{$term->id}/vergleich?a=2&b=3")
            ->assertInertia(fn (Assert $p) => $p->where('a.revision', 2)->where('b.revision', 3));
        // ungültige Auswahl → Vorgabe
        $this->get("/admin/begriffe/{$term->id}/vergleich?a=99&b=x")
            ->assertInertia(fn (Assert $p) => $p->where('a.revision', 1)->where('b.revision', 3));

        app(GlossaryService::class)->publish($term->refresh(), $editor);
        $this->get("/admin/begriffe/{$term->id}/vergleich")
            ->assertInertia(fn (Assert $p) => $p->where('a.revision', 2)->where('b.revision', 3));
    }

    public function test_aeltere_abbilder_ohne_autor(): void
    {
        $editor = $this->userWithRoles([Role::MODERATOR], 'mod@example.org');
        $term = $this->begriff($editor);
        // Abbild wie vor 0.13 (lifecycle_status) und Autor nicht mehr vorhanden
        $revision = DB::table('term_revisions')->where('term_id', $term->id)->where('revision', 1)->first();
        $snapshot = (array) json_decode((string) $revision?->snapshot, true);
        $snapshot['lifecycle_status'] = $snapshot['status'];
        unset($snapshot['status']);
        DB::table('term_revisions')->where('id', $revision?->id)->update(['snapshot' => json_encode($snapshot), 'author_id' => null, 'author_label' => null]);
        $this->actingAs($editor)->get("/admin/begriffe/{$term->id}/vergleich?a=1&b=2")
            ->assertInertia(fn (Assert $p) => $p->where('a.von', null)
                ->where('zeilen', fn ($zeilen): bool => self::byKey(collect($zeilen)->all())['status']['geaendert'] === false));
    }

    public function test_ohne_berechtigung_kein_zugriff(): void
    {
        $term = $this->begriff();
        $this->get("/admin/begriffe/{$term->id}/vergleich")->assertRedirect();
        $this->actingAs($this->userWithRoles([], 'leser@example.org'))
            ->get("/admin/begriffe/{$term->id}/vergleich")->assertForbidden();
    }
}
