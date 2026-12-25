<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\DeveloperMode;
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

    private function assertFreigabe(bool $allowed): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p->where('entwicklermodus', $allowed));
    }
}
