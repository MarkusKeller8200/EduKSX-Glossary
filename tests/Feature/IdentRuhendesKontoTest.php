<?php

namespace Tests\Feature;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Audit;
use App\Access\ProcessingRestriction;
use App\Access\Sso\IdentHeld;
use App\Access\Sso\RestingAccounts;
use App\Mail\AccountResting;
use App\Mail\ConfirmAdoption;
use App\Mail\InactivityNotice;
use App\Mail\RestrictionEnded;
use App\Mail\SecurityNotice;
use App\Models\Organization;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use App\Proposals\ProposalService;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Testing\SendsPlatformEvents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Konto ohne Schule (#186; EduKSX-Architektur KONZEPT-ROLLEN §8j GR8): ruhen, zurückholen, übernehmen, löschen. */
final class IdentRuhendesKontoTest extends TestCase
{
    use SendsPlatformEvents;
    use WithIdentRoles {
        setUp as private setUpIdentRoles;
    }

    protected function setUp(): void
    {
        $this->setUpIdentRoles();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example', 'session.driver' => 'database']);
        Mail::fake();
        Organization::create(['name' => 'Schule Beispiel'])->forceFill(['platform_id' => strtolower($this->ident->organization)])->save();
    }

    private function fromIdent(string $email = 'neu@schule.example'): User
    {
        $user = $this->person($email);
        $user->forceFill(['is_from_ident' => true, 'has_password' => false, 'last_login_on' => today()])->save();
        $this->linkIdent($user);

        return $user;
    }

    private function removed(?string $organization = null): void
    {
        $this->postPlatformEvent('ident.membership.removed', ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001', 'role' => 'member',
            'organization_id' => $organization ?? $this->ident->organization])->assertNoContent();
    }

    private function disabled(): void
    {
        $this->postPlatformEvent('ident.user.disabled', ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001'])->assertNoContent();
    }

    /** Link aus der einzigen Mitteilung. */
    private function link(): string
    {
        $url = '';
        Mail::assertQueued(AccountResting::class, 1);
        Mail::assertQueued(AccountResting::class, function (AccountResting $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        return $url;
    }

    /** Ziel des Formulars mit dieser Aktion auf der Seite. */
    private function form(string $url, string $action): string
    {
        $page = (string) $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('~action="([^"]*/'.$action.'\?[^"]*)"~', $page, $match), $action);

        return html_entity_decode($match[1]);
    }

    /** Eigene Adresse angeben, Link öffnen; Ziel des Formulars zum Abschliessen. */
    private function own(string $url): string
    {
        $this->post($this->form($url, 'uebernehmen'), ['email' => 'Mia@privat.example'])->assertRedirect('/anmelden')->assertSessionHas('status');
        $link = '';
        Mail::assertQueued(ConfirmAdoption::class, function (ConfirmAdoption $mail) use (&$link): bool {
            $link = $mail->url;

            return $mail->hasTo('mia@privat.example');
        });
        $this->assertStringNotContainsString('privat.example', $link);

        $this->get($link)->assertOk()->assertDontSee('Konto jetzt löschen');

        return $this->form($link, 'abschliessen');
    }

    public function test_konto_ruht_und_wird_geloescht(): void
    {
        $user = $this->fromIdent();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->removed();
        $this->removed();
        $this->assertSame('blocked', $user->fresh()->status);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertCount(1, $this->securityEvents('account.ident_ended'));
        $this->link();

        // auch lokal keine Anmeldung, und die Verwaltung hebt das Ruhen nicht auf
        $this->post('/anmelden', ['email' => $user->email, 'password' => 'ein-langes-Test-Passwort-1']);
        $this->assertGuest();
        try {
            app(AccountManager::class)->unblock(null, $user->fresh());
            $this->fail('Das Ruhen liess sich aufheben.');
        } catch (AccessDenied) {
        }

        $this->travel(29)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
        $this->travel(2)->days();
        $this->artisan('glossary:loeschfristen', ['--trocken' => true]);
        $this->assertNotNull($user->fresh());
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    public function test_anmeldung_fuer_eine_andere_schule_holt_es_zurueck(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->platformRoles();
        $this->viaIdent('/anmelden/extern/ident');   // ohne Zuweisung ruht es weiter
        $this->assertGuest();
        $this->assertNotNull($user->fresh()->ident_ended_at);

        $this->platformRoles('moderator');
        $this->flushSession();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['active', null], [$user->fresh()->status, $user->fresh()->ident_ended_at]);
    }

    public function test_sperre_der_verwaltung_bleibt(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $url = $this->link();
        app(AccountManager::class)->block(null, $user->fresh());
        $this->get($url)->assertRedirect('/anmelden');
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertGuest();
        $this->assertSame('blocked', $user->fresh()->status);
    }

    public function test_uebernehmen(): void
    {
        config(['glossary.registration_open' => true]);
        $user = $this->fromIdent();
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user);
        $this->removed();
        $url = $this->link();
        $this->assertStringNotContainsString('schule.example', $url);
        $this->get(str_replace('konto-ruht/', 'konto-ruht/x', $url))->assertNotFound();
        $this->get($url.'x')->assertForbidden();
        $request = $this->form($url, 'uebernehmen');
        $this->post($request, ['email' => $user->email])->assertSessionHasErrors('email');   // nie allein mit der Adresse aus Ident
        $this->person('noe@privat.example');
        $this->post($request, ['email' => 'noe@privat.example'])->assertSessionHas('status');   // vergeben: gleiche Antwort, kein Link
        Mail::assertNotQueued(ConfirmAdoption::class);
        $adopt = $this->own($url);
        $this->assertSame('blocked', $user->fresh()->status);   // der Aufruf allein ändert nichts

        $data = ['first_name' => 'Mia', 'last_name' => 'Muster', 'password' => 'Ein-langes-Kennwort-2026', 'password_confirmation' => 'Ein-langes-Kennwort-2026'];
        $this->post($adopt, $data)->assertSessionHasErrors('datenschutz');
        $this->post($adopt, $data + ['datenschutz' => '1'])->assertRedirect('/anmelden')->assertSessionHas('status');
        $fresh = $user->fresh();
        $this->assertSame(['active', false, true, 'Mia Muster', null], [$fresh->status, $fresh->is_from_ident, $fresh->has_password, $fresh->name, $fresh->ident_ended_at]);
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->assertSame([null, Proposal::ANONYMOUS], [$proposal->fresh()->author_id, $proposal->fresh()->author_label]);
        $this->assertCount(1, $this->securityEvents('account.ident_adopted'));
        $this->post($adopt, $data + ['datenschutz' => '1'])->assertSessionHasErrors('email');   // nur einmal
        $this->assertSame('mia@privat.example', $fresh->email);
        $this->post('/anmelden', ['email' => 'mia@privat.example', 'password' => 'Ein-langes-Kennwort-2026']);
        $this->assertAuthenticatedAs($fresh);
        $this->travel(40)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
    }

    public function test_uebernehmen_mit_vorschlaegen_und_ohne_registrierung(): void
    {
        config(['glossary.registration_open' => false]);
        $user = $this->fromIdent();
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user);
        $this->removed();
        $url = $this->link();
        $this->get($url)->assertOk()->assertDontSee('Als eigenes Konto übernehmen');
        config(['glossary.registration_open' => true]);
        $this->post($this->own($url), ['first_name' => 'Mia', 'last_name' => 'Muster', 'password' => 'Ein-langes-Kennwort-2026',
            'password_confirmation' => 'Ein-langes-Kennwort-2026', 'datenschutz' => '1', 'beitraege' => '1'])->assertSessionHas('status');
        $this->assertSame($user->id, $proposal->fresh()->author_id);
    }

    public function test_sofort_loeschen(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->post($this->form($this->link(), 'loeschen'))->assertRedirect('/anmelden')->assertSessionHas('status');
        $this->assertNull($user->fresh());
    }

    /** Ein eigenes Konto bleibt nutzbar und verliert nach der Frist nur die Verknüpfung (MX6). */
    public function test_eigenes_konto_verliert_nur_die_verknuepfung(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->removed();
        $this->assertSame('active', $user->fresh()->status);
        Mail::assertNotQueued(AccountResting::class);
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertSame('active', $user->fresh()?->status);
        $this->assertNull($user->fresh()->ident_ended_at);
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED_ENDED);
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $user->id]);   // wie nach dem Abgleich (VK14 d)
    }

    /** Sicherung von vor dem Lösen nach der Frist: Verknüpfung und neues Konto brauchen weiter die Freigabe (VK14 d). */
    public function test_wiederherstellung_behaelt_das_loesen_nach_der_frist(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $link = (array) DB::table(Federation::TABLE)->first();
        $user->forceFill(['ident_ended_at' => now()->subDays(31)])->save();
        $this->assertSame(1, RestingAccounts::unlinkDue(false));
        DB::table(IdentityLinks::BLOCKS)->delete();
        DB::table(IdentityLinks::BLOCKED_IDENTITIES)->delete();
        DB::table(Federation::TABLE)->insert(['linked_at' => now()->subDays(40)] + $link);

        $this->assertSame(1, CoreBackup::dropDissolvedLinks(CarbonImmutable::now()->subHour()));
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id]);
        $this->assertDatabaseHas(IdentityLinks::BLOCKED_IDENTITIES, ['account_id' => $user->id]);
    }

    public function test_ohne_anmeldung_nach_zwoelf_monaten(): void
    {
        $user = $this->fromIdent();
        $own = $this->person('noe@schule.example');
        foreach ([$user, $own] as $account) {
            $account->forceFill(['last_login_on' => now()->subMonths(12)->toDateString()])->save();
        }
        $this->artisan('glossary:loeschfristen');
        Mail::assertQueued(InactivityNotice::class, 1);
        Mail::assertQueued(InactivityNotice::class, fn (InactivityNotice $m): bool => $m->months === 12 && $m->hasTo('neu@schule.example'));
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
        $this->assertNotNull($own->fresh());
    }

    /** Sperrt Ident die Person nach dem Austritt, ist das Konto nicht mehr übernehmbar; die Reihenfolge spielt keine Rolle. */
    public function test_sperre_aus_ident_gilt_auch_im_ruhen(): void
    {
        config(['glossary.registration_open' => true]);
        $user = $this->fromIdent();
        $this->removed();
        $this->assertTrue(RestingAccounts::adoptable($user->fresh()));
        $this->disabled();
        $this->assertNotNull($user->fresh()->ident_blocked_at);
        $this->assertFalse(RestingAccounts::adoptable($user->fresh()));
        $this->get($this->link())->assertRedirect('/anmelden');

        $user->fresh()->forceFill(['status' => 'active', 'ident_blocked_at' => null, 'ident_ended_at' => null])->save();
        $this->disabled();
        $this->removed();
        $this->assertFalse(RestingAccounts::adoptable($user->fresh()));
        Mail::assertQueued(AccountResting::class, 1);   // gesperrt: kein Angebot, das nicht gilt
    }

    /** Meldet der Abgleich das Konto als in Ident gelöscht, gibt es keine Übernahme mehr, auch nicht über einen früheren Link (GR8). */
    public function test_in_ident_geloescht_schliesst_die_uebernahme_aus(): void
    {
        config(['glossary.registration_open' => true]);
        $user = $this->fromIdent();
        $this->removed();
        $url = $this->link();
        $adopt = $this->own($url);
        $this->mark($user, IdentReconciliation::ACCOUNT_SCOPE, 'unknown');
        $this->post($adopt, ['first_name' => 'Mia', 'last_name' => 'Muster', 'password' => 'Ein-langes-Kennwort-2026', 'password_confirmation' => 'Ein-langes-Kennwort-2026', 'datenschutz' => '1'])
            ->assertSessionHasErrors('email');
        $this->assertTrue($user->fresh()->is_from_ident);
        $this->assertStringNotContainsString('/uebernehmen', (string) $this->get($url)->assertOk()->getContent());
        $this->post($this->form($url, 'loeschen'));   // löschen kann sie es weiterhin sofort
        $this->assertNull($user->fresh());
    }

    /** MX13: Eine Sperre aus Ident endet mit der Anmeldung dort; die Verwaltung hebt sie nicht auf, ihre eigene bleibt daneben. */
    public function test_sperre_aus_ident_und_der_verwaltung_gelten_einzeln(): void
    {
        IdentTransitions::connect();
        $user = $this->fromIdent();
        $actor = $this->person('betrieb@schule.example', true);
        $this->localPlatformRole($actor, 'operator');
        $this->localPlatformRole($actor, 'user_manager');
        $manager = app(AccountManager::class);
        $this->disabled();
        $this->assertSame([null, 'blocked'], [$user->fresh()->blocked_at, $user->fresh()->status]);
        $this->actingAs($actor->fresh())->withSession([StepUp::SESSION => now()->getTimestamp()])->get('/konto');
        try {
            $manager->unblock(auth()->user(), $user->fresh());
            $this->fail('Die Sperre aus Ident darf nicht fallen.');
        } catch (AccessDenied $e) {
            $this->assertStringContainsString('EduKSX-Ident hat das Konto gesperrt', $e->getMessage());
        }
        $this->assertFalse($user->fresh()->maySignIn());

        // der Abgleich weckt zwar, hebt die Sperre aber nicht auf
        RestingAccounts::resume($user->fresh());
        $this->assertSame('blocked', $user->fresh()->status);

        $this->post('/abmelden');
        $this->flushSession();
        $manager->block(null, $user->fresh());
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident');   // so kurz nach der Meldung könnte die Anmeldung von vorher stammen
        $this->assertNotNull($user->fresh()->ident_blocked_at);
        $this->later();
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertGuest();
        $this->assertSame([null, 'blocked'], [$user->fresh()->ident_blocked_at, $user->fresh()->status]);

        $this->disabled();
        $manager->unblock(null, $user->fresh());   // der Serverbefehl hebt beides auf
        $this->assertSame(['active', null], [$user->fresh()->status, $user->fresh()->ident_blocked_at]);

        // beide Sperren: Die Verwaltung hebt nur die eigene auf
        $this->disabled();
        $manager->block(null, $user->fresh());
        $this->actingAs($actor->fresh())->withSession([StepUp::SESSION => now()->getTimestamp()])->get('/konto');
        $manager->unblock(auth()->user(), $user->fresh());
        $this->assertSame([null, 'blocked'], [$user->fresh()->blocked_at, $user->fresh()->status]);
        $this->assertNotNull($user->fresh()->ident_blocked_at);
        $this->post('/abmelden');

        $this->later();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['active', null], [$user->fresh()->status, $user->fresh()->ident_blocked_at]);
        $this->assertDatabaseHas('security_events', ['action' => 'account.ident_unblocked', 'target_id' => $user->id, 'actor_id' => null]);
    }

    /** Beide Sperren überstehen das Zurückspielen einer Sicherung getrennt, auch wenn die andere schon darin steht. */
    public function test_sperren_halten_nach_dem_zurueckspielen_getrennt(): void
    {
        $user = $this->fromIdent();
        $since = CarbonImmutable::now();
        $this->travel(1)->minutes();
        $this->disabled();
        app(AccountManager::class)->block(null, $user->fresh());
        $user->fresh()->forceFill(['blocked_at' => null])->save();   // die Sicherung kennt nur die Sperre aus Ident
        CoreBackup::reconcileAccountState($since);
        $this->assertNotNull($user->fresh()->blocked_at);
        $user->fresh()->forceFill(['ident_blocked_at' => null])->save();   // die Sicherung kennt nur die Sperre der Verwaltung
        CoreBackup::reconcileAccountState($since);
        $this->assertNotNull($user->fresh()->ident_blocked_at);
    }

    /** Eine Meldung, dass Ident das Konto gelöscht hat, gilt auch im Ruhen durch den Abgleich sofort. */
    public function test_loeschung_aus_ident_gilt_auch_im_ruhen_durch_den_abgleich(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->mark($user, IdentReconciliation::REST_SCOPE, 'removed');
        $this->postPlatformEvent('ident.user.deleted', ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001'])->assertNoContent();
        $this->assertNull($user->fresh());
    }

    /** Kehrt eine von Ident gesperrte Person nie zurück, endet ihr Konto nach 12 Monaten. */
    public function test_gesperrtes_konto_endet_nach_zwoelf_monaten(): void
    {
        $user = $this->fromIdent();
        $user->forceFill(['last_login_on' => now()->subMonths(12)->toDateString()])->save();
        $this->disabled();
        $this->artisan('glossary:loeschfristen');
        Mail::assertQueued(InactivityNotice::class, 1);
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
    }

    /** Verlangt Ident die Löschung während einer Einschränkung, gibt es danach weder Übernahme noch neue Frist. */
    public function test_verlangte_loeschung_waehrend_der_einschraenkung(): void
    {
        config(['glossary.registration_open' => true]);
        $user = $this->fromIdent();
        $this->removed();
        $this->mark($user, IdentReconciliation::REST_SCOPE, 'removed');
        app(ProcessingRestriction::class)->restrict($user->fresh(), 'DS-2026-001', now()->addDays(80)->toDateString(), $this->responsible());
        $this->postPlatformEvent('ident.user.deleted', ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001'])->assertServerError();
        $this->app->terminate();
        $this->assertSame([(string) $user->id => IdentHeld::DELETE], IdentHeld::open());
        $this->travel(40)->days();   // auch nach Ablauf der Frist gibt es keine Nachfrist
        app(ProcessingRestriction::class)->lift($user->fresh(), $this->responsible());
        $this->assertNull($user->fresh());
        Mail::assertNotQueued(RestrictionEnded::class);
    }

    private function responsible(): User
    {
        $user = User::query()->where('email', 'durch@eduksx.example')->first();
        if ($user === null) {
            $user = $this->userWithRoles([Role::USER], 'durch@eduksx.example');
            $this->linkIdent($user, 'fake-sub-0099');   // Rechte aus Ident sind ohne Sitzung nicht bekannt
        }

        return $user->fresh() ?? $user;
    }

    /** Die Nachfrist gibt es auch bei Konten aus Ident nur einmal; erneut eingeschränkt, ruht ihr Rest (P48). */
    public function test_nachfrist_beginnt_auch_bei_konten_aus_ident_nicht_neu(): void
    {
        $restriction = app(ProcessingRestriction::class);
        $user = $this->fromIdent();
        $restriction->restrict($user, 'DS-2026-001', now()->addDays(80)->toDateString(), $this->responsible());
        $this->removed();
        $this->travel(40)->days();
        $this->assertTrue($restriction->lift($user->fresh(), $this->responsible()));
        $this->travel(20)->days();
        foreach (['DS-2026-001' => 80, 'DS-2026-002' => 91] as $case => $days) {   // neue Nummer, höchstens 90 Tage
            try {
                $restriction->restrict($user->fresh(), $case, now()->addDays($days)->toDateString(), $this->responsible());
                $this->fail('Eingeschränkt');
            } catch (AccessDenied) {
                $this->assertFalse($user->fresh()->is_processing_restricted);
            }
        }
        $restriction->restrict($user->fresh(), 'DS-2026-002', now()->addDays(80)->toDateString(), $this->responsible());
        $this->assertSame(10, $user->fresh()->restriction_grace_left_days);
        $this->travel(5)->days();   // die 30 Tage aus Ident wären noch nicht um
        $this->assertTrue(ProcessingRestriction::expired($user->fresh()));
        $restriction->lift($user->fresh(), $this->responsible());
        $this->assertSame(now()->addDays(10)->toDateString(), RestingAccounts::until($user->fresh())?->toDateString());
        $until = RestingAccounts::until($user->fresh());
        CoreBackup::reapplyAccountState(CarbonImmutable::now()->subHour());   // das mitgeteilte Datum übersteht eine Wiederherstellung
        $this->assertTrue($until?->equalTo(RestingAccounts::until($user->fresh())) === true);
        $this->travel(9)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
        $this->travel(2)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
    }

    /** Hat auch die Verwaltung das Konto vorgemerkt, gilt «Ihr Konto ruht» nicht; die Person erhält trotzdem eine Mitteilung. */
    public function test_mitteilung_auch_bei_vorgemerktem_konto_aus_ident(): void
    {
        $user = $this->fromIdent();
        $user->forceFill(['email_verified_at' => now()])->save();
        app(AccountManager::class)->scheduleDeletion(null, $user);
        app(ProcessingRestriction::class)->restrict($user->fresh(), 'DS-2026-001', now()->addDays(80)->toDateString(), $this->responsible());
        $this->removed();
        $this->travel(40)->days();
        $this->assertTrue(app(ProcessingRestriction::class)->lift($user->fresh(), $this->responsible()));
        Mail::assertNotQueued(AccountResting::class);
        Mail::assertQueued(RestrictionEnded::class, fn (RestrictionEnded $m): bool => ! $m->keepable);
    }

    private function later(): void
    {
        $this->flushSession();
        $this->travel(11)->minutes();
        $this->synced('00000000-0000-0000-0000-000000000000');
        $this->synced($this->ident->organization);
        $this->freshRequest();
    }

    private function mark(User $user, string $scope, string $status): void
    {
        $now = now('UTC')->format('Y-m-d H:i:s');
        DB::table(IdentReconciliation::MARKS)->insert(['id' => (string) Str::uuid7(), 'account_id' => (string) $user->id, 'organization_id' => $scope,
            'status' => $status, 'state_id' => (string) Str::uuid7(), 'run_id' => (string) Str::uuid7(), 'first_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
    }

    /** Auflage 173: Nach einer eingeschränkten Bearbeitung beginnt die Frist neu, mit Mitteilung. */
    public function test_nach_eingeschraenkter_bearbeitung_beginnt_die_frist_neu(): void
    {
        $user = $this->fromIdent();
        $manager = app(AccountManager::class);
        $before = CarbonImmutable::now();
        $this->travel(1)->minutes();
        app(ProcessingRestriction::class)->restrict($user, 'DS-2026-001', now()->addDays(80)->toDateString(), $this->responsible());
        $this->removed();
        $this->mark($user, IdentReconciliation::REST_SCOPE, 'removed');
        Mail::assertNotQueued(AccountResting::class);
        $this->travel(40)->days();
        app(ProcessingRestriction::class)->lift($user->fresh(), $this->responsible());
        Mail::assertQueued(AccountResting::class, 1);
        $start = $user->fresh()->ident_ended_at;
        $this->assertSame(now('UTC')->toDateTimeString(), (string) DB::table(IdentReconciliation::MARKS)->value('first_seen_at'));   // auch der Abgleich zählt neu
        $user->fresh()->forceFill(['ident_ended_at' => $before])->save();
        CoreBackup::reconcileAccountState($before);   // und die neue Frist hält nach dem Zurückspielen
        $this->assertTrue($start->equalTo($user->fresh()->ident_ended_at));
        $this->travel(29)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
        $this->travel(2)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertNull($user->fresh());
    }

    /** Eine Schule, die das Glossary nicht führt, bewirkt nichts; ohne Rollen aus Ident enden nur die Sitzungen. */
    public function test_fremde_schule_und_ohne_rollen(): void
    {
        $user = $this->fromIdent();
        DB::table('sessions')->insert(['id' => 's0', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->removed((string) Str::uuid7());
        $this->assertDatabaseHas('sessions', ['user_id' => $user->id]);
        $this->assertSame(['active', null], [$user->fresh()->status, $user->fresh()->ident_ended_at]);

        config(['eduksx.access_state.local_with_ident' => false]);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->removed();
        $this->assertSame(['active', null], [$user->fresh()->status, $user->fresh()->ident_ended_at]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    }

    /** Wer während des Löschlaufs zurückkehrt, behält das Konto. */
    public function test_loeschlauf_prueft_den_aktuellen_stand(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->travel(31)->days();
        $loaded = RestingAccounts::due()->firstOrFail();
        RestingAccounts::resume($user->fresh());
        RestingAccounts::deleteIfDue($loaded, fn (User $user) => $user->delete());
        $this->assertSame('active', $user->fresh()?->status);

        $user->fresh()->delete();
        $this->assertFalse(RestingAccounts::resume($loaded));
    }

    public function test_eingeschraenkte_bearbeitung_behaelt_die_verknuepfung(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->removed();
        $user->fresh()->forceFill(['is_processing_restricted' => true])->save();
        $this->travel(31)->days();
        $this->artisan('glossary:loeschfristen');
        $this->assertSame(1, DB::table(Federation::TABLE)->count());
        Mail::assertNotQueued(SecurityNotice::class);
    }

    /** Eine Sicherung von vor der Übernahme bringt weder die Verknüpfung noch die Fristen für Konten aus Ident zurück. */
    public function test_uebernahme_haelt_nach_dem_zurueckspielen(): void
    {
        config(['glossary.registration_open' => true]);
        $user = $this->fromIdent();
        $user->forceFill(['inactivity_notice_sent_at' => now()])->save();
        $links = DB::table(Federation::TABLE)->get()->map(fn (object $row): array => (array) $row)->all();
        $since = CarbonImmutable::now();
        $this->travel(1)->minutes();
        $this->removed();
        $this->travel(1)->minutes();
        $this->assertTrue(RestingAccounts::adopt($user->fresh(), 'mia@privat.example', 'Mia', 'Muster', 'Ein-langes-Kennwort-2026', false));
        $this->assertNull($user->fresh()->inactivity_notice_sent_at);
        $this->assertFalse(RestingAccounts::adopt($user->fresh(), 'eva@privat.example', 'Eva', 'Muster', 'Ein-langes-Kennwort-2027', false));

        // Stand der Sicherung
        $user->fresh()->forceFill(['is_from_ident' => true, 'has_password' => false])->save();
        DB::table(Federation::TABLE)->insert($links);
        $proposal = app(ProposalService::class)->submit(null, ['official_abbreviation' => 'XY', 'official_name' => 'Beispiel'], 'Test', $user->fresh());
        $this->assertSame([(string) $user->id], CoreBackup::reconcileAccountState($since)['review']);
        CoreBackup::dropDissolvedLinks($since);
        $this->assertSame([false, 'blocked'], [$user->fresh()->is_from_ident, $user->fresh()->status]);   // Adresse aus Ident, bis die Verwaltung geprüft hat
        $this->assertNull($proposal->fresh()->author_id);
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    /** Auch wer sich nach dem Lösen neu verknüpft hat und dann austritt, behält das eigene Konto. */
    public function test_eigenes_konto_bleibt_eigenes_nach_dem_zurueckspielen(): void
    {
        $user = $this->fromIdent();
        $since = CarbonImmutable::now();
        Audit::log($user, $user, 'identity.unlinked', ['provider' => 'ident']);
        $this->travel(1)->minutes();
        Audit::log(null, $user, 'account.ident_ended', null, 'ok', 'EduKSX-Ident');
        CoreBackup::reconcileAccountState($since);
        $fresh = $user->fresh();
        $this->assertSame([false, 'active'], [$fresh->is_from_ident, $fresh->status]);
        $this->assertNotNull($fresh->ident_ended_at);
    }

    public function test_ohne_rollen_aus_ident_ruht_die_frist(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->travel(31)->days();
        config(['eduksx.access_state.local_with_ident' => false]);
        $this->artisan('glossary:loeschfristen');
        $this->assertNotNull($user->fresh());
    }

    public function test_sperre_der_verwaltung_haelt_nach_dem_zurueckspielen(): void
    {
        $user = $this->fromIdent();
        $this->removed();
        $this->travel(1)->minutes();
        $since = CarbonImmutable::now();
        app(AccountManager::class)->block(null, $user->fresh());
        $user->fresh()->forceFill(['blocked_at' => null])->save();
        CoreBackup::reconcileAccountState($since);
        $this->assertNotNull($user->fresh()->blocked_at);
    }

    /** Ist die Anbindung aus, nimmt das Glossary die Meldung nicht still entgegen: Ident versucht es erneut. */
    public function test_meldung_bei_ausgeschalteter_anbindung(): void
    {
        $this->fromIdent();
        foreach (['eduksx:ident.membership.removed', 'eduksx:ident.organization.deleted'] as $event) {
            $this->assertTrue(Event::hasListeners($event));
        }
        config(['eduksx.federation.ident_provider' => null]);
        $this->postPlatformEvent('ident.membership.removed', ['user_id' => (string) Str::uuid7(), 'subject' => 'fake-sub-0001', 'role' => 'member',
            'organization_id' => $this->ident->organization])->assertStatus(500);
    }

    /** Nach dem Zurückspielen ruht wieder, was seither ruhte; wer seither zurück ist, wird nicht gelöscht. */
    public function test_nach_dem_zurueckspielen(): void
    {
        $since = CarbonImmutable::now()->subMinute();
        $user = $this->fromIdent();
        $this->removed();
        $user->fresh()->forceFill(['status' => 'active', 'ident_ended_at' => null])->save();
        CoreBackup::reconcileAccountState($since);
        $this->assertTrue(RestingAccounts::rests($user->fresh()));

        $this->travel(1)->minutes();
        RestingAccounts::resume($user->fresh());
        $user->fresh()->forceFill(['status' => 'blocked', 'ident_ended_at' => now()])->save();
        $this->assertSame([(string) $user->id], CoreBackup::reconcileAccountState($since)['review']);
        $this->assertNull($user->fresh()->ident_ended_at);
    }
}
