<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Sso\FederatedAccounts;
use App\Data\PersonalData;
use App\Mail\SecurityNotice;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Accounts\AccountManagementMail;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationAudit;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdent;

/** Höchstens eine Verknüpfung je Konto, lösen und freigeben (Core #453, KONZEPT-ANMELDUNG §4a). */
final class IdentVerknuepfungTest extends TestCase
{
    use WithIdent {
        setUp as private setUpIdent;
    }

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    protected function setUp(): void
    {
        $this->setUpIdent();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch', 'eduksx.account_management.contact' => 'konten@eduksx.ch']);
    }

    private function viaIdent(TestResponse $start): TestResponse
    {
        $response = $this->get($this->ident->authorize((string) $start->headers->get('Location')));
        $location = (string) $response->headers->get('Location');

        return str_starts_with($location, FakeIdent::ISSUER.'/oauth/') ? $this->get($this->ident->authorize($location)) : $response;
    }

    private function verwaltung(): User
    {
        return $this->userWithRoles([Role::DEVELOPER], 'admin@eduksx.ch', true);
    }

    /** Jeder Code gilt nur einmal; für den nächsten im selben Test beginnt die Zählung neu. */
    private function code(): string
    {
        User::query()->toBase()->update(['two_factor_last_step' => null]);
        auth()->user()?->refresh();

        return Totp::code(self::TOTP_SECRET);
    }

    /** Antrag der angemeldeten Person, Bestätigung durch eine zweite; danach ist die zweite angemeldet (#894, PP6). */
    private function zuZweitZuruecksetzen(User $user, string $second): void
    {
        $person = $this->userWithRoles([Role::DEVELOPER], $second, true);   // der Antrag braucht schon eine mögliche zweite Person (ZF10)
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code(), 'pruefweg' => 'in_person'])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()?->hasTwoFactor());
        $reset = FactorReset::query()->where('status', 'pending')->sole();
        $person->forceFill(['created_at' => now()->subDays(8)])->save();
        $this->flushSession();
        $this->actingAs($person);
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor/{$reset->id}/bestaetigen", ['code' => $this->code()])->assertSessionHasNoErrors();
    }

    public function test_zweite_verknuepfung_wird_abgewiesen_und_die_erste_bleibt(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $this->actingAs($user);
        $start = $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]);
        $this->linkIdent($user, 'fake-sub-0002');   // zweiter Tab war schneller

        $this->viaIdent($start)->assertRedirect('/konto')->assertSessionHasErrors(['ident' => 'Ihr Konto ist schon mit einem anderen Konto bei EduKSX-Ident verknüpft. Lösen Sie zuerst die bisherige Verknüpfung.']);
        $this->assertSame(['fake-sub-0002'], DB::table(Federation::TABLE)->pluck('subject')->all());
        $this->assertStringNotContainsString('fake-sub', (string) json_encode($this->securityEvents('identity.linked')));

        $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD])->assertSessionHasErrors('ident');
        $this->expectException(UniqueConstraintViolationException::class);
        $this->linkIdent($user, 'fake-sub-0003');
    }

    public function test_loesen_verlangt_den_zweiten_faktor_und_beendet_die_sitzung_ueber_ident(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $id = $this->linkIdent($user);
        $this->viaIdent($this->get('/anmelden/extern/ident'))->assertRedirect('/anmelden/code');
        $this->post('/anmelden/code', ['code' => $this->code()]);
        $this->assertAuthenticatedAs($user);

        $this->delete("/konto/anmeldedienste/ident/{$id}", ['password' => self::PASSWORD])->assertSessionHasErrors('ident');
        $this->delete("/konto/anmeldedienste/ident/{$id}", ['password' => self::PASSWORD, 'code' => $this->code()])->assertRedirectContains(FakeIdent::ISSUER);

        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertDatabaseHas(FederatedSessions::TABLE, ['kind' => 'subject']);   // beendet auch die Sitzungen auf anderen Geräten
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);   // selbst gelöst: ohne Freigabe wieder verknüpfbar
    }

    public function test_verwaltung_loest_und_gibt_wieder_frei(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $this->linkIdent($user);
        $this->actingAs($this->verwaltung());
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('ident_verknuepfung.verknuepft', true)->where('ident_verknuepfung.moeglich', true));

        $this->post("/admin/benutzer/{$user->id}/ident/loesen", ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertDatabaseCount(Federation::TABLE, 1);
        $this->post("/admin/benutzer/{$user->id}/ident/loesen", ['code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty(Federation::TABLE);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED_BY_ADMIN && $m->hasTo('lea@schule.example'));

        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $user->id]);

        // ohne Freigabe keine neue Verknüpfung
        $this->actingAs($user);
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.sperre.freigegeben_bis', null));
        $this->viaIdent($this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]))->assertSessionHasErrors('ident');
        $this->assertDatabaseEmpty(Federation::TABLE);

        $this->flushSession();
        $this->actingAs(User::query()->where('email', 'admin@eduksx.ch')->firstOrFail());
        $this->post("/admin/benutzer/{$user->id}/ident/freigeben", ['code' => $this->code()])->assertSessionHasNoErrors();
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_RELEASED);

        $this->flushSession();
        $this->actingAs($user);
        $this->viaIdent($this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id]);
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKED_IDENTITIES);
    }

    /** #828 (VK14): Zurücksetzen löst die Verknüpfung; wer zurücksetzt, gibt die neue nicht selbst frei. */
    public function test_zweiten_faktor_zuruecksetzen_loest_die_verknuepfung(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $this->linkIdent($user);
        $this->actingAs($this->verwaltung());
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.war_ident', true)->where('sicherheit.loest_ident', true)->where('sicherheit.zweite_person', true));

        // ohne eigenen Code geschieht nichts
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor")->assertSessionHasErrors('code');
        $this->assertTrue($user->fresh()?->hasTwoFactor());
        $this->assertDatabaseCount(Federation::TABLE, 1);

        $this->zuZweitZuruecksetzen($user, 'admin2@eduksx.ch');
        $this->assertFalse($user->fresh()?->hasTwoFactor());
        $this->assertDatabaseEmpty(Federation::TABLE);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED_FACTOR && $m->hasTo('lea@schule.example'));
        Mail::assertQueued(SecurityNotice::class, 1);
        $this->assertCount(1, $this->securityEvents('accounts.factor_reset'));
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $m): bool => $m->hasTo('lea@schule.example'));   // Link; dazu die Funktionsadresse
        $this->assertSame('second_factor_reset', $this->securityEvents('identity.unlinked')[0]->details['cause'] ?? null);

        // wer das Zurücksetzen bestätigt hat, gibt die neue Verknüpfung nicht frei
        $this->post("/admin/benutzer/{$user->id}/ident/freigeben", ['code' => $this->code()])->assertSessionHasErrors();
        $this->assertNull(DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->value('released_until'));

        $this->flushSession();
        $this->actingAs(User::query()->where('email', 'admin@eduksx.ch')->firstOrFail());
        $this->post("/admin/benutzer/{$user->id}/ident/freigeben", ['code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->value('released_until'));
    }

    /** #828: Scheitert das Lösen, bleibt auch der zweite Faktor. */
    public function test_zuruecksetzen_ist_alles_oder_nichts(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $this->linkIdent($user);
        $admin = $this->verwaltung();
        Federation::accountsUsing(null);
        try {
            app(AccountManager::class)->resetTwoFactorOnServer($user, $admin, 'A-2026/11');
            $this->fail('Ohne Lösen zurückgesetzt');
        } catch (AccessDenied $e) {
            $this->assertStringContainsString('unverändert', $e->getMessage());
        } finally {
            Federation::accountsUsing(new FederatedAccounts);
        }
        $this->assertTrue($user->fresh()?->hasTwoFactor());
        $this->assertDatabaseCount(Federation::TABLE, 1);
        Mail::assertNothingQueued();
        $this->assertSame(['failed'], array_column($this->securityEvents('mfa.reset'), 'result'));
    }

    /** #828: Der Serverbefehl nennt bei verknüpften Konten die handelnde Person und eine Geschäftsnummer. */
    public function test_serverbefehl_verlangt_person_und_geschaeftsnummer(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $this->linkIdent($user);
        $this->verwaltung();
        $befehl = ['email' => 'lea@schule.example', '--reset-2fa' => true];
        $this->artisan('glossary:admin', $befehl)->assertFailed();
        $this->artisan('glossary:admin', $befehl + ['--durch' => 'admin@eduksx.ch'])->assertFailed();
        $this->artisan('glossary:admin', $befehl + ['--durch' => 'niemand@eduksx.ch', '--auftrag' => 'A-1'])->assertFailed();
        $this->artisan('glossary:admin', $befehl + ['--durch' => 'lea@schule.example', '--auftrag' => 'A-1'])->assertFailed();
        $this->userWithRoles([Role::MODERATOR], 'mod@eduksx.ch');   // ohne das Recht «Benutzer und Rollen verwalten»
        $this->artisan('glossary:admin', $befehl + ['--durch' => 'mod@eduksx.ch', '--auftrag' => 'A-1'])->assertFailed();
        $this->artisan('glossary:admin', $befehl + ['--durch' => 'admin@eduksx.ch', '--auftrag' => 'Lea Muster, Handy'])->assertFailed();
        $this->assertTrue($user->fresh()?->hasTwoFactor());
        $this->assertDatabaseCount(Federation::TABLE, 1);

        $this->artisan('glossary:admin', $befehl + ['--durch' => 'admin@eduksx.ch', '--auftrag' => 'A-2026/12'])->assertSuccessful();
        $this->assertFalse($user->fresh()?->hasTwoFactor());
        $this->assertDatabaseEmpty(Federation::TABLE);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED_FACTOR);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::ACTED_ON_SERVER && $m->hasTo('admin@eduksx.ch'));
    }

    /** #828: Ohne Verknüpfung bleibt alles wie bisher. */
    public function test_zuruecksetzen_ohne_verknuepfung_wie_bisher(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $this->actingAs($this->verwaltung());
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.war_ident', false));
        $this->post("/admin/benutzer/{$user->id}/zwei-faktor", ['code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()?->hasTwoFactor());
        Mail::assertQueued(AccountManagementMail::class, fn (AccountManagementMail $m): bool => $m->hasTo('lea@schule.example'));

        $user->forceFill(['two_factor_secret' => self::TOTP_SECRET, 'two_factor_confirmed_at' => now()])->save();
        $this->artisan('glossary:admin', ['email' => 'lea@schule.example', '--reset-2fa' => true])->assertSuccessful();
        $this->assertFalse($user->fresh()?->hasTwoFactor());
    }

    /** Besteht nur noch die Sperre nach dem Lösen, meldet der Core nichts: Die Person erhält trotzdem eine E-Mail (P47 Auflage 244). */
    public function test_zuruecksetzen_nur_mit_sperre_benachrichtigt_auch(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $this->linkIdent($user);
        $this->actingAs($this->verwaltung());
        $this->zuZweitZuruecksetzen($user, 'admin2@eduksx.ch');
        $user->refresh()->forceFill(['two_factor_secret' => self::TOTP_SECRET, 'two_factor_confirmed_at' => now()])->save();
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('sicherheit.war_ident', true)->where('sicherheit.loest_ident', false));
        $this->flushSession();
        $this->actingAs($this->userWithRoles([Role::DEVELOPER], 'admin3@eduksx.ch', true));
        $this->zuZweitZuruecksetzen($user, 'admin4@eduksx.ch');
        $this->assertStringNotContainsString('gelöst', (string) session('status'));
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::TWO_FACTOR_RESET_BLOCKED && $m->hasTo('lea@schule.example'));
        Mail::assertQueued(SecurityNotice::class, 2);
    }

    /** Organisations-Admins setzen bei verknüpften Konten nicht zurück; das liesse die Verknüpfung bestehen (P47 Auflage 247). */
    public function test_organisations_admin_setzt_bei_verknuepftem_konto_nicht_zurueck(): void
    {
        $organizations = app(OrganizationService::class);
        $admin = $this->userWithRoles([Role::USER], 'a@schule.example', true);
        $organization = $organizations->create($admin, 'Schule Muster');
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', true);
        $member = OrganizationMember::query()->create(['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => 'member', 'status' => 'active']);
        $this->linkIdent($user);
        try {
            $organizations->resetTwoFactor($admin->fresh() ?? $admin, $member);
            $this->fail('Zurückgesetzt');
        } catch (AccessDenied $e) {
            $this->assertStringContainsString('die Administration', $e->getMessage());
            $this->assertStringNotContainsString('Ident', $e->getMessage());
        }
        $this->assertTrue($user->fresh()?->hasTwoFactor());
    }

    /** Ohne eigenes Passwort bliebe keine Anmeldung (VK5): zuerst ein Passwort, dann lösen. */
    public function test_verwaltung_loest_nicht_ohne_anderen_anmeldeweg(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $user->forceFill(['has_password' => false])->save();
        $this->linkIdent($user);
        $this->actingAs($this->verwaltung());
        $this->post("/admin/benutzer/{$user->id}/ident/loesen", ['code' => $this->code()])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Passwort vergessen', session('errors')->first('code'));
        $this->assertDatabaseCount(Federation::TABLE, 1);
    }

    public function test_verwaltung_nie_am_eigenen_und_nie_an_einem_hoeheren_konto(): void
    {
        $admin = $this->verwaltung();
        $this->linkIdent($admin);
        $this->actingAs($admin);
        $this->get("/admin/benutzer/{$admin->id}")->assertInertia(fn (Assert $p) => $p->where('ident_verknuepfung.moeglich', false));
        $this->post("/admin/benutzer/{$admin->id}/ident/loesen", ['code' => $this->code()])->assertSessionHasErrors('code');

        $verwaltung = $this->userWithRoles([Role::ADMIN], 'verwaltung@eduksx.ch', true);
        $this->flushSession();
        $this->actingAs($verwaltung);
        $this->post("/admin/benutzer/{$admin->id}/ident/loesen", ['code' => $this->code()])->assertSessionHasErrors('code');
        $this->assertDatabaseCount(Federation::TABLE, 1);
    }

    public function test_auskunft_und_kontoloeschung_umfassen_die_sperre(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id);

        $this->assertArrayHasKey('identity_link_blocks', app(PersonalData::class)->export($user)['tables']);
        $user->delete();
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);
    }

    /** Sicherung von vor dem Lösen: Die Verknüpfung kehrt nicht zurück, und die Freigabe bleibt nötig. */
    public function test_wiederherstellung_behaelt_das_loesen_durch_die_verwaltung(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $this->linkIdent($user);
        $this->actingAs($this->verwaltung());
        $this->post("/admin/benutzer/{$user->id}/ident/loesen", ['code' => $this->code()])->assertSessionHasNoErrors();
        DB::table(IdentityLinks::BLOCKS)->delete();
        DB::table(IdentityLinks::BLOCKED_IDENTITIES)->delete();
        DB::table(Federation::TABLE)->insert(['id' => '019b0000-0000-7000-8000-000000000001', 'issuer' => FakeIdent::ISSUER, 'subject' => 'fake-sub-0001', 'account_id' => (string) $user->id, 'linked_at' => now()->subDay()]);

        $this->assertSame(1, CoreBackup::dropDissolvedLinks(CarbonImmutable::now()->subHour()));
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id, 'released_until' => null]);
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $user->id]);

        // die Verknüpfung entstand erst nach der Sicherung und fehlt darin, samt der Sperre (P27 Auflage 139)
        DB::table(IdentityLinks::BLOCKS)->delete();
        $this->assertSame(0, CoreBackup::dropDissolvedLinks(CarbonImmutable::now()->subHour()));
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id]);
        $this->assertContains((string) $user->id, CoreBackup::review());   // ohne Kennung nur die Sperre des Kontos
    }

    /** Ein Lösen von vor der Sicherung betrifft die Verknüpfung in der Sicherung nicht mehr. */
    public function test_wiederherstellung_laesst_die_geltende_verknuepfung(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $this->linkIdent($user);
        FederationAudit::link('identity.unlinked', 'ident', (string) $user->id, Actor::console(), 'operator');
        $this->travel(1)->hours();
        $this->assertSame(0, CoreBackup::dropDissolvedLinks(CarbonImmutable::now()->subMinute()));
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);

        // eine von mehreren gelöst: nicht raten, sondern zur Prüfung melden
        FederationAudit::link('identity.unlinked', 'ident', (string) $user->id, Actor::console(), 'operator');
        FederationAudit::link('identity.ambiguous', 'ident', (string) $user->id, Actor::system(), null);
        $this->assertSame(0, CoreBackup::dropDissolvedLinks(CarbonImmutable::now()->subMinute()));
        $this->assertContains((string) $user->id, CoreBackup::review());
        $this->assertDatabaseCount(Federation::TABLE, 1);
        CoreBackup::$review = [];
    }

    /** P27 Auflage 143: Nach einem Wechsel des Ausstellers steckt niemand fest. */
    public function test_verknuepfung_mit_frueherem_aussteller_blockiert_keine_neue(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $former = $this->linkIdent($user, 'alt-1', 'https://frueher.eduksx.invalid');
        $this->actingAs($user);
        $this->viaIdent($this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount(Federation::TABLE, 2);

        $this->delete("/konto/anmeldedienste/ident/{$former}", ['password' => self::PASSWORD])->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame([FakeIdent::ISSUER], DB::table(Federation::TABLE)->pluck('issuer')->all());
    }
}
