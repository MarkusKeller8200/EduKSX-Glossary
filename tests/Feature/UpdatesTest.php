<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\Settings;
use App\Support\UpdateJobs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Hinweis auf neue Versionen (#176), Update aus der Administration (#177), automatische Updates (#178). */
class UpdatesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        File::deleteDirectory(UpdateJobs::dir());
        // Opt-in je Instanz (#740): Hinweis aus Core nur mit EDUKSX_UPDATE_CHECK=true
        config(['glossary.version' => '0.9.1', 'eduksx.version' => '0.9.1', 'eduksx.system.update_check' => true, 'glossary.update_key' => '']);
        Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v0.9.2'])]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(UpdateJobs::dir());
        parent::tearDown();
    }

    private function serviceActive(): void
    {
        File::ensureDirectoryExists(UpdateJobs::dir());
        file_put_contents(UpdateJobs::dir().'/stand.json', json_encode(['gemeldet' => now()->toIso8601String(), 'status' => 'bereit', 'meldung' => 'wartet']));
    }

    public function test_neue_version_wird_erkannt(): void
    {
        $status = UpdateJobs::status();

        $this->assertTrue($status['newer']);
        $this->assertSame('0.9.2', $status['latest']);
        $this->assertSame('patch', $status['kind']);
    }

    public function test_pruefung_ausgeschaltet_fragt_nicht_nach(): void
    {
        config(['eduksx.system.update_check' => false]);
        $this->assertNull(UpdateJobs::latest());
        $this->assertFalse(UpdateJobs::status()['enabled']);

        // Opt-in an, aber in den Einstellungen ausgeschaltet
        config(['eduksx.system.update_check' => true]);
        Settings::set($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'), ['updates.check' => false]);
        Settings::flush();
        $this->assertNull(UpdateJobs::latest());
        Http::assertNothingSent();
    }

    public function test_richtlinie_fuer_automatische_updates(): void
    {
        $this->assertSame('0.9.2', UpdateJobs::automaticTarget('0.9.1', '0.9.2', 'korrektur'));
        $this->assertNull(UpdateJobs::automaticTarget('0.9.1', '0.10.0', 'korrektur'));
        $this->assertSame('0.10.0', UpdateJobs::automaticTarget('0.9.1', '0.10.0', 'funktion'));
        $this->assertNull(UpdateJobs::automaticTarget('0.9.1', '1.0.0', 'funktion'));
        $this->assertNull(UpdateJobs::automaticTarget('0.9.1', '0.9.2', 'aus'));
        $this->assertNull(UpdateJobs::automaticTarget('0.9.2', '0.9.2', 'korrektur'));
    }

    public function test_update_aus_der_administration_legt_auftrag_ab(): void
    {
        $this->serviceActive();
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));

        $this->get('/admin/system')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('update.newer', true)->where('update.dienst', true));
        $this->post('/admin/system/update', ['ziel' => '0.9.2'])->assertSessionHasNoErrors();

        $this->assertSame('0.9.2', UpdateJobs::pending()['ziel'] ?? null);
        $this->assertStringNotContainsString('dev@example.org', (string) file_get_contents(UpdateJobs::dir().'/auftrag.json'));   // nur die Konto-ID (Auflage 249)
        $this->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('update.auftrag.angefordert_von', 'dev@example.org'));
        $requested = $this->securityEvents('system.update.requested');
        $this->assertCount(1, $requested);
        $this->assertSame('ok', $requested[0]->result);
        $this->assertNull($requested[0]->target_id);
        $this->post('/admin/system/update', ['ziel' => '0.9.2'])->assertSessionHasErrors('ziel');
    }

    public function test_ohne_dienst_oder_mit_falschem_schluessel_kein_auftrag(): void
    {
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        $this->post('/admin/system/update', ['ziel' => '0.9.2'])->assertSessionHasErrors('ziel');

        $this->serviceActive();
        config(['glossary.update_key' => 'richtig']);
        $this->post('/admin/system/update', ['ziel' => '0.9.2', 'schluessel' => 'falsch'])->assertSessionHasErrors('schluessel');
        $this->assertNull(UpdateJobs::pending());

        $this->post('/admin/system/update', ['ziel' => '0.9.2', 'schluessel' => 'richtig'])->assertSessionHasNoErrors();
        $this->assertNotNull(UpdateJobs::pending());
    }

    public function test_nur_mit_recht_system(): void
    {
        $this->serviceActive();
        $this->actingAs($this->admin());
        $this->post('/admin/system/update', ['ziel' => '0.9.2'])->assertForbidden();
    }

    public function test_automatisch_im_zeitfenster(): void
    {
        $this->serviceActive();
        DB::table('settings')->insert(['key' => 'updates.window', 'value' => json_encode((int) now()->format('G'))]);
        Settings::flush();

        $this->artisan('glossary:updates-pruefen')->assertSuccessful();
        $this->assertSame('0.9.2', UpdateJobs::pending()['ziel'] ?? null);
        $this->assertSame('automatisch', UpdateJobs::pending()['angefordert_von'] ?? null);
    }

    public function test_automatisch_aus(): void
    {
        $this->serviceActive();
        DB::table('settings')->insert([
            ['key' => 'updates.window', 'value' => json_encode((int) now()->format('G'))],
            ['key' => 'updates.policy', 'value' => json_encode('aus')],
        ]);
        Settings::flush();

        $this->artisan('glossary:updates-pruefen')->assertSuccessful();
        $this->assertNull(UpdateJobs::pending());
    }

    /** #766: Ohne das Recht auf Personen in Protokollen fehlt nur die Person, «automatisch» bleibt */
    public function test_eintrag_ohne_person(): void
    {
        $this->assertSame(['angefordert_von' => null, 'ziel' => '1.2.3'], UpdateJobs::withoutPerson(['ziel' => '1.2.3', 'angefordert_von' => 'lea@schule.example']));
        $this->assertSame(['angefordert_von' => null, 'ziel' => '1.2.3'], UpdateJobs::withoutPerson(['ziel' => '1.2.3']));
        $this->assertSame('automatisch', UpdateJobs::withoutPerson(['angefordert_von' => 'automatisch'])['angefordert_von']);
    }

    /** Auflage 249: Konto-ID statt E-Mail-Adresse, nach einem Jahr weg; Adressen aus früheren Versionen verschwinden sofort */
    public function test_protokoll_der_updates_mit_frist_und_ohne_adresse(): void
    {
        $dev = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $path = UpdateJobs::dir().'/protokoll.jsonl';
        $line = fn (string $by, int $days): string => json_encode(['ergebnis' => 'fertig', 'von' => 'ghcr.io/x:1', 'nach' => 'ghcr.io/x:2', 'start' => '', 'ende' => now()->subDays($days)->utc()->format('Y-m-d\TH:i:s\Z'), 'meldung' => 'ok', 'angefordert_von' => $by], JSON_UNESCAPED_SLASHES)."\n";
        File::ensureDirectoryExists(UpdateJobs::dir());
        file_put_contents($path, $before = $line('alt@example.org', 400).$line('lea@example.org', 300).$line((string) $dev->id, 200).$line('automatisch', 100));

        $this->actingAs($dev)->get('/admin/system')->assertInertia(fn (Assert $p) => $p->where('update.protokoll', fn ($rows): bool => collect($rows)->pluck('angefordert_von')->all()
            === ['automatisch', 'dev@example.org', 'nicht mehr bekannt', 'nicht mehr bekannt']));
        $this->artisan('glossary:loeschfristen', ['--trocken' => true])->assertSuccessful();
        $this->assertSame($before, file_get_contents($path));
        file_put_contents(UpdateJobs::dir().'/stand.json', json_encode(['gemeldet' => now()->toIso8601String(), 'status' => 'laeuft']));
        $this->assertSame(0, UpdateJobs::prune());   // der Update-Dienst schreibt gerade
        $this->assertSame($before, file_get_contents($path));

        file_put_contents(UpdateJobs::dir().'/stand.json', json_encode(['gemeldet' => now()->subDay()->toIso8601String(), 'status' => 'laeuft']));
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertSame(['automatisch', (string) $dev->id, null], array_column(UpdateJobs::history(), 'angefordert_von'));
        $this->assertStringNotContainsString('@', (string) file_get_contents($path));
        $this->assertSame(0, UpdateJobs::prune());
        $dev->delete();
        UpdateJobs::prune();
        $this->assertStringNotContainsString((string) $dev->id, (string) file_get_contents($path));
    }
}
