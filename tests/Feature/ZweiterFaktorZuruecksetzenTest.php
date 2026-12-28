<?php

namespace Tests\Feature;

use App\Mail\TwoFactorRemoved;
use App\Mail\TwoFactorResetLink;
use App\Models\Role;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Zweiten Faktor selbst zurücksetzen (#403): Link per Mail, dann E-Mail und Passwort; nur ohne erhöhte Rechte. */
final class ZweiterFaktorZuruecksetzenTest extends TestCase
{
    private function mailOn(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        Mail::fake();
    }

    private function bisZumCode(string $email): void
    {
        $this->post('/anmelden', ['email' => $email, 'password' => 'ein-langes-Test-Passwort-1'])->assertRedirect('/anmelden/code');
    }

    public function test_benutzer_setzt_zweiten_faktor_ueber_link_zurueck(): void
    {
        $this->mailOn();
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $this->assertTrue($user->hasTwoFactor());

        // ohne Anmeldeschritt «Code» kein Link
        $this->post('/anmelden/code/zuruecksetzen')->assertRedirect('/anmelden');

        $this->bisZumCode('lea@schule.example');
        $this->post('/anmelden/code/zuruecksetzen')->assertRedirect()->assertSessionHas('status');
        $url = '';
        Mail::assertSent(TwoFactorResetLink::class, function (TwoFactorResetLink $m) use (&$url): bool {
            $url = $m->url;

            return $m->hasTo('lea@schule.example');
        });
        $path = (string) parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        // ohne Signatur wertlos
        $this->get((string) parse_url($url, PHP_URL_PATH))->assertForbidden();

        $this->get($path)->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/two-factor-reset'));
        $this->post($path, ['email' => 'lea@schule.example', 'password' => 'falsch'])->assertSessionHasErrors('email');
        $this->assertTrue($user->refresh()->hasTwoFactor());

        $this->post($path, ['email' => 'LEA@schule.example', 'password' => 'ein-langes-Test-Passwort-1'])
            ->assertRedirect('/anmelden')->assertSessionHas('status');
        $this->assertFalse($user->refresh()->hasTwoFactor());
        Mail::assertQueued(TwoFactorRemoved::class, fn (TwoFactorRemoved $m): bool => $m->hasTo('lea@schule.example'));
        $this->assertDatabaseHas('security_events', ['action' => 'mfa.reset', 'target_id' => $user->id, 'result' => 'ok']);

        // Link nur einmal gültig
        $this->get($path)->assertRedirect('/anmelden');

        // nächste Anmeldung ohne Code, danach das Einrichten anbieten
        $this->post('/anmelden', ['email' => 'lea@schule.example', 'password' => 'ein-langes-Test-Passwort-1'])
            ->assertRedirect('/konto/zwei-faktor');
        $this->assertAuthenticatedAs($user);
    }

    public function test_nicht_fuer_konten_mit_erhoehten_rechten(): void
    {
        $this->mailOn();
        $this->userWithRoles([Role::MODERATOR], 'mod@schule.example');

        $this->bisZumCode('mod@schule.example');
        $this->post('/anmelden/code/zuruecksetzen')->assertSessionHasErrors('code');
        Mail::assertNothingSent();
    }

    /** Auflage 281: Nach «Passwort vergessen» 7 Tage warten, sonst genügte der Zugriff auf das Postfach. */
    public function test_nach_passwort_vergessen_erst_nach_sieben_tagen(): void
    {
        $this->mailOn();
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example');
        $this->bisZumCode('lea@schule.example');
        $this->post('/anmelden/code/zuruecksetzen')->assertSessionHas('status');
        $url = '';
        Mail::assertSent(TwoFactorResetLink::class, function (TwoFactorResetLink $m) use (&$url): bool {
            $url = (string) parse_url($m->url, PHP_URL_PATH).'?'.parse_url($m->url, PHP_URL_QUERY);

            return true;
        });

        $this->post('/passwort-zuruecksetzen', ['token' => Password::createToken($user), 'email' => 'lea@schule.example', 'password' => 'noch-ein-langes-Test-Passwort-2', 'password_confirmation' => 'noch-ein-langes-Test-Passwort-2'])->assertSessionHasNoErrors();
        $this->post('/anmelden', ['email' => 'lea@schule.example', 'password' => 'noch-ein-langes-Test-Passwort-2'])->assertRedirect('/anmelden/code');
        $from = now()->addDays(7)->setTimezone('Europe/Zurich')->format('d.m.Y');
        $this->post('/anmelden/code/zuruecksetzen')->assertSessionHasErrors('code');
        $this->assertStringContainsString($from, (string) session('errors')->first('code'));
        Mail::assertSentCount(1);
        // auch ein schon verschickter Link wirkt nicht
        $this->get($url)->assertRedirect('/anmelden');
        $this->post($url, ['email' => 'lea@schule.example', 'password' => 'ein-langes-Test-Passwort-1'])->assertRedirect('/anmelden');
        $this->assertStringContainsString($from, (string) session('status'));
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->assertDatabaseHas('security_events', ['action' => 'mfa.reset_requested', 'target_id' => $user->id, 'result' => 'denied']);

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $this->post('/anmelden', ['email' => 'lea@schule.example', 'password' => 'noch-ein-langes-Test-Passwort-2'])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code/zuruecksetzen')->assertSessionHasNoErrors();
        Mail::assertSentCount(2);
    }
}
