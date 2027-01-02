<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\ProcessingRestriction;
use App\Access\RoleManager;
use App\Mail\TwoFactorResetLink;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\EmergencyAccountSetup;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\EmergencyAccess;
use EduKSX\Core\Federation\EmergencyNoticeMail;
use EduKSX\Core\Federation\Federation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Zwei Notfallkonten über den Core (#893, KONZEPT-ANMELDUNG NK1 bis NK6). */
final class NotfallkontenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example',
            'eduksx.federation.emergency_contacts' => 'betrieb@eduksx.example, leitung@eduksx.example']);
    }

    /** @return array{User, array{login: string, password: string, secret: string}} */
    private function emergency(int $number = 1): array
    {
        $credentials = EmergencyAccountSetup::credentials($number);
        EmergencyAccountSetup::store($number, $credentials, 0, 'DS-2026-001');
        $user = User::query()->where('emergency_number', $number)->firstOrFail();

        return [$user, $credentials];
    }

    public function test_anlegen_nur_mit_zwei_funktionsadressen_und_meldung_an_beide(): void
    {
        config(['eduksx.federation.emergency_contacts' => 'betrieb@eduksx.example']);
        $this->artisan('eduksx:notfallkonto', ['aktion' => 'anlegen', 'nummer' => 1, '--auftrag' => 'DS-2026-001'])->assertFailed();
        config(['eduksx.federation.emergency_contacts' => 'betrieb@eduksx.example,leitung@eduksx.example']);

        [$user, $credentials] = $this->emergency();
        $this->assertSame('Notfallkonto 1', $user->name);
        $this->assertNotSame($credentials['secret'], DB::table('users')->where('id', $user->id)->value('two_factor_secret'));   // verschlüsselt
        $this->assertSame([], $user->permissions());
        Mail::assertQueued(EmergencyNoticeMail::class, fn (EmergencyNoticeMail $m): bool => $m->hasTo('betrieb@eduksx.example'));
        Mail::assertQueued(EmergencyNoticeMail::class, fn (EmergencyNoticeMail $m): bool => $m->hasTo('leitung@eduksx.example'));
        $this->emergency(2);
        $this->assertSame([['ok', 'Notfallkonto 1: bereit'], ['ok', 'Notfallkonto 2: bereit']], array_slice(EmergencyAccess::health(), 0, 2));
        $this->assertFalse(EmergencyAccess::ready(Federation::accounts()));   // Riegel des Glossary bis #202
    }

    public function test_anmeldung_und_falscher_code_gehen_an_die_funktionsadressen(): void
    {
        [$user, $credentials] = $this->emergency();
        config(['glossary.privacy_version' => '9.9']);   // auch ohne Kenntnisnahme erreichbar
        $this->post('/anmelden', ['email' => $credentials['login'], 'password' => $credentials['password']])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.code_failed', 'target_id' => $user->id]);
        $this->post('/anmelden/code', ['code' => Totp::code($credentials['secret'])])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.login', 'target_id' => $user->id]);
        Mail::assertQueued(EmergencyNoticeMail::class, fn (EmergencyNoticeMail $m): bool => $m->event === 'login');

        $this->get('/konto')->assertOk();
        $this->get('/admin')->assertForbidden();
        $this->put('/konto/passwort', ['password' => 'x'])->assertForbidden();
        $this->post('/abmelden')->assertRedirect();
        $this->assertGuest();
    }

    /** Der Link für den zweiten Faktor gilt nicht; der Versuch meldet sich wie ein falscher Code. */
    public function test_zweiter_faktor_laesst_sich_bei_der_anmeldung_nicht_zuruecksetzen(): void
    {
        [$user, $credentials] = $this->emergency();
        $this->post('/anmelden', ['email' => $credentials['login'], 'password' => $credentials['password']])->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code/zuruecksetzen')->assertSessionHasErrors('code');
        $this->assertDatabaseHas('security_events', ['action' => 'breakglass.code_failed', 'target_id' => $user->id]);
        Mail::assertNotQueued(TwoFactorResetLink::class);
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    /** Kein anderer Weg ändert ein Notfallkonto. */
    public function test_nichts_ausser_dem_befehl_aendert_ein_notfallkonto(): void
    {
        Notification::fake();
        [$user, $credentials] = $this->emergency();
        $before = (array) DB::table('users')->where('id', $user->id)->first();
        $admin = $this->admin();
        $accounts = app(AccountManager::class);
        $attempts = [
            fn () => $accounts->block(null, $user), fn () => $accounts->delete(null, $user), fn () => $accounts->resetTwoFactorOnServer($user),
            fn () => $accounts->scheduleDeletion(null, $user), fn () => $accounts->sendPasswordReset(null, $user),
            fn () => app(RoleManager::class)->assign(null, $user, Role::byKey(Role::ADMIN)),
            fn () => app(ProcessingRestriction::class)->restrict($user, 'DS-1', now()->addDays(10)->toDateString(), $admin),
            fn () => $user->fresh()->forceFill(['email' => 'anders@schule.example'])->save(), fn () => $user->fresh()->forceFill(['emergency_number' => null])->save(),
            fn () => $user->fresh()->delete(),
            fn () => $this->userWithRoles([Role::USER], 'lea@schule.example')->forceFill(['emergency_number' => 2])->save(),
        ];
        foreach ($attempts as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Versuch {$i} ging durch.");
            } catch (AccessDenied) {
            }
        }
        $this->post('/passwort-vergessen', ['email' => $credentials['login']]);
        Notification::assertNothingSentTo($user);
        $this->assertSame($before, (array) DB::table('users')->where('id', $user->id)->first());

        $this->actingAs($admin);
        $this->get('/admin/benutzer')->assertInertia(fn (Assert $p) => $p->where('benutzer', fn ($rows): bool => collect($rows)
            ->contains(fn ($r): bool => $r['name'] === 'Notfallkonto 1' && $r['email'] === '' && $r['notfallkonto'])));
        $this->get("/admin/benutzer/{$user->id}")->assertRedirect('/admin/benutzer');
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left', 'code' => Totp::code(self::TOTP_SECRET)])->assertSessionHasErrors();
        $this->get("/admin/benutzer/{$user->id}/daten")->assertForbidden();
        $this->assertDatabaseMissing('security_events', ['action' => 'account.data_exported', 'target_id' => $user->id]);

        $this->travel(30)->months();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNotNull($user->fresh());
    }

    public function test_sperren_zuruecksetzen_und_entfernen(): void
    {
        [$user] = $this->emergency();
        $backup = CarbonImmutable::now()->subSecond();
        $this->artisan('eduksx:notfallkonto', ['aktion' => 'sperren', 'nummer' => 1, '--auftrag' => 'DS-2026-002', '--kuerzel' => 'mk1'])->assertSuccessful();
        $this->assertTrue($user->fresh()->isBlocked());
        [$again, $new] = $this->emergency();
        $this->assertSame($user->id, $again->id);
        $this->assertFalse($again->isBlocked());
        $this->assertSame($new['login'], $again->email);

        CoreBackup::reapplyAccountState($backup);   // die Sicherung brachte die alten Zugangsdaten zurück
        $this->assertTrue($user->fresh()->isBlocked());

        $this->artisan('eduksx:notfallkonto', ['aktion' => 'entfernen', 'nummer' => 1, '--auftrag' => 'DS-2026-003', '--kuerzel' => 'mk1', '--no-interaction' => true])->assertSuccessful();
        $this->assertNull($user->fresh());
    }
}
