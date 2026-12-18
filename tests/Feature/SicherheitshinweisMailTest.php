<?php

namespace Tests\Feature;

use App\Mail\SecurityNotice;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Hinweis per Mail nach Passwortänderung und neuem zweitem Faktor (#351, ASVS 2.2.3). */
final class SicherheitshinweisMailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
    }

    private function konto(): User
    {
        return User::query()->create(['name' => 'Konto', 'email' => 'konto@example.org', 'password' => 'ein-langes-Test-Passwort-1']);
    }

    public function test_passwort_geaendert(): void
    {
        $this->actingAs($this->konto());
        $this->put('/konto/passwort', ['current_password' => 'ein-langes-Test-Passwort-1', 'password' => 'neues-langes-Passwort-2', 'password_confirmation' => 'neues-langes-Passwort-2'])
            ->assertSessionHasNoErrors();

        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::PASSWORD_CHANGED && $m->hasTo('konto@example.org'));
    }

    public function test_falsches_passwort_kein_hinweis(): void
    {
        $this->actingAs($this->konto());
        $this->put('/konto/passwort', ['current_password' => 'falsch', 'password' => 'neues-langes-Passwort-2', 'password_confirmation' => 'neues-langes-Passwort-2'])
            ->assertSessionHasErrors('current_password');

        Mail::assertNotQueued(SecurityNotice::class);
    }

    public function test_zweiter_faktor_eingerichtet(): void
    {
        $user = $this->konto();
        $this->actingAs($user)->get('/konto/zwei-faktor')->assertOk();
        $secret = (string) $user->refresh()->two_factor_secret;
        $this->post('/konto/zwei-faktor', ['code' => Totp::code($secret)])->assertSessionHas('recovery_codes');

        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::TWO_FACTOR_ENABLED);
    }

    public function test_mail_enthaelt_hinweis_bei_fremder_aenderung(): void
    {
        $html = (new SecurityNotice(SecurityNotice::PASSWORD_CHANGED))->render();
        $this->assertStringContainsString('Passwort geändert', $html);
        $this->assertStringContainsString('nicht veranlasst', $html);
    }
}
