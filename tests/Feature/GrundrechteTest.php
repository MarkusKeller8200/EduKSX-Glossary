<?php

namespace Tests\Feature;

use App\Access\BasicRightRefused;
use App\Access\BasicRights;
use App\Glossary\GlossaryService;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\TermUserOverride;
use App\Organizations\OrganizationService;
use App\Proposals\ProposalService;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Grundrechte abschaltbar (GK8) und mit Mengengrenze (GK9), Architektur KONZEPT-ROLLEN RO12 (#682). */
class GrundrechteTest extends TestCase
{
    private function neuerBegriff(): array
    {
        return ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel '.uniqid()];
    }

    public function test_abgeschaltetes_grundrecht_fehlt_allen_konten_sofort(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $developer = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $this->assertTrue($user->hasPermission('export'));

        Settings::set($developer, ['rights.export' => false]);

        $this->assertFalse($user->fresh()?->hasPermission('export'));
        $this->assertFalse($developer->fresh()?->hasPermission('export'));
        $this->assertTrue($user->fresh()?->hasPermission('propose'));
        // laufende Sitzung: Prüfung bei jedem Aufruf
        $this->actingAs($user)->get('/export')->assertForbidden();
        // Abschalten steht im Verlauf der Einstellungen
        $this->assertDatabaseHas('data_changes', ['subject_type' => 'settings', 'actor_id' => $developer->id]);
    }

    public function test_abgeschaltete_vorschlaege_werden_abgewiesen_und_protokolliert(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), ['rights.propose' => false]);

        try {
            app(ProposalService::class)->submit(null, $this->neuerBegriff(), null, $user);
            $this->fail('Vorschlag hätte abgewiesen werden müssen.');
        } catch (BasicRightRefused $e) {
            $this->assertSame(403, $e->status);
        }
        $this->assertSame(1, DB::table('security_events')->where('action', 'rights.refused')->where('result', 'denied')->count());
    }

    public function test_mengengrenze_fuer_vorschlaege(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), ['limits.proposals_per_day' => 2]);
        $service = app(ProposalService::class);
        $service->submit(null, $this->neuerBegriff(), null, $user);
        $service->submit(null, $this->neuerBegriff(), null, $user);

        foreach ([1, 2] as $attempt) {
            try {
                $service->submit(null, $this->neuerBegriff(), null, $user);
                $this->fail('Dritter Vorschlag hätte abgewiesen werden müssen.');
            } catch (BasicRightRefused $e) {
                $this->assertSame(429, $e->status);
            }
        }
        // nur die erste Überschreitung im Protokoll, die gewöhnliche Nutzung nicht
        $this->assertSame(1, DB::table('security_events')->where('action', 'rights.limit_exceeded')->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'like', 'rights.%')->where('result', 'ok')->count());

        // am nächsten Tag wieder möglich
        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $service->submit(null, $this->neuerBegriff(), null, $user);
    }

    public function test_mengengrenze_fuer_exporte(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), ['limits.exports_per_day' => 1]);
        $this->actingAs($user)->get('/export?format=csv')->assertOk();
        $this->actingAs($user)->get('/export?format=csv')->assertStatus(429);
    }

    public function test_eigene_daten_loeschen_und_zurueckziehen_auch_abgeschaltet(): void
    {
        // P9 Auflage 45: Abschalten nimmt niemandem die eigenen Daten
        $glossary = app(GlossaryService::class);
        $term = $glossary->publish($glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung'], null, true), null);
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        app(OrganizationService::class)->create($user, 'Schule Lea');
        $this->actingAs($user)->put("/begriffe/{$term->slug}/meine-darstellung", ['name_override' => 'Leitung'])->assertRedirect();
        $proposal = app(ProposalService::class)->submit(null, $this->neuerBegriff(), null, $user);
        $this->assertSame(1, TermUserOverride::query()->where('user_id', $user->id)->count());

        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), ['rights.personal_display' => false, 'rights.propose' => false]);
        $user = $user->fresh() ?? $user;
        $this->assertFalse($user->hasPermission('personal-display'));

        // Neues anlegen abgewiesen, Löschen und Zurückziehen gehen
        $this->actingAs($user)->put("/begriffe/{$term->slug}/meine-darstellung", ['name_override' => 'Neu'])->assertForbidden();
        $this->actingAs($user)->delete("/begriffe/{$term->slug}/meine-darstellung")->assertRedirect();
        $this->assertSame(0, TermUserOverride::query()->where('user_id', $user->id)->count());

        $this->actingAs($user)->get('/vorschlaege')->assertOk();
        $this->actingAs($user)->post("/vorschlaege/{$proposal->id}/zurueckziehen")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', Proposal::query()->findOrFail($proposal->id)->status);
        $this->actingAs($user)->get('/vorschlaege/neu')->assertForbidden();
    }

    public function test_schluessel_der_drosselung_ohne_kennung(): void
    {
        // P9 Auflage 53: Schlüssel gehasht, die Kennung des Kontos steht nicht im Zwischenspeicher
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        BasicRights::use('export', $user);
        $hashed = 'grundrecht:export:'.hash_hmac('sha256', $user->id, (string) config('app.key'));
        $this->assertTrue(Cache::has($hashed) || Cache::has($hashed.':timer'));
        $this->assertFalse(Cache::has('grundrecht:export:'.$user->id));
    }

    public function test_grundrechte_sind_einstellungen(): void
    {
        foreach (['propose', 'export', 'personal-display'] as $right) {
            $this->assertArrayHasKey(BasicRights::setting($right), Settings::DEFINITIONS);
            $this->assertTrue(BasicRights::enabled($right));
        }
    }
}
