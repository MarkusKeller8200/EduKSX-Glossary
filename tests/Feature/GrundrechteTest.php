<?php

namespace Tests\Feature;

use App\Access\BasicRightRefused;
use App\Access\BasicRights;
use App\Models\Role;
use App\Proposals\ProposalService;
use App\Support\Settings;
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
        $this->assertSame(1, DB::table('user_audit')->where('action', 'rights.refused')->where('result', 'denied')->count());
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
        $this->assertSame(1, DB::table('user_audit')->where('action', 'rights.limit_exceeded')->count());
        $this->assertSame(0, DB::table('user_audit')->where('action', 'like', 'rights.%')->where('result', 'ok')->count());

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

    public function test_grundrechte_sind_einstellungen(): void
    {
        foreach (['propose', 'export', 'personal-display'] as $right) {
            $this->assertArrayHasKey(BasicRights::setting($right), Settings::DEFINITIONS);
            $this->assertTrue(BasicRights::enabled($right));
        }
    }
}
