<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\MicrosoftLogin;
use App\Data\PersonalData;
use App\Models\User;
use App\Support\GlossarySystemChecks;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\System\SystemCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Bestandsabgleich mit EduKSX-Ident, Teil des Glossary (#820). Nur erfundene Daten. */
class IdentAbgleichTest extends TestCase
{
    use RefreshDatabase;
    use WithIdentRoles {
        identEnvironment as private rolesEnvironment;
    }

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    private const LOCKED = 'Anmeldung nicht möglich. Bitte an die Administration wenden.';

    private const CHECK = 'Abgleich der Konten mit EduKSX-Ident';

    /** @return array<string, string> */
    protected function identEnvironment(): array
    {
        return [...$this->rolesEnvironment(), 'EDUKSX_IDENT_RECONCILIATION' => 'true'];
    }

    public function test_run_succeeds_without_guessing_a_school(): void
    {
        $admin = $this->person('admin@schule.example');
        $this->organization($admin, $this->ident->organization);   // auch eine einzige Schule wird nicht vermutet
        $lea = $this->person();
        $this->linkIdent($lea);

        $this->assertNull(IdentReconciliation::misconfiguration());
        $result = IdentReconciliation::run();

        $this->assertSame(['ok', 0, 0], [$result['result'], $result['pairs'], $result['suspended']]);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/accounts/status'));
        $this->assertTrue($lea->refresh()->maySignIn());
        $this->assertNotContains('Bestandsabgleich mit Ident (EDUKSX_IDENT_RECONCILIATION)', AccessState::besideProblems());

        $hints = $this->hints();
        $this->assertCount(1, array_filter($hints, fn (string $h): bool => str_starts_with($h, 'Letzter Lauf ') && str_contains($h, 'findet er noch nicht')));
        $this->assertStringNotContainsString('löschen (K2', implode(' ', $hints));   // der allgemeine Hinweis des Core wäre hier falsch
    }

    public function test_marked_account_loses_access_until_the_mark_is_lifted(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->actingAs($lea)->get('/konto')->assertOk();

        $this->mark($lea);
        $this->freshRequest();
        $this->actingAs($lea)->get('/konto')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->post('/anmelden', ['email' => $lea->email, 'password' => self::PASSWORD])->assertSessionHasErrors(['email' => self::LOCKED]);
        $this->assertGuest();
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertGuest();
        $this->assertStringContainsString('account_locked', (string) DB::table('security_events')->where('action', 'login.failed')->orderByDesc('id')->value('details'));
        $this->assertSame('active', $lea->refresh()->status);

        DB::table(IdentReconciliation::MARKS)->delete();
        $this->assertTrue($lea->maySignIn());
        $this->post('/anmelden', ['email' => $lea->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($lea);
    }

    public function test_mark_stops_a_started_login_with_second_factor_and_microsoft(): void
    {
        $lea = $this->person(twoFactor: true);
        $this->post('/anmelden', ['email' => $lea->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/code');
        $this->mark($lea);
        $this->post('/anmelden/code', ['code' => '000000'])->assertRedirect('/anmelden')->assertSessionMissing('login.id');

        $claims = ['issuer' => 'https://login.example/v2.0', 'subject' => 'fake-sub-ms', 'tenant_id' => '11111111-2222-3333-4444-555555555555', 'email' => $lea->email, 'given_name' => 'Lea', 'family_name' => 'Muster', 'name' => 'Lea Muster'];
        $lea->identities()->create(['provider' => 'microsoft', 'issuer' => $claims['issuer'], 'subject' => $claims['subject'], 'entra_tenant_id' => $claims['tenant_id']]);
        $this->mock(MicrosoftLogin::class, function (MockInterface $mock) use ($claims): void {
            $mock->shouldReceive('enabled')->andReturn(true);
            $mock->shouldReceive('claims')->andReturn($claims);
        });
        $this->get('/anmelden/microsoft/rueckkehr')->assertSessionHasErrors(['email' => self::LOCKED]);
        $this->assertGuest();
    }

    public function test_mark_holds_without_ident(): void
    {
        $lea = $this->person();
        $this->mark($lea);
        config(['eduksx.federation.enabled' => false, 'eduksx.federation.ident_provider' => null, 'eduksx.ident_reconciliation.enabled' => false]);

        $this->assertFalse($lea->maySignIn());
        $this->assertStringContainsString('Vermerke bestehen', implode(' ', $this->hints()));
    }

    public function test_no_linking_while_a_restore_is_pending(): void
    {
        $lea = $this->person();
        $location = (string) $this->actingAs($lea)->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD])->headers->get('Location');
        $this->pendingRestore();
        $this->get($this->ident->authorize($location))->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertDatabaseCount('identity_links', 0);
    }

    public function test_incomplete_run_is_an_error_on_the_master(): void
    {
        $status = fn (): array => array_values(array_map(fn (SystemCheck $c): string => $c->status, array_filter(GlossarySystemChecks::run(), fn (SystemCheck $c): bool => $c->name === self::CHECK && str_contains($c->hint, 'findet er noch nicht'))));
        $this->assertSame([SystemCheck::WARNING], $status());
        config(['glossary.sync_role' => 'master']);
        $this->assertSame([SystemCheck::ERROR], $status());
    }

    public function test_suspend_ends_sessions_and_release_keeps_other_locks(): void
    {
        config(['session.driver' => 'database']);
        $lea = $this->person();
        $lea->forceFill(['remember_token' => 'fake-remember', 'status' => 'blocked', 'blocked_at' => now()])->save();
        DB::table('sessions')->insert(['id' => 'fake-session', 'user_id' => $lea->id, 'payload' => '', 'last_activity' => time()]);

        $accounts = new FederatedAccounts;
        $accounts->suspend((string) $lea->id, null);
        $accounts->suspend((string) Str::uuid7(), null);   // gelöschtes Konto: ohne Wirkung
        $this->assertDatabaseMissing('sessions', ['id' => 'fake-session']);
        $this->assertNull($lea->refresh()->remember_token);

        $accounts->release((string) $lea->id, null);
        $this->assertSame('blocked', $lea->refresh()->status);
    }

    public function test_restore_blocks_ident_until_a_run_succeeds(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->pendingRestore();

        $this->viaIdent('/anmelden/extern/ident');
        $this->assertGuest();
        $this->assertStringContainsString('Pflichtlauf', implode(' ', $this->hints()));

        IdentReconciliation::run();
        $this->freshRequest();
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertAuthenticatedAs($lea);
    }

    public function test_mark_is_disclosed_and_removed_with_the_account(): void
    {
        $lea = $this->person();
        $this->mark($lea);
        $this->assertArrayHasKey('ident_reconciliation_marks', app(PersonalData::class)->export($lea)['tables']);

        app(AccountManager::class)->delete(null, $lea, 'source');
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
    }

    public function test_system_page_names_a_missing_switch(): void
    {
        config(['eduksx.ident_reconciliation.enabled' => false]);
        $this->assertStringContainsString('Bestandsabgleich nicht', implode(' ', $this->hints()));

        config(['eduksx.federation.enabled' => false, 'eduksx.federation.ident_provider' => null]);
        $this->assertSame([], $this->hints());
    }

    private function pendingRestore(): void
    {
        DB::table(IdentReconciliation::SETTINGS)->insert(['id' => 1, ...IdentReconciliation::DEFAULT_THRESHOLDS, 'restore_pending_at' => now('UTC')]);
    }

    private function mark(User $user): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table(IdentReconciliation::MARKS)->insert(['id' => (string) Str::uuid7(), 'account_id' => (string) $user->id, 'organization_id' => IdentReconciliation::ACCOUNT_SCOPE,
            'status' => 'unknown', 'state_id' => (string) Str::uuid7(), 'run_id' => (string) Str::uuid7(), 'first_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    }

    /** @return list<string> */
    private function hints(): array
    {
        return array_values(array_map(fn (SystemCheck $c): string => $c->hint, array_filter(GlossarySystemChecks::run(), fn (SystemCheck $c): bool => $c->name === self::CHECK)));
    }
}
