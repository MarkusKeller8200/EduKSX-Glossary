<?php

namespace Tests\Feature;

use App\Models\Role;
use EduKSX\Core\Mail\MailConnection;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** E-Mail-Versand über den Core-Baustein (#657): Übernahme der bisherigen Einstellung, Umgebung, Endpunkte. */
class MailVerbindungTest extends TestCase
{
    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_10_000200_mail_einstellung_als_verbindung.php');
        $migration->up();
    }

    /** @param  array<string, mixed>  $override */
    private function legacy(array $override = []): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'mail.versand'], [
            'value' => json_encode($override + [
                'mailer' => 'smtp', 'host' => 'mail.infomaniak.com', 'port' => 465, 'scheme' => 'smtps',
                'username' => 'noreply@eduksx.ch', 'password' => Crypt::encryptString('Sehr-Geheim-123'),
                'from_address' => 'noreply@eduksx.ch', 'from_name' => 'EduKSX-Glossary',
                'verified_at' => '2026-12-01T10:00:00+01:00',
            ], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    public function test_bisherige_einstellung_wird_standard_verbindung_ohne_passwort_in_der_ausgabe(): void
    {
        $this->legacy();
        $this->migrate();

        $c = MailConnections::default();
        $this->assertInstanceOf(MailConnection::class, $c);
        $this->assertSame('smtp', $c->provider);
        $this->assertSame('mail.infomaniak.com', $c->host);
        $this->assertSame(465, $c->port);
        $this->assertSame('tls', $c->encryption);
        $this->assertSame('Sehr-Geheim-123', $c->secret('password'));
        $this->assertNotNull($c->verified_at);
        $this->assertStringNotContainsString('Sehr-Geheim-123', (string) DB::table('mail_connections')->value('credentials'));
        $this->assertStringNotContainsString('Sehr-Geheim-123', (string) json_encode($c->toPublicArray()));

        // nur einmal: ein zweiter Lauf legt nichts doppelt an
        $this->migrate();
        $this->assertSame(1, DB::table('mail_connections')->count());
    }

    public function test_starttls_und_nicht_lesbares_passwort(): void
    {
        $this->legacy(['port' => 587, 'scheme' => '', 'password' => 'kein-gueltiger-wert']);
        $this->migrate();

        $c = MailConnections::default();
        $this->assertInstanceOf(MailConnection::class, $c);
        $this->assertSame('starttls', $c->encryption);
        $this->assertSame('', $c->secret('password'));
        $this->assertNull($c->verified_at, 'ohne Passwort gilt die Verbindung nicht als geprüft');
    }

    public function test_ohne_bisherige_einstellung_keine_verbindung(): void
    {
        $this->migrate();
        $this->assertSame(0, DB::table('mail_connections')->count());
    }

    public function test_umgebung_hat_vorrang_und_sperrt_die_verwaltung(): void
    {
        config(['eduksx.mail.environment' => true]);
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));

        $this->assertTrue(MailConnections::locked());
        $this->getJson('/admin/system/mail-verbindungen')->assertOk()->assertJsonPath('locked', true);
        $this->postJson('/admin/system/mail-verbindungen', [
            'name' => 'SMTP', 'provider' => 'smtp', 'host' => 'mail.example.org', 'port' => 587, 'encryption' => 'starttls',
            'from_address' => 'noreply@example.org',
        ])->assertStatus(409);
    }

    public function test_ohne_geprufte_standard_verbindung_kein_versand_und_keine_registrierung(): void
    {
        config(['eduksx.mail.environment' => false, 'glossary.registration_open' => true]);
        $this->legacy(['verified_at' => null]);
        $this->migrate();

        $this->assertFalse(MailConnections::configured());
        $this->get('/registrieren')->assertNotFound();
    }

    public function test_verwaltung_nur_mit_recht_system(): void
    {
        $this->actingAs($this->admin());
        $this->getJson('/admin/system/mail-verbindungen')->assertForbidden();

        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'dev@example.org'));
        $this->getJson('/admin/system/mail-verbindungen')->assertOk()->assertJsonStructure(['locked', 'configured', 'connections']);
    }
}
