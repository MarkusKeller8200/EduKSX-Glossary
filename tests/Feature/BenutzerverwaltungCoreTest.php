<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\Audit;
use App\Access\RoleManager;
use App\Access\UserAccounts;
use App\Data\PersonalData;
use App\Http\Controllers\Auth\LoginController;
use App\Mail\ConfirmEmailChange;
use App\Mail\SecurityNotice;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\AccountRank;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Benutzerverwaltung nach den Regeln des Core (#894): sperren, zweiten Faktor zurücksetzen, neu einrichten über den Link. */
final class BenutzerverwaltungCoreTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch', 'eduksx.account_management.contact' => 'konten@eduksx.ch']);
    }

    /** Jeder Code gilt nur einmal; für den nächsten im selben Test beginnt die Zählung neu. */
    private function code(): string
    {
        User::query()->toBase()->update(['two_factor_last_step' => null]);
        auth()->user()?->refresh();

        return Totp::code(self::TOTP_SECRET);
    }

    private function member(string $email = 'lea@schule.example', string $role = Role::USER): User
    {
        return $this->userWithRoles([$role], $email);
    }

    /** Link aus der letzten Mail an die Person, als Pfad. */
    private function link(string $email = 'lea@schule.example'): string
    {
        $mail = Mail::queued(AccountManagementMail::class, fn (AccountManagementMail $m): bool => $m->hasTo($email) && str_contains($m->render(), '/konto/zweiter-faktor/'))->last();
        $this->assertInstanceOf(AccountManagementMail::class, $mail);
        $this->assertSame(1, preg_match('#/konto/zweiter-faktor/[A-Za-z0-9]{64}#', $mail->render(), $m), 'Link fehlt in der Mail');

        return $m[0];
    }

    private function logout(): void
    {
        auth()->guard('web')->logout();
        $this->flushSession();
    }

    public function test_sperren_mit_grund_und_bestaetigung(): void
    {
        $this->actingAs($admin = $this->admin());
        $user = $this->member();
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left'])->assertSessionHasErrors('code');
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'freier Text', 'code' => $this->code()])->assertSessionHasErrors('grund');
        $this->assertTrue($user->refresh()->isActive());

        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left', 'code' => $this->code()])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertFalse($user->maySignIn());
        $this->assertSame('left', $user->blocked_reason);
        $event = $this->securityEvents('accounts.locked')[0];
        $this->assertSame([$admin->id, $user->id, 'left'], [$event->actor_id, $event->target_id, $event->details['cause'] ?? null]);
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('benutzer.sperrgrund', fn ($g): bool => is_string($g) && $g !== '')->where('sicherheit.bestaetigt', true));

        // die Bestätigung gilt noch einige Minuten
        $this->post("/admin/benutzer/{$user->id}/entsperren")->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->maySignIn());
        $this->assertNull($user->blocked_reason);
        $this->assertCount(1, $this->securityEvents('accounts.unlocked'));
    }

    public function test_schutzregeln_beim_sperren_bleiben(): void
    {
        $this->actingAs($admin = $this->admin());
        $this->post("/admin/benutzer/{$admin->id}/sperren", ['grund' => 'left', 'code' => $this->code()])->assertSessionHasErrors('konto');
        $dev = $this->member('dev@eduksx.ch', Role::DEVELOPER);
        $this->post("/admin/benutzer/{$dev->id}/sperren", ['grund' => 'left'])->assertSessionHasErrors('konto');
        $this->assertTrue($admin->refresh()->maySignIn() && $dev->refresh()->maySignIn());
        $this->assertSame(['denied', 'denied'], array_column($this->securityEvents('account.blocked'), 'result'));
    }

    public function test_zuruecksetzen_und_neu_einrichten_mit_passwort(): void
    {
        $this->actingAs($this->admin());
        $user = $this->member();
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()])->assertSessionHasNoErrors()->assertSessionMissing('factor_reset.code');
        $this->assertFalse($user->refresh()->hasTwoFactor());
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $m): bool => $m->hasTo('konten@eduksx.ch'));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.wartet_auf_person', true));

        // wer zurückgesetzt hat, sendet nicht auch noch einen Passwort-Link
        $this->post("/admin/benutzer/{$user->id}/passwort-link")->assertSessionHasErrors('konto');

        // das Passwort allein öffnet nichts
        $this->logout();
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors(['email' => LoginController::USE_LINK]);
        $this->assertGuest();

        $link = $this->link();
        $response = $this->get($link)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn (Assert $p) => $p->component('auth/second-factor-setup')->where('braucht', 'password'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('lea@schule.example', (string) $response->getContent());
        $secret = str_replace(' ', '', (string) $response->inertiaProps('schluessel'));

        // falscher Code der App: Link und Schlüssel bleiben gültig
        $this->post($link, ['nachweis' => self::PASSWORD, 'code' => '000000'])->assertSessionHasErrors('code')->assertRedirect($link);
        $this->assertFalse($user->refresh()->hasTwoFactor());
        $this->assertSame($secret, str_replace(' ', '', (string) $this->get($link)->inertiaProps('schluessel')));
        // Passwort und Link stehen nie in der Sitzung
        $session = (string) json_encode(session()->all(), JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString(self::PASSWORD, $session);
        $this->assertStringNotContainsString(basename($link), $session);
        $this->post($link, ['nachweis' => 'falsch', 'code' => Totp::code($secret)])->assertSessionHasErrors('nachweis');

        $this->post($link, ['nachweis' => self::PASSWORD, 'code' => Totp::code($secret)])->assertSessionHasNoErrors()->assertRedirect('/konto/zweiter-faktor');
        $this->get('/konto/zweiter-faktor')->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/second-factor-done')->has('codes', 8));
        $this->get('/konto/zweiter-faktor')->assertRedirect('/anmelden');   // nur einmal
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->assertGuest();
        $this->assertFalse(AccountManager::mustUseLink($user));
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::TWO_FACTOR_ENABLED && $m->hasTo('lea@schule.example'));

        $this->get($link)->assertRedirect('/anmelden');   // gilt nur einmal
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/code');
    }

    public function test_mit_persoenlichem_code(): void
    {
        $this->actingAs($this->admin());
        $user = $this->member();
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code(), 'mit_code' => true])->assertSessionHasNoErrors();
        $code = null;
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(function (Assert $p) use (&$code): void {
            $p->where('sicherheit.code', function ($c) use (&$code): bool {
                $code = $c;

                return is_string($c) && $c !== '';
            });
        });
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.code', null));   // nur einmal
        $this->assertStringNotContainsString((string) $code, (string) json_encode(DB::table('security_events')->get()));

        $this->logout();
        $link = $this->link();
        $response = $this->get($link)->assertInertia(fn (Assert $p) => $p->where('braucht', 'code'));
        $secret = str_replace(' ', '', (string) $response->inertiaProps('schluessel'));
        $this->post($link, ['nachweis' => self::PASSWORD, 'code' => Totp::code($secret)])->assertSessionHasErrors('nachweis');
        $this->post($link, ['nachweis' => $code, 'code' => Totp::code($secret)])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->hasTwoFactor());
    }

    public function test_erhoehte_rechte_brauchen_eine_zweite_person(): void
    {
        $this->actingAs($this->admin());
        $user = $this->member('mod@schule.example', Role::MODERATOR);
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.zweite_person', true));
        // ohne eine weitere Person der Benutzerverwaltung geht es nur auf dem Server (ZF10)
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code(), 'pruefweg' => 'in_person'])->assertSessionHasErrors('konto');
        $second = $this->userWithRoles([Role::ADMIN], 'admin2@example.org');
        // ohne Angabe, wie die Anfrage geprüft wurde, geht es nicht weiter (ZF11)
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()])->assertSessionHasErrors('pruefweg');
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['pruefweg' => 'mail'])->assertSessionHasErrors('pruefweg');
        $this->assertSame(0, FactorReset::query()->count());
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['pruefweg' => 'in_person'])->assertSessionHasNoErrors()->assertSessionMissing('factor_reset.code');
        $this->assertSame('in_person', $this->securityEvents('accounts.factor_reset_requested')[0]->details['check'] ?? null);
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $reset = FactorReset::query()->sole();
        $path = "/admin/benutzer/{$user->id}/zwei-faktor/{$reset->id}";
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.antrag.eigener', true));
        $this->post("{$path}/bestaetigen")->assertSessionHasErrors('konto');   // nicht selbst
        $this->assertTrue($user->refresh()->hasTwoFactor());

        // der Antrag gehört zu genau diesem Konto
        $other = $this->member();
        $this->post("/admin/benutzer/{$other->id}/zwei-faktor/{$reset->id}/bestaetigen")->assertNotFound();

        $this->flushSession();
        $this->actingAs($second);
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.antrag.eigener', false));
        $this->post("{$path}/bestaetigen")->assertSessionHasErrors('code');
        // ein eben angelegtes Konto zählt nicht als zweite Person, auch keines mit eben von der ersten erhaltener Rolle
        $this->post("{$path}/bestaetigen", ['code' => $this->code()])->assertSessionHasErrors('konto');
        $second->forceFill(['created_at' => now()->subDays(8)])->save();
        Audit::log(User::query()->findOrFail($reset->requested_by_id), $second, 'role.assigned', ['role' => Role::ADMIN]);
        $this->post("{$path}/bestaetigen")->assertSessionHasErrors('konto');
        DB::table('security_events')->where('action', 'role.assigned')->update(['occurred_at' => now()->subDays(8)]);
        $this->post("{$path}/bestaetigen")->assertSessionHasNoErrors();
        // den Code erhält immer die zweite Person, nur auf dieser einen Seite (ZF10)
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.code', fn ($c): bool => is_string($c) && $c !== ''));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.code', null));
        $this->assertFalse($user->refresh()->hasTwoFactor());
        $this->assertTrue(AccountManager::mustUseLink($user));
    }

    /** Die Benutzerverwaltung selbst lässt sich sperren, ihr zweiter Faktor aber nur auf dem Server zurücksetzen (ZF10, Rang 3). */
    public function test_zweiter_faktor_der_verwaltung_nur_auf_dem_server(): void
    {
        $this->actingAs($this->admin());
        $this->userWithRoles([Role::ADMIN], 'admin2@example.org');
        $user = $this->member('admin3@example.org', Role::ADMIN);
        $this->assertSame(AccountRank::MANAGEMENT, UserAccounts::rank($user));
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code(), 'pruefweg' => 'in_person'])->assertSessionHasErrors('konto');
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->assertCount(1, $this->securityEvents('accounts.refused'));
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left'])->assertSessionHasNoErrors();
        $this->assertFalse($user->refresh()->maySignIn());
    }

    /** Entsperren und Passwort-Link verlangen bei einem geschützten Konto die Angabe, wie die Anfrage geprüft wurde (ZF11). */
    public function test_entsperren_und_passwort_link_mit_pruefweg(): void
    {
        $this->actingAs($this->admin());
        $user = $this->member('mod@schule.example', Role::MODERATOR);
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left', 'code' => $this->code()])->assertSessionHasNoErrors();
        $this->post("/admin/benutzer/{$user->id}/entsperren")->assertSessionHasErrors('pruefweg');
        $this->assertFalse($user->refresh()->maySignIn());
        $this->post("/admin/benutzer/{$user->id}/entsperren", ['pruefweg' => 'call_back'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->maySignIn());
        $this->assertSame('call_back', $this->securityEvents('accounts.unlocked')[0]->details['check'] ?? null);

        $this->post("/admin/benutzer/{$user->id}/passwort-link")->assertSessionHasErrors('pruefweg');
        $this->assertCount(0, $this->securityEvents('password.reset_sent'));
        $this->post("/admin/benutzer/{$user->id}/passwort-link", ['pruefweg' => 'in_person'])->assertSessionHasNoErrors();
        $this->assertSame('in_person', $this->securityEvents('accounts.request_checked')[0]->details['check'] ?? null);
        $this->assertCount(1, $this->securityEvents('password.reset_sent'));
    }

    /** Rechte kurz wegnehmen umgeht die zweite Person nicht: weder beim Konto noch bei seiner Rolle. */
    public function test_eben_verlorene_rechte_zaehlen_noch(): void
    {
        $this->actingAs($admin = $this->admin());
        $user = $this->member('mod@schule.example', Role::MODERATOR);
        $role = Role::byKey(Role::MODERATOR);
        app(RoleManager::class)->setPermissions($admin, $role, ['propose']);
        $user = User::query()->findOrFail($user->id);
        $this->assertFalse($user->countsAsPrivileged());
        $this->assertTrue(UserAccounts::isPrivileged($user));
        $this->travel(8)->days();
        $this->assertFalse(UserAccounts::isPrivileged($user));
        Audit::log($admin, $user, 'role.revoked', ['role' => Role::MODERATOR]);
        $this->assertTrue(UserAccounts::isPrivileged($user));
        $this->assertSame(AccountRank::PROTECTED, UserAccounts::rank($user));
        Audit::log($admin, $user, 'role.revoked', ['role' => Role::ADMIN]);   // zählt noch 7 Tage wie die Verwaltung
        $this->assertSame(AccountRank::MANAGEMENT, UserAccounts::rank($user));
    }

    /** Ein vor dem Zurücksetzen verlangter Adresswechsel gilt danach nicht mehr. */
    public function test_offener_adresswechsel_verfaellt(): void
    {
        $user = $this->member();
        $this->actingAs($user)->post('/konto/email', ['email' => 'fremd@example.org', 'current_password' => self::PASSWORD])->assertSessionHasNoErrors();
        $url = null;
        Mail::assertSent(ConfirmEmailChange::class, function (ConfirmEmailChange $m) use (&$url): bool {
            $url = $m->url;

            return true;
        });
        $this->logout();
        $this->actingAs($this->admin());
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()])->assertSessionHasNoErrors();
        $this->logout();
        $this->get((string) $url)->assertRedirect('/anmelden');
        $this->assertSame('lea@schule.example', $user->refresh()->email);
    }

    public function test_antrag_ablehnen(): void
    {
        $this->actingAs($this->admin());
        $this->userWithRoles([Role::ADMIN], 'admin2@example.org');
        $user = $this->member('mod@schule.example', Role::MODERATOR);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code(), 'pruefweg' => 'call_back']);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor/".FactorReset::query()->value('id').'/ablehnen')->assertSessionHasNoErrors();
        $this->assertSame('rejected', FactorReset::query()->value('status'));
        $this->assertTrue($user->refresh()->hasTwoFactor());
    }

    public function test_ohne_mail_oder_funktionsadresse_bleibt_alles_unveraendert(): void
    {
        $this->actingAs($this->admin());
        $user = $this->member();
        config(['eduksx.account_management.contact' => null]);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()])->assertSessionHasErrors('konto');
        config(['eduksx.account_management.contact' => 'konten@eduksx.ch', 'mail.default' => 'log']);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor")->assertSessionHasErrors('konto');
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->assertFalse(AccountManager::mustUseLink($user));
    }

    public function test_ohne_das_recht_abgewiesen(): void
    {
        $user = $this->member();
        $this->actingAs($this->member('mod@schule.example', Role::MODERATOR));
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'left', 'code' => $this->code()])->assertForbidden();
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()])->assertForbidden();
        $this->assertTrue($user->refresh()->maySignIn() && $user->hasTwoFactor());
    }

    /** Der Serverbefehl bleibt der Ausweg: Danach gilt der wartende Link nicht mehr, und die Anmeldung führt wieder zum Einrichten. */
    public function test_serverbefehl_beendet_das_warten(): void
    {
        $this->actingAs($admin = $this->admin());
        $user = $this->member();
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()]);
        $link = $this->link();
        $this->artisan('glossary:admin', ['email' => $user->email, '--reset-2fa' => true])->assertSuccessful();
        $this->assertFalse(AccountManager::mustUseLink($user));
        $this->assertSame($admin->id, FactorReset::query()->value('requested_by_id'));   // 24 Stunden kein Passwort-Link durch dieselbe Person
        $this->logout();
        $this->get($link)->assertRedirect('/anmelden');
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    /** Gesperrt nach dem Zurücksetzen: Der Link öffnet nichts. */
    public function test_gesperrtes_konto_richtet_nichts_ein(): void
    {
        $this->actingAs($this->admin());
        $user = $this->member();
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()]);
        $this->post("/admin/benutzer/{$user->id}/sperren", ['grund' => 'suspected_misuse'])->assertSessionHasNoErrors();
        $this->logout();
        $link = $this->link();
        $secret = str_replace(' ', '', (string) $this->get($link)->inertiaProps('schluessel'));
        $this->post($link, ['nachweis' => self::PASSWORD, 'code' => Totp::code($secret)])->assertSessionHasErrors('nachweis');
        $this->assertFalse($user->refresh()->hasTwoFactor());
    }

    public function test_auskunft_ohne_pruefwerte_und_andere_personen(): void
    {
        $this->actingAs($admin = $this->admin());
        $user = $this->member();
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code(), 'mit_code' => true]);
        $table = app(PersonalData::class)->export($user->refresh())['tables']['account_factor_resets'];
        $json = (string) json_encode($table);
        $this->assertStringNotContainsString($admin->id, $json);
        $this->assertStringNotContainsString('hash', $json);
    }

    /** Nach dem Zurückspielen einer Sicherung kommt weder die Sperre noch der alte zweite Faktor abhanden bzw. zurück. */
    public function test_wiederherstellung_spielt_sperre_und_zuruecksetzen_nach(): void
    {
        $since = CarbonImmutable::now()->subSecond();
        $this->actingAs($this->admin());
        $locked = $this->member('weg@schule.example');
        $user = $this->member();
        $this->post("/admin/benutzer/{$locked->id}/sperren", ['grund' => 'unused', 'code' => $this->code()]);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()]);
        // Stand der Sicherung: vor beidem
        $locked->refresh()->forceFill(['status' => 'active', 'blocked_at' => null, 'blocked_reason' => null])->save();
        $user->refresh()->forceFill(['two_factor_secret' => self::TOTP_SECRET, 'two_factor_confirmed_at' => now()])->save();
        FactorReset::query()->delete();

        CoreBackup::afterRestore($since);
        $this->assertFalse($locked->refresh()->maySignIn());
        $this->assertSame('unused', $locked->blocked_reason);
        $this->assertFalse($user->refresh()->hasTwoFactor());
        $this->assertTrue(AccountManager::mustUseLink($user));
        $this->assertContains($user->id, CoreBackup::review());
    }
}
