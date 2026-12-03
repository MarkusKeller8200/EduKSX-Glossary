<?php

namespace Tests\Feature;

use App\Curation\QualityCheck;
use App\Glossary\GlossaryService;
use App\Models\Category;
use App\Models\Role;
use App\Models\Source;
use App\Models\Term;
use App\Models\TermCandidate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Einsammeln Stufe 4 (#438): Quellen beobachten (E5/P4) und Paten je Kategorie (P3). */
final class EinsammelnStufe4Test extends TestCase
{
    private function term(string $abk, array $extra = []): Term
    {
        $glossary = app(GlossaryService::class);

        return $glossary->publish($glossary->save(null, ['official_abbreviation' => $abk, 'official_name' => "Begriff {$abk}"] + $extra, null, true), null);
    }

    public function test_quelle_beobachten_erster_lauf_aenderung_und_ausfall(): void
    {
        $source = Source::query()->create(['key' => 'vsa', 'name' => 'Volksschulamt', 'url' => 'https://vsa.example/seite']);
        $source->forceFill(['is_watched' => true])->save();
        $term = $this->term('SL', ['sources' => ['vsa']]);
        $due = $term->refresh()->review_due_at?->toDateString();

        Http::fake(['vsa.example/*' => Http::sequence()
            ->push('<html><body><p>Die SL leitet.</p><script>x()</script></body></html>')
            ->push('<html><body><p>Die SL leitet. Neu: die SSA berät.</p></body></html>')
            ->push('', 500)]);

        // 1. Lauf: nur Prüfsumme merken
        $this->artisan('glossary:quellen-beobachten')->assertSuccessful();
        $source->refresh();
        $this->assertSame('ok', $source->watch_status);
        $this->assertNotNull($source->watch_hash);
        $this->assertSame($due, $term->refresh()->review_due_at?->toDateString());

        // 2. Lauf: geändert → Begriff heute fällig, neues Kürzel als Kandidat
        $this->artisan('glossary:quellen-beobachten')->assertSuccessful();
        $this->assertSame('changed', $source->refresh()->watch_status);
        $this->assertSame(today()->toDateString(), $term->refresh()->review_due_at?->toDateString());
        $this->assertTrue(TermCandidate::query()->where('word', 'SSA')->exists());

        // 3. Lauf: nicht erreichbar → Prüfbedarf
        $this->artisan('glossary:quellen-beobachten')->assertSuccessful();
        $this->assertSame('unreachable', $source->refresh()->watch_status);
        $rule = collect(QualityCheck::run())->firstWhere('key', 'quelle-nicht-erreichbar');
        $this->assertSame(1, $rule['count']);
    }

    public function test_pate_setzen_und_monatlicher_hinweis(): void
    {
        $this->actingAs($this->admin());
        $moderator = $this->userWithRoles([Role::MODERATOR], 'pate@example.org');
        $user = $this->userWithRoles([Role::USER], 'leser@example.org');
        $category = Category::query()->create(['key' => 'per', 'name' => 'Personal', 'label' => 'Personal']);

        $this->get('/admin/listen')->assertInertia(fn (Assert $p) => $p
            ->where('paten', fn ($list): bool => collect($list)->pluck('id')->contains($moderator->id) && ! collect($list)->pluck('id')->contains($user->id)));
        $this->put("/admin/listen/kategorien/{$category->id}", ['name' => 'Personal', 'sponsor_id' => $user->id, 'lock_version' => 0])->assertSessionHasErrors('sponsor_id');
        $this->put("/admin/listen/kategorien/{$category->id}", ['name' => 'Personal', 'sponsor_id' => $moderator->id, 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->assertSame($moderator->id, $category->refresh()->sponsor_id);

        $term = $this->term('LP', ['categories' => ['per']]);
        Term::query()->whereKey($term->id)->toBase()->update(['review_due_at' => today()->subDay()->toDateString()]);
        Mail::fake();
        $this->artisan('glossary:paten-hinweis', ['--probelauf' => true])->expectsOutputToContain('pate@example.org: 1 fällig')->assertSuccessful();
        Mail::assertNothingSent();
    }
}
