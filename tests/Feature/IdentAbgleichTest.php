<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Access\Sso\FederatedAccounts;
use App\Access\Sso\IdentHeld;
use App\Access\Sso\MicrosoftLogin;
use App\Access\Sso\RestingAccounts;
use App\Data\PersonalData;
use App\Mail\AccountResting;
use App\Mail\SecurityNotice;
use App\Models\User;
use App\Support\GlossarySystemChecks;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Bestandsabgleich mit EduKSX-Ident, Teil des Glossary (#820). Nur erfundene Daten. */
class IdentAbgleichTest extends TestCase
{
    use RefreshDatabase;
    use WithIdentRoles {
        identEnvironment as private rolesEnvironment;
        setUp as private setUpIdentRoles;
    }

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    private const LOCKED = 'Anmeldung nicht möglich. Bitte an die Administration wenden.';

    private const CHECK = 'Abgleich der Konten mit EduKSX-Ident';

    /** @var array<string, string> */
    private array $status = [];

    private ?string $refuse = null;

    protected function setUp(): void
    {
        $this->setUpIdentRoles();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        Mail::fake();
        Http::fake(['https://ident-api.example/api/v1/accounts/status' => fn (Request $request) => $this->refuse !== null
            ? Http::response(['title' => 'Fehler', 'code' => $this->refuse], 422)
            : Http::response(['issuer' => FakeIdent::ISSUER, 'state_id' => '0193a1b2-0000-7000-8000-00000000d001', 'generated_at' => now('UTC')->format('Y-m-d\TH:i:s\Z'),
                'accounts' => array_map(fn (array $a): array => $a + ['status' => $this->status[$a['subject']] ?? 'active'], $request->data()['accounts'])])]);
    }

    /** @return array<string, string> */
    protected function identEnvironment(): array
    {
        return [...$this->rolesEnvironment(), 'EDUKSX_IDENT_RECONCILIATION' => 'true'];
    }

    /** Gefragt wird je Konto, nie mit einer Schule, auch wenn das Glossary nur eine führt (GR6). */
    public function test_run_asks_per_account_without_a_school(): void
    {
        $admin = $this->person('admin@schule.example');
        $this->organization($admin, $this->ident->organization);
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->answers(['fake-sub-0001' => 'active']);

        $this->assertNull(IdentReconciliation::misconfiguration());
        $result = IdentReconciliation::run();

        $this->assertSame(['ok', 1, 0], [$result['result'], $result['pairs'], $result['suspended']]);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/accounts/status') && $request->data()['accounts'] === [['subject' => 'fake-sub-0001']]);
        $this->assertTrue($lea->refresh()->maySignIn());
        $this->assertNotContains('Bestandsabgleich mit Ident (EDUKSX_IDENT_RECONCILIATION)', AccessState::besideProblems());
        $this->assertCount(1, array_filter($this->hints(), fn (string $h): bool => str_starts_with($h, 'Letzter Lauf ')) ?: $this->hints());
    }

    /** Verpasster Austritt: Ein Konto aus Ident ruht wie nach einer Meldung, der Abgleich löscht es nach der Frist. */
    #[DataProvider('left')]
    public function test_missed_exit_rests_and_deletes_an_account_from_ident(string $status): void
    {
        $lea = $this->fromIdent();
        $this->answers(['fake-sub-0001' => $status]);
        IdentReconciliation::run();
        IdentReconciliation::run();

        $this->assertSame('blocked', $lea->refresh()->status);
        $this->assertTrue(RestingAccounts::rests($lea));
        $this->assertCount(1, $this->securityEvents('account.ident_ended'));
        Mail::assertQueued(AccountResting::class, 1);
        $this->post('/anmelden', ['email' => $lea->email, 'password' => self::PASSWORD]);
        $this->assertGuest();
        $this->assertSame([IdentReconciliation::REST_SCOPE], DB::table(IdentReconciliation::MARKS)->pluck('organization_id')->all());   // nie die Schule

        // der Löschlauf des Glossary überlässt es dem Abgleich: Nur dieser kennt die Notbremse
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($lea->fresh());
        IdentReconciliation::run();
        $this->assertNull($lea->fresh());
        $this->assertDatabaseCount('identity_links', 0);
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
    }

    /** @return array<string, array{string}> */
    public static function left(): array
    {
        return ['ausgetreten' => ['removed'], 'ohne Zuweisung' => ['unassigned']];
    }

    public function test_resting_account_wakes_with_a_run_or_a_login_but_keeps_a_block(): void
    {
        $lea = $this->fromIdent();
        $this->answers(['fake-sub-0001' => 'removed']);
        IdentReconciliation::run();
        $this->travel(1)->hours();
        $this->answers(['fake-sub-0001' => 'active']);
        IdentReconciliation::run();
        $this->assertSame(['active', null, null], [$lea->refresh()->status, $lea->ident_ended_at, $lea->ident_last_ended_at]);

        $this->answers(['fake-sub-0001' => 'removed']);
        IdentReconciliation::run();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertAuthenticatedAs($lea);
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
        $this->post('/abmelden');

        IdentReconciliation::run();
        app(AccountManager::class)->block(null, $lea->refresh());
        $this->travel(1)->hours();
        $this->answers(['fake-sub-0001' => 'active']);
        IdentReconciliation::run();
        $this->assertSame(['blocked', null], [$lea->refresh()->status, $lea->ident_ended_at]);
    }

    /** Ein eigenes Konto bleibt nutzbar; nach der Frist endet nur die Verknüpfung, mit Nachricht. */
    public function test_own_account_loses_only_the_link(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->answers(['fake-sub-0001' => 'removed']);
        IdentReconciliation::run();
        $this->assertTrue($lea->refresh()->maySignIn());
        Mail::assertNotQueued(AccountResting::class);

        $lea->forceFill(['is_processing_restricted' => true])->save();
        $this->travel(31)->days();
        IdentReconciliation::run();
        $this->assertDatabaseCount('identity_links', 1);   // eingeschränkte Bearbeitung
        Mail::assertNotQueued(SecurityNotice::class);

        $lea->forceFill(['is_processing_restricted' => false])->save();
        IdentReconciliation::run();
        $this->assertDatabaseCount('identity_links', 0);
        $this->assertSame('active', $lea->fresh()?->status);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED_ENDED);
        Mail::assertQueued(SecurityNotice::class, 1);
        // bis zur Freigabe weder neu verknüpfen noch ein neues Konto (VK14 d)
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $lea->id, 'released_until' => null]);
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $lea->id]);
    }

    /** Austritt an einer Schule gemeldet, an einer anderen aktiv: Konto und Verknüpfung bleiben auch ohne neue Anmeldung. */
    public function test_exit_at_one_school_does_not_end_an_active_account(): void
    {
        $lea = $this->fromIdent();
        $noe = $this->person('noe@schule.example');
        $this->linkIdent($noe, 'fake-sub-0002');
        foreach ([$lea, $noe] as $user) {
            RestingAccounts::end($user);
        }
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($lea->fresh()?->ident_ended_at);   // noch kein Lauf

        $this->travel(1)->hours();
        $this->answers(['fake-sub-0001' => 'active', 'fake-sub-0002' => 'active']);
        IdentReconciliation::run();
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertSame(['active', null], [$lea->fresh()?->status, $lea->fresh()?->ident_ended_at]);
        $this->assertNull($noe->fresh()?->ident_ended_at);
        $this->assertDatabaseCount('identity_links', 2);
    }

    /** Endet auch die zweite Schule, während der Lauf fragt, ist dessen Antwort überholt; die Frist läuft ab der ersten Meldung (Core #495). */
    public function test_a_newer_report_outweighs_the_run(): void
    {
        $lea = $this->fromIdent();
        RestingAccounts::end($lea);
        $first = $lea->refresh()->ident_ended_at;
        $this->travel(1)->hours();
        $run = CarbonImmutable::now('UTC');
        $this->travel(5)->seconds();
        RestingAccounts::end($lea);

        $accounts = new FederatedAccounts;
        $this->assertSame([], $accounts->wakeResting([(string) $lea->id], $run));
        $this->assertTrue(RestingAccounts::rests($lea->refresh()));
        $this->assertEquals($first, $lea->ident_ended_at);
        Mail::assertQueued(AccountResting::class, 1);

        // eine Sperre der Verwaltung bleibt, das Konto gilt nicht als geweckt
        $noe = $this->fromIdent('noe@schule.example', 'fake-sub-0002');
        RestingAccounts::end($noe);
        app(AccountManager::class)->block(null, $noe->refresh());
        $this->travel(1)->minutes();
        $this->assertSame([(string) $lea->id], $accounts->wakeResting([(string) $lea->id, (string) $noe->id, 'keine-kennung'], CarbonImmutable::now('UTC')));
        $this->assertSame(['active', 'blocked'], [$lea->refresh()->status, $noe->refresh()->status]);
        $this->assertSame([], $accounts->wakeResting([(string) $lea->id], CarbonImmutable::now('UTC')));
    }

    /** Eingeschränkte Bearbeitung hält die Frist nur an: keine Löschung, keine zusätzliche Sperre. */
    public function test_restricted_resting_account_waits_and_can_return(): void
    {
        $lea = $this->fromIdent();
        $this->answers(['fake-sub-0001' => 'removed']);
        IdentReconciliation::run();
        $lea->refresh()->forceFill(['is_processing_restricted' => true])->save();
        $this->travel(31)->days();
        IdentReconciliation::run();
        $this->app->terminate();
        $this->assertNull($lea->refresh()->blocked_at);
        $this->assertSame([], IdentHeld::open());

        // der absichtlich zurückgehaltene Schritt hindert andere nicht am Aufwachen
        $noe = $this->fromIdent('noe@schule.example', 'fake-sub-0002');
        RestingAccounts::end($noe);
        $this->travel(1)->hours();
        $this->assertSame(1, IdentReconciliation::run()['failed']);
        $this->artisan('glossary:loeschfristen');
        $this->assertSame('active', $noe->refresh()->status);

        $this->answers(['fake-sub-0001' => 'active']);
        IdentReconciliation::run();
        $this->assertSame('active', $lea->refresh()->status);
    }

    /** Gemeldeter Austritt, danach in Ident gelöscht: Mit der Verknüpfung fiele auch die Sperre weg. */
    public function test_own_unknown_account_keeps_link_and_lock(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        RestingAccounts::end($lea);
        $this->answers(['fake-sub-0001' => 'removed']);
        IdentReconciliation::run();
        $this->answers(['fake-sub-0001' => 'unknown']);
        IdentReconciliation::run();
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        IdentReconciliation::run();
        $this->assertDatabaseCount('identity_links', 1);
        $this->assertFalse($lea->refresh()->maySignIn());
        Mail::assertNotQueued(SecurityNotice::class);

        // das Konto selbst lässt sich löschen, auch eingeschränkt; niemand erfährt fälschlich, dass es bestehen bleibt
        $lea->forceFill(['is_processing_restricted' => true])->save();
        $lea->delete();
        $this->assertDatabaseCount('identity_links', 0);
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);
        Mail::assertNotQueued(SecurityNotice::class);
    }

    /** Übernimmt die Person das Konto, wirkt der Vermerk nicht weiter. */
    public function test_adopted_account_stays(): void
    {
        config(['glossary.registration_open' => true]);
        $lea = $this->fromIdent();
        $this->answers(['fake-sub-0001' => 'removed']);
        IdentReconciliation::run();
        $this->assertTrue(RestingAccounts::adopt($lea->refresh(), 'lea@privat.example', 'Lea', 'Muster', self::PASSWORD, true));
        $this->assertDatabaseCount(IdentReconciliation::MARKS, 0);

        (new FederatedAccounts)->rest((string) $lea->id);   // ein Lauf, der vor der Übernahme begonnen hat
        $this->travel(31)->days();
        IdentReconciliation::run();
        $this->artisan('glossary:loeschfristen');
        $this->assertSame(['active', null], [$lea->fresh()?->status, $lea->fresh()?->ident_ended_at]);
    }

    /** In Ident gelöscht: sofort gesperrt; ein schon ruhendes Konto löscht das Glossary nach der mitgeteilten Frist. */
    public function test_unknown_account_is_locked_and_a_resting_one_still_ends(): void
    {
        $lea = $this->fromIdent();
        $noe = $this->fromIdent('noe@schule.example', 'fake-sub-0002');
        $this->answers(['fake-sub-0001' => 'removed', 'fake-sub-0002' => 'unknown']);
        IdentReconciliation::run();
        $this->assertFalse($noe->refresh()->maySignIn());
        $this->assertSame('active', $noe->status);

        $this->answers(['fake-sub-0001' => 'unknown', 'fake-sub-0002' => 'unknown']);
        IdentReconciliation::run();
        $this->travel(31)->days();
        $run = (string) Str::uuid7();
        DB::table(IdentReconciliation::RUNS)->insert(['id' => $run, 'started_at' => now('UTC'), 'result' => 'held', 'mandatory' => false]);
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($lea->fresh());   // die Notbremse hält
        DB::table(IdentReconciliation::RUNS)->where('id', $run)->delete();
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($lea->fresh());
        $this->assertNotNull($noe->fresh());
    }

    /** Ohne Rollen aus Ident kann auch ein verknüpftes Konto das letzte der Verwaltung sein: Es bleibt zugänglich, bis jemand anderes verwaltet. */
    public function test_last_administrator_is_held_back(): void
    {
        $lea = $this->person();
        $this->linkIdent($lea);
        $this->answers(['fake-sub-0001' => 'unknown']);
        $this->localPlatformRole($lea, 'user_manager');
        config(['eduksx.access_state.local_with_ident' => false, 'eduksx.access_state.ident_url' => null, 'eduksx.access_state.token' => null,
            'eduksx.federation.login_only' => true, 'eduksx.ident_reconciliation.token' => 'fake-token-0002']);
        $this->assertSame(1, IdentReconciliation::run()['failed']);
        $this->app->terminate();
        $this->assertTrue($lea->refresh()->maySignIn());
        $this->assertSame([(string) $lea->id => IdentHeld::LOCK], IdentHeld::open());

        $this->localPlatformRole($this->person('noe@schule.example'), 'user_manager');
        IdentReconciliation::run();
        $this->assertFalse($lea->refresh()->maySignIn());
        $this->assertSame([], IdentHeld::open());
    }

    public function test_system_page_names_a_form_ident_does_not_allow(): void
    {
        $this->linkIdent($this->person());
        $this->refuse = 'account_form_not_allowed';
        $this->assertSame('form_not_allowed', IdentReconciliation::run()['reason']);
        $this->assertStringContainsString('BA17', implode(' ', $this->hints()));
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

    /** Name und Adresse bei jeder Anmeldung sind im Betrieb nicht erlaubt (FA8, #826); der Core weist dann jede Anmeldung ab. */
    public function test_system_page_names_refused_profile_claims(): void
    {
        $all = fn (): string => implode(' ', array_map(fn (SystemCheck $c): string => $c->hint, GlossarySystemChecks::run()));
        $this->assertStringNotContainsString('Niemand kann sich', $all());
        config(['eduksx.federation.providers.ident.issuer' => 'https://ident.example']);
        $this->app['env'] = 'production';
        $this->assertStringNotContainsString('Niemand kann sich', $all());
        config(['eduksx.federation.providers.ident.scopes' => ['openid', 'profile', 'email']]);
        $this->assertStringContainsString('Niemand kann sich über EduKSX-Ident anmelden', $all());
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

    private function fromIdent(string $email = 'neu@schule.example', string $subject = 'fake-sub-0001'): User
    {
        $user = $this->person($email);
        $user->forceFill(['is_from_ident' => true, 'last_login_on' => today()])->save();
        $this->linkIdent($user, $subject);

        return $user;
    }

    /** @param  array<string, string>  $status  Kennung in Ident → Status */
    private function answers(array $status): void
    {
        $this->status = $status;
    }

    /** @return list<string> */
    private function hints(): array
    {
        return array_values(array_map(fn (SystemCheck $c): string => $c->hint, array_filter(GlossarySystemChecks::run(), fn (SystemCheck $c): bool => $c->name === self::CHECK)));
    }
}
