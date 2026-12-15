<?php

namespace Tests\Feature;

use App\Access\DokuZugang;
use App\Models\User;
use Tests\TestCase;

/** Testkonten für die Bildschirmfotos der Anleitung (#671, E7). */
class DokuZugangTest extends TestCase
{
    private const TOKEN = 'ein-langer-zufaelliger-test-token-1234567890';

    public function test_ohne_token_weder_konten_noch_anmeldung(): void
    {
        config(['glossary.doku_login_token' => '']);
        $this->artisan('glossary:doku-konten')->assertFailed();
        $this->assertSame(0, User::query()->where('email', 'like', '%@'.DokuZugang::DOMAIN)->count());
        $this->post('/doku/anmelden', ['rolle' => 'admin'], ['X-Doku-Token' => ''])->assertNotFound();
        $this->assertGuest();
    }

    public function test_konten_anlegen_und_anmelden(): void
    {
        config(['glossary.doku_login_token' => self::TOKEN]);
        $this->artisan('glossary:doku-konten')->assertSuccessful();
        foreach (DokuZugang::KONTEN as $rolle => [$key]) {
            $user = User::query()->where('email', DokuZugang::email($rolle))->firstOrFail();
            $this->assertContains($key, $user->roleKeys());
            $this->assertTrue($user->hasTwoFactor());
        }
        // zweimal ausführen ändert nichts an der Anzahl
        $this->artisan('glossary:doku-konten')->assertSuccessful();
        $this->assertSame(count(DokuZugang::KONTEN), User::query()->where('email', 'like', '%@'.DokuZugang::DOMAIN)->count());

        $this->post('/doku/anmelden', ['rolle' => 'admin'], ['X-Doku-Token' => self::TOKEN])->assertNoContent();
        $this->assertAuthenticatedAs(DokuZugang::account('admin'));
        // keine Weiterleitung auf Datenschutz oder zweiten Faktor
        $this->get('/admin')->assertOk();
    }

    public function test_falscher_token_oder_fremde_rolle(): void
    {
        config(['glossary.doku_login_token' => self::TOKEN]);
        $this->artisan('glossary:doku-konten')->assertSuccessful();
        $this->post('/doku/anmelden', ['rolle' => 'admin'], ['X-Doku-Token' => 'falsch'])->assertNotFound();
        $this->post('/doku/anmelden', ['rolle' => 'admin'])->assertNotFound();
        $this->post('/doku/anmelden', ['rolle' => 'developer'], ['X-Doku-Token' => self::TOKEN])->assertNotFound();
        $this->assertGuest();
    }

    public function test_nur_konten_unter_doku_example(): void
    {
        config(['glossary.doku_login_token' => self::TOKEN]);
        $this->admin();
        $this->post('/doku/anmelden', ['rolle' => 'admin'], ['X-Doku-Token' => self::TOKEN])->assertNotFound();
        $this->assertGuest();
    }

    public function test_auf_dem_master_gesperrt(): void
    {
        config(['glossary.doku_login_token' => self::TOKEN, 'glossary.sync_role' => 'master']);
        $this->artisan('glossary:doku-konten')->assertFailed();
        $this->post('/doku/anmelden', ['rolle' => 'admin'], ['X-Doku-Token' => self::TOKEN])->assertNotFound();
        $this->assertGuest();
    }

    public function test_entfernen(): void
    {
        config(['glossary.doku_login_token' => self::TOKEN]);
        $this->artisan('glossary:doku-konten')->assertSuccessful();
        $this->artisan('glossary:doku-konten', ['--entfernen' => true])->assertSuccessful();
        $this->assertSame(0, User::query()->where('email', 'like', '%@'.DokuZugang::DOMAIN)->count());
    }
}
