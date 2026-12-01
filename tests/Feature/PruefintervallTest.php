<?php

namespace Tests\Feature;

use App\Curation\QualityCheck;
use App\Curation\ReviewSchedule;
use App\Glossary\GlossaryService;
use App\Models\Category;
use App\Models\Role;
use App\Models\Term;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Prüfintervall mit «geprüft, unverändert» (#436, Konzept Einsammeln P2). */
final class PruefintervallTest extends TestCase
{
    /** @param  array<string, mixed>  $data */
    private function begriff(string $abbreviation, array $data = []): Term
    {
        $glossary = app(GlossaryService::class);

        return $glossary->publish($glossary->save(null, ['official_abbreviation' => $abbreviation, 'official_name' => "Name {$abbreviation}"] + $data, null, true), null);
    }

    /** @return array<string, int> */
    private function faellig(): array
    {
        $rule = collect(QualityCheck::run())->firstWhere('key', 'faellig');
        $this->assertIsArray($rule);

        return array_fill_keys(array_column($rule['items'], 'title'), 1) + ['_count' => $rule['count']];
    }

    public function test_neue_revision_setzt_naechste_pruefung_nach_vorgabe_und_kategorie(): void
    {
        $today = CarbonImmutable::today();
        $term = $this->begriff('SL');
        $this->assertSame($today->addMonthsNoOverflow(24)->toDateString(), $term->review_due_at?->toDateString());

        Category::query()->create(['key' => 'per', 'name' => 'Personal', 'review_interval_months' => 12]);
        Category::query()->create(['key' => 'sop', 'name' => 'Sonderpädagogik', 'review_interval_months' => 6]);
        $other = $this->begriff('SHP', ['categories' => ['per', 'sop']]);
        $this->assertSame(6, ReviewSchedule::months($other));
        $this->assertSame($today->addMonthsNoOverflow(6)->toDateString(), $other->review_due_at?->toDateString());

        // Änderung = neue Revision → Datum neu
        DB::table('terms')->where('id', $term->id)->update(['review_due_at' => '2020-01-01']);
        $term = app(GlossaryService::class)->save($term->refresh(), ['short_description' => 'Leitung der Schule'], null, true);
        $this->assertSame($today->addMonthsNoOverflow(24)->toDateString(), $term->review_due_at?->toDateString());
    }

    public function test_faellige_in_der_warteschlange_und_geprueft_unveraendert(): void
    {
        $due = $this->begriff('DUE');
        $this->begriff('OK');
        DB::table('terms')->where('id', $due->id)->update(['review_due_at' => CarbonImmutable::today()->subDay()->toDateString()]);
        // ohne Datum (Bestand): fällig 24 Monate nach der letzten Änderung
        $old = $this->begriff('ALT');
        DB::table('terms')->where('id', $old->id)->update(['review_due_at' => null, 'updated_at' => CarbonImmutable::now()->subMonths(25)]);

        $queue = $this->faellig();
        $this->assertSame(2, $queue['_count']);
        $this->assertArrayHasKey('DUE – Name DUE', $queue);
        $this->assertArrayHasKey('ALT – Name ALT', $queue);

        $revision = $due->refresh()->revision;
        $this->actingAs($this->userWithRoles([Role::MODERATOR], 'mod@example.org'))
            ->post("/admin/begriffe/{$due->id}/recherche-geprueft")->assertRedirect()
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'Geprüft, unverändert.') && str_contains($s, 'Nächste Prüfung am'));

        $due->refresh();
        $this->assertSame($revision, $due->revision, 'keine neue Revision');
        $this->assertSame(CarbonImmutable::today()->addMonthsNoOverflow(24)->toDateString(), $due->review_due_at?->toDateString());
        $this->assertSame(1, $this->faellig()['_count']);
        // im Verlauf sichtbar
        $changes = DB::table('data_changes')->where('subject_type', 'terms')->where('subject_id', $due->id)->pluck('changes')
            ->map(fn (mixed $c): array => (array) json_decode((string) $c, true));
        $this->assertTrue($changes->contains(fn (array $c): bool => isset($c['review_due_at'])));
        $this->get("/admin/begriffe/{$due->id}")->assertInertia(fn (Assert $p) => $p
            ->where('begriff.naechste_pruefung', $due->review_due_at?->toDateString()));
    }

    public function test_intervall_je_kategorie_in_den_listen(): void
    {
        $this->actingAs($this->userWithRoles([Role::ADMIN], 'admin@example.org'));
        $this->post('/admin/listen/kategorien', ['name' => 'Recht', 'review_interval_months' => 12])->assertRedirect();
        $category = Category::query()->where('name', 'Recht')->firstOrFail();
        $this->assertSame(12, $category->review_interval_months);

        $this->put("/admin/listen/kategorien/{$category->id}", ['name' => 'Recht', 'review_interval_months' => 0, 'lock_version' => $category->lock_version])
            ->assertSessionHasErrors('review_interval_months');
        $this->put("/admin/listen/kategorien/{$category->id}", ['name' => 'Recht', 'review_interval_months' => '', 'lock_version' => $category->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertNull($category->refresh()->review_interval_months);
        $this->get('/admin/listen')->assertInertia(fn (Assert $p) => $p->where('listen.kategorien.0.review_interval_months', null));
    }
}
