<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Passwort-Link durch die Verwaltung (#147). */
class PasswordLinkTest extends TestCase
{
    public function test_admin_sendet_link_protokolliert(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        Notification::fake();
        $user = $this->userWithRoles([Role::USER], 'b@example.org', twoFactor: false);

        $this->actingAs($this->admin());
        $this->post("/admin/benutzer/{$user->id}/passwort-link")->assertRedirect()->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertDatabaseHas('security_events', ['action' => 'password.reset_sent', 'target_id' => $user->id, 'result' => 'ok']);
    }

    public function test_ohne_mailversand_oder_ohne_recht_abgewiesen(): void
    {
        Notification::fake();
        $user = $this->userWithRoles([Role::USER], 'b@example.org', twoFactor: false);
        $this->actingAs($this->admin());
        $this->post("/admin/benutzer/{$user->id}/passwort-link")->assertSessionHasErrors('konto');
        Notification::assertNothingSent();

        $this->actingAs($this->userWithRoles([Role::MODERATOR], 'm@example.org'));
        $this->post("/admin/benutzer/{$user->id}/passwort-link")->assertForbidden();
    }

    /** #837: Konto ohne eigenes Passwort fordert den Link selbst an und öffnet ihn, ohne sich vorher abzumelden. */
    public function test_konto_ohne_passwort_setzt_eines_aus_mein_konto(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        Notification::fake();
        Mail::fake();
        $user = $this->withoutPassword();
        $this->actingAs($user);

        $this->from('/konto')->post('/konto/passwort-link')->assertRedirect('/konto')->assertSessionHas('status')->assertSessionHasNoErrors();
        $token = '';
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
        Notification::assertSentTo($user, function (ResetPasswordNotification $n) use (&$token, $user): bool {
            $token = $n->token;
            $mail = $n->toMail($user);

            return str_starts_with((string) $mail->subject, 'Passwort setzen') && str_contains((string) $mail->render(), 'Passwort setzen');
        });
        $this->assertDatabaseHas('security_events', ['action' => 'account.password_link_requested', 'target_id' => $user->id, 'result' => 'ok']);

        // gleich nochmals: kein zweiter Link
        $this->post('/konto/passwort-link')->assertSessionHasErrors('passwort_link');
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);

        config(['glossary.privacy_version' => '9.9-test']);   // offene Kenntnisnahme: Der Link landet nicht als Rücksprung in der Sitzung
        $this->get("/passwort-zuruecksetzen/{$token}?email=C@example.org")->assertOk()->assertSessionMissing('url.intended');
        config(['glossary.privacy_version' => '']);
        $new = ['password' => 'neues-langes-Passwort-3', 'password_confirmation' => 'neues-langes-Passwort-3'];
        $this->post('/passwort-zuruecksetzen', ['token' => $token, 'email' => 'c@example.org'] + $new)->assertRedirect('/anmelden')->assertSessionHas('inertia.clear_history', true);
        $this->assertGuest();   // auch die eigene Sitzung endet
        $this->assertTrue($user->fresh()?->has_password);
        $this->get('/anmelden')->assertOk();

        // mit eigenem Passwort gibt es den Weg nicht mehr
        $this->actingAs($user->fresh())->post('/konto/passwort-link')->assertSessionHasErrors('passwort_link');
    }

    public function test_link_nur_fuer_das_angemeldete_konto(): void
    {
        $user = $this->withoutPassword();
        $token = Password::createToken($user);
        $this->actingAs($this->userWithRoles([Role::USER], 'd@example.org', twoFactor: false));

        $this->get("/passwort-zuruecksetzen/{$token}?email=c@example.org")->assertRedirect('/')->assertSessionHas('status');
        $this->post('/passwort-zuruecksetzen', ['token' => $token, 'email' => 'c@example.org', 'password' => 'neues-langes-Passwort-3', 'password_confirmation' => 'neues-langes-Passwort-3'])
            ->assertSessionHasErrors('email');
        $this->assertAuthenticated();
        $this->assertFalse($user->fresh()?->has_password);
    }

    public function test_eigener_link_ohne_mailversand_oder_ohne_anmeldung(): void
    {
        Notification::fake();
        $this->post('/konto/passwort-link')->assertRedirect('/anmelden');
        $this->actingAs($this->withoutPassword());
        $this->post('/konto/passwort-link')->assertSessionHasErrors('passwort_link');
        Notification::assertNothingSent();
    }

    public function test_eigener_link_hoechstens_dreimal_je_stunde_und_nicht_bei_einschraenkung(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        Notification::fake();
        $user = $this->withoutPassword();
        $this->actingAs($user);
        foreach (range(1, 4) as $ignored) {
            $this->post('/konto/passwort-link');
            $this->travel(2)->minutes();
        }
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 3);

        $this->travel(2)->hours();
        $user->forceFill(['is_processing_restricted' => true])->save();
        $this->actingAs($user->fresh())->post('/konto/passwort-link')->assertStatus(423);
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 3);
    }

    private function withoutPassword(): User
    {
        $user = $this->userWithRoles([Role::USER], 'c@example.org', twoFactor: false);
        $user->forceFill(['has_password' => false])->save();

        return $user;
    }
}
