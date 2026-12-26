<?php

namespace Tests\Feature;

use App\Glossary\GlossaryService;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Allgemeine Einstellungen (#106). */
class SettingsTest extends TestCase
{
    private function developer(): User
    {
        return $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
    }

    public function test_seite_zeigt_und_speichert_mit_protokoll(): void
    {
        $this->actingAs($dev = $this->developer());
        $this->get('/admin/einstellungen')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/settings')->has('einstellungen', count(Settings::DEFINITIONS))
            ->where('einstellungen.0.key', 'retention.inactive_months')->where('einstellungen.0.wert', 24));

        $this->put('/admin/einstellungen', ['werte' => ['source_check.months' => 6, 'privacy.draft_notice' => true, 'links.github_repo' => '']])
            ->assertRedirect();
        $this->assertSame(6, Settings::int('source_check.months'));
        $this->assertTrue(Settings::bool('privacy.draft_notice'));   // Vorgabe seit 1.0 aus (#576)
        $this->assertSame(3, DB::table('data_changes')->where('subject_type', 'settings')->where('actor_id', $dev->id)->count());
        $this->assertSame([], $this->securityEvents('settings.changed'));

        // wirkt: Prüfung, Datenschutz, Links
        $this->get('/admin/pruefung')->assertInertia(fn (Assert $p) => $p->where('monate', 6));
        $this->get('/datenschutz')->assertInertia(fn (Assert $p) => $p->where('entwurf', true));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('links.githubRepo', null));

        // zurück auf die Vorgabe: kein gespeicherter Eintrag mehr
        $this->put('/admin/einstellungen', ['werte' => ['source_check.months' => 12]])->assertRedirect();
        $this->assertDatabaseMissing('settings', ['key' => 'source_check.months']);
    }

    public function test_kofi_in_der_fusszeile(): void
    {
        config(['glossary.sponsor_url' => 'https://ko-fi.example/projekt']);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('links.sponsor', 'https://ko-fi.example/projekt'));

        $this->actingAs($this->developer());
        $this->put('/admin/einstellungen', ['werte' => ['links.sponsor_url' => 'http://unsicher.example']])->assertSessionHasErrors('werte');
        $this->put('/admin/einstellungen', ['werte' => ['links.sponsor_url' => '']])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('links.sponsor', null));
    }

    public function test_ungueltige_werte_abgewiesen(): void
    {
        $this->actingAs($this->developer());
        $this->put('/admin/einstellungen', ['werte' => ['retention.audit_years' => 0]])->assertSessionHasErrors('werte');
        $this->put('/admin/einstellungen', ['werte' => ['links.pages_url' => 'http://unsicher.example']])->assertSessionHasErrors('werte');
        $this->put('/admin/einstellungen', ['werte' => ['links.github_repo' => 'kein repo']])->assertSessionHasErrors('werte');
        $this->put('/admin/einstellungen', ['werte' => ['unbekannt' => 1]])->assertSessionHasErrors('werte');
        $this->assertSame(1, Settings::int('retention.audit_years'));
    }

    public function test_ohne_recht_nicht_erreichbar(): void
    {
        $this->actingAs($this->admin());
        $this->get('/admin/einstellungen')->assertForbidden();
        $this->put('/admin/einstellungen', ['werte' => ['publish.four_eyes' => true]])->assertForbidden();
    }

    public function test_vier_augen_prinzip(): void
    {
        $glossary = app(GlossaryService::class);
        Settings::set($this->developer(), ['publish.four_eyes' => true]);
        $author = $this->admin();
        $other = $this->userWithRoles([Role::ADMIN], 'admin2@example.org');
        $term = $glossary->save(null, ['official_abbreviation' => 'SL', 'official_name' => 'Schulleitung'], $author, true);

        $this->actingAs($author);
        $this->post("/admin/begriffe/{$term->id}/veroeffentlichen")->assertSessionHasErrors('veroeffentlichen');
        $this->assertNull($term->refresh()->published_revision_id);
        $this->post('/admin/begriffe/veroeffentlichen', ['ids' => [$term->id]])->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'Vier-Augen'));
        $this->assertNull($term->refresh()->published_revision_id);

        $this->actingAs($other);
        $this->post("/admin/begriffe/{$term->id}/veroeffentlichen")->assertRedirect();
        $this->assertNotNull($term->refresh()->published_revision_id);
    }

    /** Eine Änderung steht genau einmal im Protokoll der Seite (Audit) und einmal in der Historie (#693). */
    public function test_aenderung_genau_einmal_protokolliert(): void
    {
        $dev = $this->developer();
        Settings::set($dev, ['source_check.months' => 7]);

        $this->assertSame([], $this->securityEvents('settings.changed'));
        $this->assertSame(1, DB::table('data_changes')->where('subject_type', 'settings')->where('subject_id', 'source_check.months')->count());
    }

    /** Baustein aus eduksx/core (#523): Historie in data_changes, Audit wie bisher, Repository als Text mit Muster. */
    public function test_core_baustein_mit_historie_und_audit(): void
    {
        $dev = $this->developer();
        $this->assertSame(['links.github_repo'], Settings::set($dev, ['links.github_repo' => ' beispiel-schule/glossary ']));
        $this->assertSame('beispiel-schule/glossary', Settings::string('links.github_repo'));
        $this->assertSame('Administration', Settings::source('links.github_repo'));

        $this->assertDatabaseHas('data_changes', ['subject_type' => 'settings', 'subject_id' => 'links.github_repo', 'action' => 'updated']);
        $changes = json_decode((string) DB::table('data_changes')->where('subject_type', 'settings')->where('subject_id', 'links.github_repo')->latest('id')->value('changes'), true);
        $this->assertSame('beispiel-schule/glossary', $changes['value']['new'] ?? null);
        $this->assertSame([], $this->securityEvents('settings.changed'));   // OUT: Nachweis liegt in data_changes

        Settings::setSecret($dev, 'metrics.token', 'geheim-geheim-geheim');
        $this->assertSame('geheim-geheim-geheim', Settings::string('metrics.token'));
        $secret = json_decode((string) DB::table('data_changes')->where('subject_type', 'settings')->where('subject_id', 'metrics.token')->latest('id')->value('changes'), true);
        $this->assertSame('gesetzt', $secret['value']['new'] ?? null);
        $this->assertStringNotContainsString('geheim-geheim-geheim', (string) DB::table('data_changes')->where('subject_id', 'metrics.token')->value('changes'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Form «Besitzer/Repository».');
        Settings::set($dev, ['links.github_repo' => 'https://github.com/x/y']);
    }
}
