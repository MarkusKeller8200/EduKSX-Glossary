<?php

namespace Tests\Feature;

use App\Models\Role;
use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\System\SystemChecks;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Prüfung der Konfiguration (#196): Befehl glossary:pruefen und Systemseite, ohne Werte von Geheimnissen. */
class ConfigCheckTest extends TestCase
{
    /** @param  list<SystemCheck>  $checks */
    private function ergebnis(array $checks, string $pruefung): string
    {
        foreach ($checks as $c) {
            if (str_starts_with($c->name, $pruefung)) {
                return $c->status;
            }
        }
        $this->fail("Prüfung «{$pruefung}» fehlt.");
    }

    public function test_betrieb_mit_unsicheren_werten_meldet_fehler(): void
    {
        config(['app.env' => 'production', 'app.debug' => true, 'app.url' => 'http://glossary.example.ch', 'session.secure' => false]);
        $checks = SystemChecks::run();

        $this->assertSame(SystemCheck::ERROR, $this->ergebnis($checks, 'Fehleranzeige'));
        $this->assertSame(SystemCheck::ERROR, $this->ergebnis($checks, 'Adresse'));
        $this->assertSame(SystemCheck::ERROR, $this->ergebnis($checks, 'Sichere Cookies'));
        $this->assertTrue(SystemChecks::hasErrors($checks));
        $this->artisan('glossary:pruefen')->assertExitCode(1);
    }

    public function test_fehlender_mailversand_ist_eine_warnung(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://glossary.example.ch', 'session.secure' => true, 'mail.default' => 'log']);
        $checks = SystemChecks::run();

        $this->assertSame(SystemCheck::WARNING, $this->ergebnis($checks, 'Versand eingerichtet'));
        $this->assertSame(SystemCheck::OK, $this->ergebnis($checks, 'Adresse'));
        $this->assertSame(SystemCheck::OK, $this->ergebnis($checks, 'Datenbank erreichbar'));
    }

    public function test_halb_eingerichteter_dienst_ist_eine_warnung_ohne_geheimnis(): void
    {
        config(['eduksx.spam.turnstile.site_key' => 'site', 'eduksx.spam.turnstile.secret' => '', 'services.microsoft.client_secret' => 'sehr-geheim']);
        $checks = SystemChecks::run();

        $this->assertSame(SystemCheck::WARNING, $this->ergebnis($checks, 'Spam-Schutz'));
        $this->assertStringNotContainsString('sehr-geheim', json_encode($checks, JSON_THROW_ON_ERROR));
    }

    public function test_systemseite_zeigt_pruefung(): void
    {
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        $this->get('/admin/system')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/system')
            ->has('pruefung')
            ->where('pruefung.0.area', 'Anwendung'));
    }
}
