<?php

namespace Tests\Feature;

use App\Curation\QualityCheck;
use App\Glossary\GlossaryService;
use App\Models\Term;
use App\Models\TermCandidate;
use App\Statistics\Usage;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Einsammeln Stufe 3 (#437): Text prüfen öffentlich (E2), «Hilfreich?» (P5), Aufrufe je Begriff (P6). */
final class EinsammelnStufe3Test extends TestCase
{
    private function published(string $abk, string $name): Term
    {
        $glossary = app(GlossaryService::class);

        return $glossary->publish($glossary->save(null, ['official_abbreviation' => $abk, 'official_name' => $name, 'short_description' => "Kurz {$name}"], null, true), null);
    }

    public function test_text_pruefen_ohne_anmeldung_zaehlt_nur_kuerzel(): void
    {
        $this->published('SL', 'Schulleitung');
        $this->get('/text-pruefen')->assertOk()->assertInertia(fn (Assert $p) => $p->component('text-check')->where('maxLaenge', 20000));

        $this->post('/text-pruefen', ['text' => 'Die SL informiert über das neue XYZ-Projekt und die ABCD.'])
            ->assertOk()->assertInertia(fn (Assert $p) => $p->component('text-check')
            ->where('ergebnis.found.0.text', 'SL')
            ->where('ergebnis.unknown', fn ($u): bool => collect($u)->pluck('text')->contains('ABCD')));
        $candidate = TermCandidate::query()->where('word', 'ABCD')->firstOrFail();
        $this->assertSame('text', $candidate->channel);
        // der Text selbst wird nirgends gespeichert
        $this->assertSame(0, TermCandidate::query()->where('word', 'like', '%informiert%')->count());

        $this->post('/text-pruefen', ['text' => str_repeat('a', 20001)])->assertSessionHasErrors('text');
    }

    public function test_hilfreich_zaehlt_ohne_personenbezug_und_ergibt_pruefbedarf(): void
    {
        $term = $this->published('LP', 'Lehrperson');
        foreach ([false, false, false, true] as $hilfreich) {
            $this->post("/begriffe/{$term->slug}/rueckmeldung", ['hilfreich' => $hilfreich])->assertRedirect();
        }
        $this->assertSame(['aufrufe' => 0, 'hilfreich_ja' => 1, 'hilfreich_nein' => 3, 'tage' => 180], Usage::forTerm((string) $term->code));
        $this->assertSame(['id', 'day', 'channel', 'metric', 'subject', 'count'], array_keys((array) DB::table('usage_counts')->first()));

        $rule = collect(QualityCheck::run())->firstWhere('key', 'rueckmeldung-negativ');
        $this->assertSame(1, $rule['count']);

        $this->post('/begriffe/gibt-es-nicht/rueckmeldung', ['hilfreich' => true])->assertNotFound();
    }

    public function test_aufrufe_und_rueckmeldung_fuer_die_redaktion(): void
    {
        $term = $this->published('KLP', 'Klassenlehrperson');
        $this->get("/begriffe/{$term->slug}")->assertOk();
        $this->actingAs($this->admin())->get("/admin/begriffe/{$term->id}")
            ->assertInertia(fn (Assert $p) => $p->where('begriff.nutzung.aufrufe', 1));
    }
}
