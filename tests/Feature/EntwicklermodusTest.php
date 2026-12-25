<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\DeveloperMode;
use App\Support\Settings;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Entwicklermodus (#884, EduKSX-Architektur DS39): nur auf dev und test und nur mit dem Recht «system.develop». */
final class EntwicklermodusTest extends TestCase
{
    public function test_auf_dev_nur_mit_dem_recht(): void
    {
        $this->assertFreigabe(false);   // ohne Anmeldung

        $this->actingAs($this->admin());
        $this->assertFreigabe(false);

        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        $this->assertFreigabe(true);
    }

    public function test_ohne_zweiten_faktor_gesperrt(): void
    {
        $this->assertFalse(DeveloperMode::allowed($this->userWithRoles([Role::DEVELOPER], 'dev@example.org', twoFactor: false)));
    }

    public function test_auf_prod_auch_fuer_developer_aus(): void
    {
        $developer = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        $this->app->detectEnvironment(fn (): string => 'production');

        // «development» gilt mit APP_ENV=production nicht, wie im Entwicklungs-Sync
        foreach (['master', 'instance', 'development', ''] as $role) {
            config(['glossary.sync_role' => $role]);
            $this->assertFalse(DeveloperMode::allowed($developer), "Rolle «{$role}»");
        }

        // test läuft mit APP_ENV=production und ist an GLOSSARY_SYNC_ROLE zu erkennen
        config(['glossary.sync_role' => 'test']);
        $this->assertTrue(DeveloperMode::allowed($developer));
        $this->assertFalse(DeveloperMode::allowed(null));
    }

    public function test_lokal_in_docker_frei_und_nur_mit_der_datei_fuer_lokal(): void
    {
        $developer = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        config(['glossary.sync_role' => 'instance']);
        $this->app->detectEnvironment(fn (): string => 'local');
        $this->assertTrue(DeveloperMode::allowed($developer));

        // Nur compose.lokal.yaml setzt «local»; das Image und die Vorlage für den Betrieb bleiben auf «production»
        $this->assertMatchesRegularExpression('/^\s+APP_ENV: local$/m', (string) file_get_contents(base_path('docker/compose.lokal.yaml')));
        $this->assertStringNotContainsString('APP_ENV', (string) file_get_contents(base_path('docker/compose.yaml')));
        $this->assertStringContainsString('ENV APP_ENV=production', (string) file_get_contents(base_path('Dockerfile')));
    }

    public function test_einstellung_in_der_administration_schaltet_auf_prod_nichts_frei(): void
    {
        $developer = $this->userWithRoles([Role::DEVELOPER], 'dev@example.org');
        config(['glossary.sync_role' => 'instance']);
        $this->app->detectEnvironment(fn (): string => 'production');

        Settings::set($developer, ['sync.role' => 'test']);

        $this->assertSame('test', Settings::get('sync.role'));
        $this->assertFalse(DeveloperMode::allowed($developer));
    }

    private function assertFreigabe(bool $allowed): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('entwicklermodus', $allowed));
    }
}
