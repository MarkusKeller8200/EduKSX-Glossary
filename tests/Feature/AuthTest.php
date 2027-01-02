<?php

namespace Tests\Feature;

use App\Glossary\TwoFactor;
use App\Http\Middleware\PseudonymousThrottle;
use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Lokaler Admin von Beginn an (DEC-014): ohne Anmeldung keine Administration. */
class AuthTest extends TestCase
{
    public function test_administration_verlangt_anmeldung(): void
    {
        $this->get('/admin')->assertRedirect('/anmelden');
    }

    public function test_keine_registrierung(): void
    {
        $this->get('/registrieren')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_anmelden_mit_zweitem_faktor_und_abmelden(): void
    {
        $this->admin();

        $this->post('/anmelden', ['email' => 'Admin@Example.org', 'password' => 'ein-langes-Test-Passwort-1'])
            ->assertRedirect('/anmelden/code');
        $this->assertGuest();

        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/anmelden/code', ['code' => Totp::code(self::TOTP_SECRET)])->assertRedirect('/admin');
        $this->assertAuthenticated();
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/dashboard')
            ->where('stats.terms', 0)->where('stats.published', 0));

        $this->post('/abmelden')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_code_abfrage_nur_nach_passwort(): void
    {
        $this->get('/anmelden/code')->assertRedirect('/anmelden');
    }

    public function test_code_abfrage_zeigt_konto_und_laesst_abbrechen(): void
    {
        $this->admin();
        $this->post('/anmelden', ['email' => 'admin@example.org', 'password' => 'ein-langes-Test-Passwort-1']);

        $this->get('/anmelden/code')->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/two-factor')
            ->where('konto', 'admin@example.org'));

        // anderes Konto (#440): Schritt 2 ist danach nicht mehr erreichbar
        $this->post('/anmelden/code/abbrechen')->assertRedirect('/anmelden');
        $this->get('/anmelden/code')->assertRedirect('/anmelden');
        $this->post('/anmelden/code', ['code' => Totp::code(self::TOTP_SECRET)])->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_ohne_zweiten_faktor_zuerst_einrichten(): void
    {
        $user = User::query()->create(['name' => 'Neu', 'email' => 'neu@example.org', 'password' => 'ein-langes-Test-Passwort-4']);
        $user->roles()->attach(Role::byKey(Role::ADMIN)->id);

        $this->post('/anmelden', ['email' => 'neu@example.org', 'password' => 'ein-langes-Test-Passwort-4'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/konto/zwei-faktor');
        $this->get('/admin/begriffe')->assertRedirect('/konto/zwei-faktor');

        $this->get('/konto/zwei-faktor')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('account/two-factor')->where('eingerichtet', false)->has('schluessel'));
        $secret = (string) $user->refresh()->two_factor_secret;

        $this->post('/konto/zwei-faktor', ['code' => '123'])->assertSessionHasErrors('code');
        $this->post('/konto/zwei-faktor', ['code' => Totp::code($secret)])
            ->assertRedirect('/konto/zwei-faktor')
            ->assertSessionHas('recovery_codes');
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->get('/admin')->assertOk();
    }

    public function test_neue_wiederherstellungscodes_nur_mit_code(): void
    {
        Mail::fake();
        config(['mail.default' => 'array']);
        $user = $this->admin();
        $this->actingAs($user);
        $vorher = $user->two_factor_recovery_codes;

        // #446: ohne bzw. mit falschem Code keine neuen Codes
        $this->post('/konto/zwei-faktor/codes')->assertSessionHasErrors('code');
        $this->post('/konto/zwei-faktor/codes', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertSame($vorher, $user->refresh()->two_factor_recovery_codes);

        $this->post('/konto/zwei-faktor/codes', ['code' => Totp::code(self::TOTP_SECRET)])
            ->assertRedirect('/konto/zwei-faktor')->assertSessionHas('recovery_codes');
        $this->assertNotSame($vorher, $user->refresh()->two_factor_recovery_codes);
    }

    public function test_wiederherstellungscode_gilt_einmal(): void
    {
        $user = $this->admin();
        $codes = app(TwoFactor::class)->newRecoveryCodes($user);

        $this->post('/anmelden', ['email' => 'admin@example.org', 'password' => 'ein-langes-Test-Passwort-1']);
        $this->post('/anmelden/code', ['code' => strtolower($codes[0])])->assertRedirect('/admin');
        $this->post('/abmelden');

        $this->post('/anmelden', ['email' => 'admin@example.org', 'password' => 'ein-langes-Test-Passwort-1']);
        $this->post('/anmelden/code', ['code' => $codes[0]])->assertSessionHasErrors('code');
        $this->assertCount(7, $user->refresh()->two_factor_recovery_codes ?? []);
    }

    /** Vor #692 gespeicherte Codes (Hash ohne Bindestrich, Grossbuchstaben) gelten mit Core weiter. */
    public function test_frueher_gespeicherte_wiederherstellungscodes_gelten_weiter(): void
    {
        $user = $this->admin();
        $user->forceFill(['two_factor_recovery_codes' => [Hash::make('ABCDE12345'), Hash::make('FGHIJ67890')]])->save();

        $this->post('/anmelden', ['email' => 'admin@example.org', 'password' => 'ein-langes-Test-Passwort-1']);
        $this->post('/anmelden/code', ['code' => 'abcde-12345'])->assertRedirect('/admin');
        $this->assertCount(1, $user->refresh()->two_factor_recovery_codes ?? []);
    }

    public function test_zweiten_faktor_per_befehl_zuruecksetzen(): void
    {
        $user = $this->admin();
        $this->artisan('glossary:admin', ['email' => 'admin@example.org', '--reset-2fa' => true])->assertSuccessful();

        $this->assertFalse($user->refresh()->hasTwoFactor());
    }

    public function test_falsches_passwort(): void
    {
        $this->admin();

        $this->post('/anmelden', ['email' => 'admin@example.org', 'password' => 'falsch'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_konto_ohne_adminrecht_sieht_die_administration_nicht(): void
    {
        $user = User::query()->create([
            'name' => 'Ohne Recht', 'email' => 'user@example.org', 'password' => 'ein-langes-Test-Passwort-2',
        ]);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_admin_per_befehl_anlegen(): void
    {
        $this->artisan('glossary:admin', [
            'email' => 'Neu@Example.org', '--name' => 'Neu', '--password' => 'noch-ein-langes-Passwort-3',
        ])->assertSuccessful();

        $user = User::query()->where('email', 'neu@example.org')->firstOrFail();
        $this->assertSame([Role::ADMIN], $user->roleKeys());   // nie automatisch Developer (#36)
        $this->assertTrue(Hash::check('noch-ein-langes-Passwort-3', $user->password));
    }

    public function test_zu_kurzes_passwort_wird_abgelehnt(): void
    {
        $this->artisan('glossary:admin', ['email' => 'kurz@example.org', '--name' => 'Kurz', '--password' => 'kurz'])
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'kurz@example.org']);
    }

    public function test_fehlversuche_werden_gebremst(): void
    {
        // Drosselung aus eduksx/core (#699): 5 Fehlversuche je Konto und Adresse, danach gesperrt
        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden', ['email' => 'bremse@example.org', 'password' => 'falsch-falsch-falsch'])
                ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        }
        $this->post('/anmelden', ['email' => 'bremse@example.org', 'password' => 'falsch-falsch-falsch'])
            ->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Zu viele Versuche.', (string) session('errors')->first('email'));
    }

    public function test_fehlversuche_je_adresse_werden_gebremst(): void
    {
        // auch über viele Konten hinweg: 20 Fehlversuche je Adresse (#699); die Route bremst schon nach 10 je Minute
        // (throttle:anmeldung), hier ohne diese Schicht geprüft
        $this->withoutMiddleware(PseudonymousThrottle::class);
        for ($i = 0; $i < 20; $i++) {
            $this->post('/anmelden', ['email' => "konto{$i}@example.org", 'password' => 'falsch-falsch-falsch']);
        }
        $this->post('/anmelden', ['email' => 'neu@example.org', 'password' => 'falsch-falsch-falsch'])
            ->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Zu viele Versuche.', (string) session('errors')->first('email'));
    }

    /** Nach 10 falschen Passwörtern in 15 Minuten ist das Konto für das Passwort 15 Minuten gesperrt, egal von welcher Adresse (#961). */
    public function test_sperre_nach_zehn_falschen_passwoertern(): void
    {
        $user = $this->userWithRoles([Role::USER], 'sperre@schule.example', twoFactor: false);
        foreach ([$user->email, 'unbekannt@schule.example'] as $i => $email) {
            for ($n = 0; $n < 10; $n++) {
                $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}{$n}"])->post('/anmelden', ['email' => $email, 'password' => 'falsch'])
                    ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort stimmt nicht.']);
            }
            // auch das richtige Passwort von einer neuen Adresse; eine unbekannte Adresse verrät sich nicht
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])->post('/anmelden', ['email' => $email, 'password' => 'ein-langes-Test-Passwort-1'])
                ->assertSessionHasErrors(['email' => 'Zu viele Versuche. Bitte in 15 Minuten nochmals.']);
            $this->assertGuest();
        }

        $this->travel(16)->minutes();
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'ein-langes-Test-Passwort-1'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }
}
