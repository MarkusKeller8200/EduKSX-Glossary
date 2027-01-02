<?php

namespace Tests\Feature;

use App\Data\PersonalData;
use App\Mail\SecurityNotice;
use App\Models\Role;
use App\Models\User;
use App\Support\GlossarySystemChecks;
use App\Support\History;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Security\SecurityLog;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdent;

/** Anmeldung mit EduKSX-Ident (#185, #202): anmelden, verknüpfen, lösen, abmelden. */
final class IdentAnmeldungTest extends TestCase
{
    use WithIdent;

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    private function person(string $email = 'lea@schule.example', bool $twoFactor = false): User
    {
        return $this->userWithRoles([Role::USER], $email, $twoFactor);
    }

    /**
     * Zu Ident und zurück, wie im Browser. Ist die Identität noch nicht verknüpft, verlangt das Glossary ohne Anmeldung
     * eine zweite, neue Anmeldung bei Ident.
     */
    private function viaIdent(?TestResponse $start = null): TestResponse
    {
        $response = $start ?? $this->get('/anmelden/extern/ident');
        $response->assertRedirectContains(FakeIdent::ISSUER);
        $response = $this->get($this->ident->authorize((string) $response->headers->get('Location')));
        $location = (string) $response->headers->get('Location');

        return str_starts_with($location, FakeIdent::ISSUER.'/oauth/') ? $this->get($this->ident->authorize($location)) : $response;
    }

    /** Verknüpfen aus «Mein Konto». */
    private function startLink(array $data = []): TestResponse
    {
        return $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD, ...$data]);
    }

    private function code(): string
    {
        return Totp::code(self::TOTP_SECRET);
    }

    public function test_knopf_und_nur_openid(): void
    {
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('ident', true)->where('identFehler', false));

        $this->viaIdent();

        $this->assertSame('openid', $this->ident->authorizations[0]['scope']);
        $this->assertSame('S256', $this->ident->authorizations[0]['code_challenge_method']);
    }

    public function test_verknuepftes_konto_meldet_sich_an_und_bei_ident_ab(): void
    {
        $user = $this->person();
        $this->linkIdent($user);

        $this->viaIdent()->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(today()->toDateString(), $user->fresh()?->last_login_on?->toDateString());
        $this->assertCount(1, $this->securityEvents('login.succeeded'));

        $this->post('/abmelden')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session')->assertSessionHas('inertia.clear_history', true);
        $this->assertGuest();
        $this->assertCount(1, $this->securityEvents('logout.succeeded'));
    }

    public function test_abmelden_aus_der_oberflaeche_verlaesst_die_seite(): void
    {
        $this->linkIdent($this->person());
        $this->viaIdent();

        $response = $this->withHeaders(['X-Inertia' => 'true'])->post('/abmelden');

        $response->assertStatus(409);
        $this->assertStringStartsWith(FakeIdent::ISSUER, (string) $response->headers->get('X-Inertia-Location'));
        $this->assertGuest();
    }

    public function test_lokal_angemeldet_fuehrt_das_abmelden_nicht_zu_ident(): void
    {
        $this->person();
        $this->post('/anmelden', ['email' => 'lea@schule.example', 'password' => self::PASSWORD]);

        $this->post('/abmelden')->assertRedirect('/');
        $this->assertSame([], $this->securityEvents('logout.succeeded'));
    }

    public function test_eigener_zweiter_faktor_gilt_weiter(): void
    {
        $user = $this->person(twoFactor: true);
        $this->linkIdent($user);

        $this->viaIdent()->assertRedirect('/anmelden/code');
        $this->assertGuest();
        $this->post('/anmelden/code', ['code' => $this->code()])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('ok', $this->securityEvents('login.second_factor')[0]->result);
        $this->post('/abmelden')->assertRedirectContains(FakeIdent::ISSUER);
    }

    public function test_abgebrochener_zweiter_faktor_ist_erkennbar_und_vergisst_ident(): void
    {
        $user = $this->person(twoFactor: true);
        $this->person('remo@schule.example');
        $this->linkIdent($user);
        $this->viaIdent();

        $this->post('/anmelden/code/abbrechen')->assertRedirect('/anmelden')->assertSessionMissing(Federation::SESSION_PROVIDER);

        $this->assertSame('failed', $this->securityEvents('login.second_factor')[0]->result);
        $this->post('/anmelden', ['email' => 'remo@schule.example', 'password' => self::PASSWORD]);
        $this->post('/abmelden')->assertRedirect('/');
    }

    public function test_lokale_anmeldung_nach_offenem_ident_vergisst_ident(): void
    {
        $this->linkIdent($this->person(twoFactor: true));
        $this->person('remo@schule.example');
        $this->viaIdent()->assertRedirect('/anmelden/code');

        $this->post('/anmelden', ['email' => 'remo@schule.example', 'password' => self::PASSWORD])
            ->assertSessionMissing(Federation::SESSION_PROVIDER)->assertSessionMissing(FederatedLogin::SESSION);
    }

    public function test_unbekannte_person_verknuepft_mit_passwort_und_erhaelt_kein_neues_konto(): void
    {
        $user = $this->person();
        $count = User::query()->count();

        $this->viaIdent()->assertRedirect('/anmelden/extern/verknuepfen');
        $this->assertGuest();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->get('/anmelden/extern/verknuepfen')->assertOk()->assertSee('Konto verknüpfen')->assertSee('Passwort vom Glossary')->assertSee('Abbrechen und bei EduKSX-Ident abmelden');

        $this->post('/anmelden/extern/verknuepfen', ['login' => 'lea@schule.example', 'password' => 'falsch'])->assertSessionHasErrors('login');
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->post('/anmelden/extern/verknuepfen', ['login' => 'Lea@Schule.example', 'password' => self::PASSWORD])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id, 'subject' => 'fake-sub-0001']);
        $this->assertSame($count, User::query()->count());
    }

    public function test_verknuepfen_verlangt_den_eingerichteten_zweiten_faktor_genau_einmal(): void
    {
        $user = $this->person(twoFactor: true);
        $this->viaIdent();

        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => self::PASSWORD])->assertSessionHasErrors('login');
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->post('/anmelden/extern/verknuepfen', ['login' => $user->email, 'password' => self::PASSWORD, 'code' => $this->code()])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_gesperrtes_und_eingeschraenktes_konto(): void
    {
        $gesperrt = $this->person();
        $gesperrt->forceFill(['status' => 'blocked'])->save();
        $this->linkIdent($gesperrt);
        $this->viaIdent()->assertRedirect('/anmelden')->assertSessionHas(Federation::FAILURE);
        $this->assertGuest();

        $eingeschraenkt = $this->person('remo@schule.example');
        $eingeschraenkt->forceFill(['is_processing_restricted' => true])->save();
        $this->ident->subject = 'fake-sub-0002';
        $this->viaIdent()->assertRedirect('/anmelden/extern/verknuepfen');
        $this->post('/anmelden/extern/verknuepfen', ['login' => $eingeschraenkt->email, 'password' => self::PASSWORD])->assertSessionHasErrors('login');
        $this->assertDatabaseMissing(Federation::TABLE, ['subject' => 'fake-sub-0002']);
    }

    public function test_abbrechen_verwirft_die_verknuepfung_und_meldet_bei_ident_ab(): void
    {
        $this->get('/anmelden/ident/abbrechen')->assertRedirect('/anmelden');
        $this->viaIdent();

        $this->get('/anmelden/ident/abbrechen')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');

        $this->get('/anmelden/extern/verknuepfen')->assertRedirect('/anmelden');
    }

    public function test_abbrechen_nach_abgelaufener_bestaetigung_meldet_auch_bei_ident_ab(): void
    {
        $this->viaIdent();
        $this->travel(11)->minutes();
        $this->get('/anmelden/ident/abbrechen')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');
        $this->get('/anmelden/ident/abbrechen')->assertRedirect('/anmelden');
    }

    public function test_kontoloeschung_in_einer_sitzung_ueber_ident_meldet_dort_ab(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->viaIdent();
        $this->assertAuthenticatedAs($user);
        $this->post('/konto/loeschen', ['password' => self::PASSWORD])->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');
        $this->assertGuest();
        $this->assertNull($user->fresh());
        $this->assertDatabaseMissing('security_events', ['action' => 'logout.succeeded', 'target_id' => $user->id]);
        $this->assertDatabaseMissing('security_events', ['action' => 'logout.succeeded', 'actor_id' => $user->id]);
    }

    public function test_verknuepfen_und_loesen_in_mein_konto(): void
    {
        $user = $this->person(twoFactor: true);
        $this->actingAs($user);

        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.ch']);
        $this->post('/konto/anmeldedienste/ident', ['password' => 'falsch', 'code' => $this->code()])->assertSessionHasErrors('ident');
        $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD])->assertSessionHasErrors('ident');
        $this->viaIdent($this->startLink(['code' => $this->code()]))->assertRedirect('/konto')->assertSessionHas('status');

        $this->assertAuthenticatedAs($user);
        $id = (string) DB::table(Federation::TABLE)->where('account_id', $user->id)->value('id');
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.verknuepfungen.0.id', $id)->missing('ident.verknuepfungen.0.subject'));

        auth()->user()?->forceFill(['two_factor_last_step' => null])->save();   // derselbe Code nochmals
        $this->delete("/konto/anmeldedienste/ident/{$id}", ['password' => 'falsch', 'code' => $this->code()])->assertSessionHasErrors('ident');
        $this->delete("/konto/anmeldedienste/ident/{$id}", ['password' => self::PASSWORD, 'code' => $this->code()])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty(Federation::TABLE);
        $this->assertCount(1, $this->securityEvents('identity.unlinked'));
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_LINKED);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_UNLINKED);
    }

    /** Auflage 113: Die offene Sitzung einer anderen Person bei Ident wird nie verknüpft. */
    public function test_verknuepfen_nur_nach_neuer_anmeldung_bei_ident(): void
    {
        $this->ident->freshLogin = false;
        $this->ident->authTime = now()->subHour()->getTimestamp();
        $this->actingAs($this->person());

        $this->viaIdent($this->startLink())->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertSame('login', $this->ident->authorizations[0]['prompt']);

        // Bestätigung in «Mein Konto», danach eine Anmeldung ohne verlangte neue Anmeldung
        $this->startLink();
        $this->viaIdent()->assertRedirect('/konto');
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_verknuepfen_von_der_anmeldeseite_nur_nach_neuer_anmeldung_bei_ident(): void
    {
        $this->ident->freshLogin = false;
        $this->ident->authTime = now()->subHour()->getTimestamp();

        $this->viaIdent()->assertRedirect('/anmelden')->assertSessionMissing(FederatedLogin::SESSION);
        $this->assertCount(2, $this->ident->authorizations);
    }

    public function test_angemeldete_sitzung_wechselt_nie_das_konto(): void
    {
        $lea = $this->person();
        $remo = $this->person('remo@schule.example');
        $this->linkIdent($remo);

        // ohne Bestätigung in «Mein Konto»: keine Wirkung
        $this->actingAs($lea);
        $this->viaIdent()->assertRedirect('/konto');
        $this->assertAuthenticatedAs($lea);

        // mit Bestätigung: Die Identität gehört schon Remo
        $this->viaIdent($this->startLink())->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertAuthenticatedAs($lea);
        $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $lea->id]);
    }

    public function test_bestaetigung_gilt_nur_fuer_das_eigene_konto_und_nur_einmal(): void
    {
        $lea = $this->person();
        $remo = $this->person('remo@schule.example');
        $start = $this->actingAs($lea)->startLink();

        $this->actingAs($remo);
        $this->viaIdent($start)->assertRedirect('/konto');
        $this->actingAs($lea);
        $this->viaIdent()->assertRedirect('/konto');

        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    /** Zweiter Tab: Eine offene Bestätigung darf die inzwischen angemeldete Sitzung nicht übernehmen. */
    public function test_bestaetigungsseite_ist_fuer_angemeldete_gesperrt(): void
    {
        $lea = $this->person(twoFactor: true);
        $remo = $this->person('remo@schule.example');
        $this->post('/anmelden', ['email' => $lea->email, 'password' => self::PASSWORD])->assertRedirect('/anmelden/code');
        $this->viaIdent()->assertRedirect('/anmelden/extern/verknuepfen');
        $this->post('/anmelden/code', ['code' => $this->code()])->assertSessionMissing(FederatedLogin::SESSION);

        $this->get('/anmelden/extern/verknuepfen')->assertRedirect('/konto');
        $this->post('/anmelden/extern/verknuepfen', ['login' => $remo->email, 'password' => self::PASSWORD])->assertRedirect('/konto');

        $this->assertAuthenticatedAs($lea);
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_fehlversuch_verbraucht_die_bestaetigung(): void
    {
        $this->actingAs($this->person())->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]);
        $this->get('/anmelden/extern/ident/rueck?error=access_denied&state=falsch')->assertRedirect('/konto')->assertSessionHasErrors('ident');

        $this->viaIdent()->assertRedirect('/konto');
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_verwaltung_ohne_zweiten_faktor_kann_nicht_verknuepfen(): void
    {
        $admin = $this->userWithRoles([Role::ADMIN], 'admin@example.org', twoFactor: false);
        $this->viaIdent();
        $this->post('/anmelden/extern/verknuepfen', ['login' => $admin->email, 'password' => self::PASSWORD])->assertSessionHasErrors('login');

        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_verknuepfung_mit_anderem_aussteller_wird_gemeldet(): void
    {
        $this->linkIdent($this->person(), issuer: 'https://frueher.example');

        $this->assertContains('Verknüpfungen mit EduKSX-Ident', array_map(fn ($c): string => $c->name, GlossarySystemChecks::run()));
    }

    public function test_fremde_verknuepfung_loesen_geht_nicht(): void
    {
        $id = $this->linkIdent($this->person());

        $this->actingAs($this->person('remo@schule.example'))
            ->delete("/konto/anmeldedienste/ident/{$id}", ['password' => self::PASSWORD])->assertNotFound();
        $this->assertDatabaseHas(Federation::TABLE, ['id' => $id]);
    }

    public function test_letzte_anmeldemethode_bleibt(): void
    {
        $user = $this->person();
        $user->forceFill(['has_password' => false])->save();
        $id = $this->linkIdent($user);

        $this->actingAs($user)->delete("/konto/anmeldedienste/ident/{$id}", ['password' => self::PASSWORD])->assertSessionHasErrors('ident');
        $this->assertDatabaseHas(Federation::TABLE, ['id' => $id]);
    }

    public function test_ident_antwortet_nicht(): void
    {
        $user = $this->person();
        $this->linkIdent($user);
        $this->app->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        Http::fake(['*' => Http::response('', 503)]);

        $this->get('/anmelden/extern/ident')->assertRedirect('/anmelden');
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identFehler', true));
        $this->actingAs($user)->get('/konto')->assertOk();
        $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD])->assertSessionHasErrors('ident');
        // Abbruch beim Verknüpfen: Hinweis in «Mein Konto» statt auf der Anmeldeseite
        $this->get('/anmelden/extern/ident')->assertRedirect('/konto')->assertSessionHasErrors('ident');
    }

    public function test_meine_daten_und_kontoloeschung(): void
    {
        $user = $this->person();
        $this->linkIdent($user);

        $tables = $this->actingAs($user)->get('/konto/meine-daten')->assertOk()->json('tables');
        $this->assertSame('fake-sub-0001', $tables['identity_links']['rows'][0]['subject']);

        $user->delete();
        $this->assertDatabaseEmpty(Federation::TABLE);
    }

    public function test_systemseite_nennt_den_zustand_ohne_geheimnis(): void
    {
        $status = fn (): array => collect(GlossarySystemChecks::run())->mapWithKeys(fn ($c): array => [$c->name => [$c->status, $c->hint]])->all();

        $this->assertSame('eingeschaltet', $status()['Anmeldung mit EduKSX-Ident'][1]);
        $this->assertSame('eingeschaltet', $status()['Sperren und Löschungen aus EduKSX-Ident'][1]);
        config(['eduksx.events.keys' => []]);
        $this->assertStringContainsString('EDUKSX_EVENTS_KEYS', $status()['Sperren und Löschungen aus EduKSX-Ident'][1]);
        $this->assertStringNotContainsString('fake-secret', json_encode($status(), JSON_THROW_ON_ERROR));

        config(['glossary.ident.client_id' => null, 'eduksx.federation.routes' => false]);
        $this->assertStringContainsString('EDUKSX_IDENT_CLIENT_ID', $status()['Anmeldung mit EduKSX-Ident'][1]);
        $this->linkIdent($this->person());
        $this->assertStringContainsString('abgewiesen', $status()['Sperren und Löschungen aus EduKSX-Ident'][1]);
    }

    /** Core #434: Einträge mit der Kennung aus Ident gehören zum Verlauf, fremde nie. */
    public function test_eigener_verlauf_findet_eintraege_mit_der_kennung_aus_ident(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $this->assertTrue(History::mayMissIdentEntries($user));
        $this->linkIdent($user);
        SecurityLog::step('account.blocked', ['type' => 'account', 'id' => 'fake-sub-0001'], 'ok');
        SecurityLog::step('account.blocked', ['type' => 'account', 'id' => 'fake-sub-0002'], 'ok');

        $this->assertFalse(History::mayMissIdentEntries($user));
        $this->assertCount(1, array_filter(History::forUser($user, selfService: true), fn (array $e): bool => $e['was'] === 'Konto gesperrt'));

        // Datenherausgabe: gleicher Umfang, die eigene Kennung bleibt lesbar
        $export = app(PersonalData::class)->export($user);
        $ziele = array_column($export['tables']['security_events']['rows'], 'target_id');
        $this->assertSame(['fake-sub-0001'], $ziele);
        $this->assertStringNotContainsString('Verknüpfung', $export['note']);
    }
}
