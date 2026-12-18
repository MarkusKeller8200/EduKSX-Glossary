<?php

namespace Tests\Feature;

use App\Access\PasswordPolicy;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Auth\Totp;
use Tests\TestCase;

/** Passwortregeln nach Plattform (#585, KONZEPT-ANMELDUNG AN3): 15 ohne, 12 mit zweitem Faktor; nur Hinweis bei alten. */
final class PasswortRegelTest extends TestCase
{
    public function test_laenge_je_nach_zweitem_faktor(): void
    {
        $ohne = $this->userWithRoles([Role::USER], 'ohne@example.org', false);
        $this->actingAs($ohne)->put('/konto/passwort', ['current_password' => 'ein-langes-Test-Passwort-1', 'password' => 'vierzehnzeiche', 'password_confirmation' => 'vierzehnzeiche'])
            ->assertSessionHasErrors('password');
        $this->put('/konto/passwort', ['current_password' => 'ein-langes-Test-Passwort-1', 'password' => 'fünfzehnzeichen', 'password_confirmation' => 'fünfzehnzeichen'])
            ->assertSessionHasNoErrors();

        $mit = $this->userWithRoles([Role::USER], 'mit@example.org');
        $this->actingAs($mit)->put('/konto/passwort', ['current_password' => 'ein-langes-Test-Passwort-1', 'password' => 'zwoelfzeiche', 'password_confirmation' => 'zwoelfzeiche'])
            ->assertSessionHasNoErrors();
    }

    public function test_keine_zeichenklassen_und_hoechstens_128(): void
    {
        $this->assertSame(15, PasswordPolicy::minFor(null));
        $user = $this->userWithRoles([Role::USER], 'a@example.org', false);
        $this->actingAs($user)->put('/konto/passwort', ['current_password' => 'ein-langes-Test-Passwort-1', 'password' => 'nur kleine wörter hier', 'password_confirmation' => 'nur kleine wörter hier'])
            ->assertSessionHasNoErrors();
        $lang = str_repeat('x', 129);
        $this->put('/konto/passwort', ['current_password' => 'nur kleine wörter hier', 'password' => $lang, 'password_confirmation' => $lang])
            ->assertSessionHasErrors('password');
    }

    public function test_kurzes_bisheriges_passwort_nur_hinweis(): void
    {
        $user = User::query()->create(['name' => 'Alt', 'email' => 'alt@example.org', 'password' => 'kurz-aber-alt']);
        $user->roles()->attach(Role::byKey(Role::USER)->id);
        $this->post('/anmelden', ['email' => 'alt@example.org', 'password' => 'kurz-aber-alt'])
            ->assertRedirect()->assertSessionHas('status', fn (string $m): bool => str_contains($m, '15 Zeichen'));
        $this->assertAuthenticatedAs($user);

        // mit zweitem Faktor gilt 12: «kurz-aber-alt» (13) genügt
        auth()->logout();
        $user->forceFill(['two_factor_secret' => self::TOTP_SECRET, 'two_factor_confirmed_at' => now()])->save();
        $this->post('/anmelden', ['email' => 'alt@example.org', 'password' => 'kurz-aber-alt'])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => Totp::code(self::TOTP_SECRET)])->assertRedirect();
        $this->assertFalse(str_contains((string) session('status'), 'Mindestlänge'));
    }

    public function test_gesperrte_passwoerter_werden_abgelehnt(): void
    {
        // #695: Sperrliste aus eduksx/core (Datei, eine Zeile je Passwort, Gross-/Kleinschreibung egal)
        $file = (string) tempnam(sys_get_temp_dir(), 'sperr');
        file_put_contents($file, "# bekannte Passwörter\nfuenfzehnzeichen-bekannt\n");
        config(['eduksx.auth.password_blocklist' => $file]);
        PasswordRules::flush();
        try {
            $user = $this->userWithRoles([Role::USER], 'sperr@example.org', false);
            $this->actingAs($user)->put('/konto/passwort', ['current_password' => 'ein-langes-Test-Passwort-1', 'password' => 'Fuenfzehnzeichen-Bekannt', 'password_confirmation' => 'Fuenfzehnzeichen-Bekannt'])
                ->assertSessionHasErrors('password');
        } finally {
            PasswordRules::flush();
            @unlink($file);
        }
    }

    public function test_externe_pruefung_ist_ohne_zutun_aus(): void
    {
        // #695 (AN5): Schlüssel aus Core, Vorgabe aus
        $this->assertFalse(Settings::bool('auth.password_breach_check'));
        $this->assertFalse((new \ReflectionClass(PasswordPolicy::for(null)))->getProperty('uncompromised')->getValue(PasswordPolicy::for(null)));
    }
}
