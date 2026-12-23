<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Data\PersonalData;
use App\Http\Controllers\Admin\IdentRequestController;
use App\Mail\SecurityNotice;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\LinkRequests;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Zugang nach dem Lösen über die Benutzerverwaltung (#836, KONZEPT-ANMELDUNG VK4 a, b, d). Nur erfundene Daten. */
final class IdentAnfrageTest extends TestCase
{
    use WithIdentRoles {
        setUp as private setUpRoles;
    }

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    private User $erste;

    private User $zweite;

    private User $dritte;

    protected function setUp(): void
    {
        $this->setUpRoles();
        IdentTransitions::connect();
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        $this->travel(-2)->days();
        foreach (['erste', 'zweite', 'dritte'] as $name) {
            $this->{$name} = $this->userWithRoles([Role::USER], "{$name}@verwaltung.example", true);
            $this->localPlatformRole($this->{$name}, 'operator');
            $this->localPlatformRole($this->{$name}, 'user_manager');
        }
        $this->travelBack();
    }

    /** Aktion einer Person der Verwaltung, mit frischem eigenem Code. */
    private function als(User $admin, User $user, string $pfad, array $data = []): TestResponse
    {
        $this->flushSession();
        $this->freshRequest();
        User::query()->toBase()->update(['two_factor_last_step' => null]);
        $this->actingAs($admin->refresh())->withSession([StepUp::SESSION => now()->getTimestamp()]);

        return $this->post("/admin/benutzer/{$user->id}/{$pfad}", $data + ['code' => Totp::code(self::TOTP_SECRET)]);
    }

    /** Die erste Person hat gelöst, die zweite freigegeben. */
    private function geloest(User $user, string $ziel = ''): void
    {
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, subject: 'fake-sub-0001', involved: [(string) $this->erste->id]);
        $this->als($this->zweite, $user, 'ident/freigeben', ['ziel_email' => $ziel])->assertSessionHasNoErrors();
    }

    /** Die Person meldet sich bei Ident an und fordert auf der Seite zum Verknüpfen einen Code an. */
    private function code(): string
    {
        $this->abgemeldet();
        $this->anmelden()->assertRedirect(route('eduksx.federation.link'));
        $this->get(route('eduksx.federation.link'))->assertOk()->assertSee('Code anfordern');
        $this->post(route('eduksx.federation.link.request'))->assertRedirect(route('eduksx.federation.link'));
        $seite = $this->get(route('eduksx.federation.link'))->assertOk()->assertDontSee('Code anfordern');
        $this->assertStringContainsString('no-store', (string) $seite->headers->get('Cache-Control'));
        $this->assertSame(1, preg_match('/[2-9A-Z]{5}-[2-9A-Z]{5}/', (string) $seite->getContent(), $found));
        $this->get(route('eduksx.federation.link'))->assertDontSee($found[0]);

        return $found[0];
    }

    private function abgemeldet(): void
    {
        $this->flushSession();
        $this->app['auth']->guard('web')->logout();
        $this->freshRequest();
    }

    /** Anmeldung über Ident, samt der zweiten Runde mit neuer Anmeldung dort. */
    private function anmelden(): TestResponse
    {
        $response = $this->viaIdent('/anmelden/extern/ident');
        $location = (string) $response->headers->get('Location');

        return str_starts_with($location, FakeIdent::ISSUER) ? $this->get($this->ident->authorize($location)) : $response;
    }

    private function ohnePasswort(): User
    {
        $user = $this->person();
        $user->forceFill(['has_password' => false])->save();
        $this->schoolRole();
        $this->ident->extraClaims = ['email' => 'lea@schule.example', 'email_verified' => true, 'given_name' => 'Lea', 'family_name' => 'Muster'];

        return $user;
    }

    public function test_zweite_person_bestaetigt_das_bisherige_konto(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $code = $this->code();

        foreach ([$this->erste, $this->zweite] as $beteiligt) {
            $this->als($beteiligt, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasErrors('anfrage');
            $this->als($beteiligt, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        }
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => 'AAAAA-AAAAA'])->assertSessionHasErrors('anfrage');
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString($code, (string) json_encode(session(IdentRequestController::RESULT)));
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('ident_verknuepfung.anfrage.bisherige', true)
            ->where('ident_verknuepfung.anfrage.passwort', false)->where('ident_verknuepfung.anfrage.ziel', null)->where('ident_verknuepfung.bestaetigt', true));

        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code])->assertSessionHasErrors('geprueft');
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_CONFIRMED && $m->hasTo('lea@schule.example'));
        $this->assertDatabaseEmpty(Federation::TABLE);   // erst die Person selbst löst es aus
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('ident_verknuepfung.sperre.entschieden', true));

        $this->abgemeldet();
        $this->anmelden()->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $user->id]);
        $this->assertDatabaseEmpty(LinkRequests::TABLE);
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKS);
    }

    public function test_mit_eigenem_passwort_bestaetigt_nur_die_person(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();

        // danach setzt die Person doch ein eigenes: Die Bestätigung der Verwaltung entfällt
        $this->abgemeldet();
        $token = $this->app['auth.password.broker']->createToken($user);
        $this->post('/passwort-zuruecksetzen', ['token' => $token, 'email' => $user->email, 'password' => 'Ein-Neues-Passwort-2026', 'password_confirmation' => 'Ein-Neues-Passwort-2026'])->assertSessionHasNoErrors();
        $this->assertDatabaseEmpty(LinkRequests::TABLE);

        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->assertStringContainsString('eigenes Passwort', session('errors')->first('anfrage'));
    }

    public function test_neues_konto_ersetzt_das_bisherige(): void
    {
        $user = $this->ohnePasswort();
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => Hash::make('fake'), 'created_at' => now()]);
        $this->geloest($user);
        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code])->assertSessionHasErrors('geprueft');
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_NEW_ACCOUNT && $m->hasTo('lea@schule.example'));
        $this->assertSame('active', $user->fresh()->status);

        $this->abgemeldet();
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));
        $neu = User::query()->where('email', 'lea@schule.example')->sole();
        $this->assertNotSame($user->id, $neu->id);
        $this->assertAuthenticatedAs($neu);
        $alt = $user->fresh();
        $this->assertTrue(AccountManager::isReplaced($alt));
        $this->assertFalse($alt->maySignIn());
        $this->assertNotNull($alt->deletion_scheduled_at);
        $this->assertDatabaseEmpty('password_reset_tokens');
        $this->assertStringNotContainsString('lea@schule.example', (string) json_encode(DB::table('data_changes')->get()));
        $this->assertStringContainsString('durch ein neues ersetzt', (string) app(PersonalData::class)->export($alt)['note']);

        $this->als($this->dritte, $alt, 'wiederherstellen')->assertSessionHasErrors(['konto' => 'Die Person hat ein neues Konto erhalten; dieses lässt sich nicht wiederherstellen.']);
        $this->als($this->dritte, $alt, 'entsperren')->assertSessionHasErrors('konto');
        $this->travel(400)->days();
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertNull($user->fresh());
    }

    /** Kommt zwischen Entscheid und Anmeldung etwas dazwischen, entsteht kein zweites Konto. */
    public function test_neues_konto_nicht_bei_eingeschraenkter_bearbeitung(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
        $user->fresh()->forceFill(['is_processing_restricted' => true])->save();

        $this->abgemeldet();
        $anzahl = User::query()->count();
        $this->firstViaIdent()->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame([$anzahl, 'lea@schule.example', 0], [User::query()->count(), $user->fresh()->email, DB::table(Federation::TABLE)->count()]);
        $this->assertSame(['denied'], array_column($this->securityEvents('account.deletion_scheduled'), 'result'));
    }

    public function test_andere_identitaet_nur_mit_eigener_bestaetigung(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $this->ident->subject = 'fake-sub-0009';
        $this->ident->platform = $this->ident->roles = null;
        $this->platformRoles('fake_role');   // ohne Rolle an der Schule bleibt nur das Verknüpfen
        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code]);
        $this->assertFalse(session(IdentRequestController::RESULT)['bisherige']);
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true, 'andere' => true])->assertSessionHasNoErrors();
    }

    public function test_irrtuemlich_verknuepftes_konto(): void
    {
        $user = $this->ohnePasswort();
        $richtig = $this->person('mia@schule.example');
        $fremd = $this->person('ina@andere.example');
        $chef = $this->person('chef@schule.example');
        $organisation = $this->organization($chef);
        foreach ([$user, $richtig] as $mitglied) {
            $organisation->members()->create(['user_id' => $mitglied->id, 'role' => 'member', 'status' => 'active']);
        }
        $fremd->forceFill(['last_login_on' => today()])->save();
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, subject: 'fake-sub-0001', involved: [(string) $this->erste->id]);

        // unbekannt, ausserhalb der Organisation und nie benutzt: gleiche Antwort
        foreach (['niemand@schule.example', 'ina@andere.example', 'mia@schule.example'] as $ziel) {
            $this->als($this->zweite, $user, 'ident/freigeben', ['ziel_email' => $ziel])->assertSessionHasErrors('code');
            $meldungen[] = session('errors')->first('code');
        }
        $this->assertCount(1, array_unique($meldungen));
        $richtig->forceFill(['last_login_on' => today()])->save();
        $this->als($this->zweite, $user, 'ident/freigeben', ['ziel_email' => 'Mia@schule.example'])->assertSessionHasNoErrors();

        $this->abgemeldet();
        $this->actingAs($user->fresh());
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.sperre', ['freigegeben_bis' => null]));   // kein Hinweis auf ein anderes Konto

        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasNoErrors();
        $this->assertSame((string) $richtig->id, session(IdentRequestController::RESULT)['ziel']['id']);
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->als($this->dritte, $user, 'ident-anfrage/zustimmen', ['anfrage' => $code, 'geprueft' => true, 'ziel' => $fremd->id])->assertSessionHasErrors('anfrage');
        $this->als($this->dritte, $user, 'ident-anfrage/zustimmen', ['anfrage' => $code, 'geprueft' => true, 'ziel' => $richtig->id])->assertSessionHasNoErrors();
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_CORRECTED && $m->hasTo($user->email) && ! str_contains($m->render(), 'mia@'));
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_TARGET && $m->hasTo('mia@schule.example') && ! str_contains($m->render(), 'lea@'));
        $auskunft = app(PersonalData::class)->export($richtig)['tables']['identity_link_requests'];
        $this->assertStringNotContainsString((string) $user->id, (string) json_encode($auskunft));

        $this->abgemeldet();
        $this->anmelden()->assertRedirect(route('eduksx.federation.link'));
        $this->post(route('eduksx.federation.link.confirm'), ['login' => 'mia@schule.example', 'password' => self::PASSWORD]);
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $richtig->id]);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id, 'released_until' => null]);
    }

    public function test_nachtraeglich_angelegtes_konto_der_verwaltung_entscheidet_nicht(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $this->dritte->forceFill(['created_at' => now()->addMinute()])->save();
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => 'AAAAA-AAAAA'])->assertSessionHasErrors('anfrage');
        $this->assertStringContainsString('jünger', session('errors')->first('anfrage'));
    }

    /** Sicherung von vor dem Ersetzen: Entscheide verfallen, das bisherige Konto bleibt ersetzt. */
    public function test_wiederherstellung(): void
    {
        $user = $this->ohnePasswort();
        $sicherung = CarbonImmutable::now()->subMinute();
        $this->geloest($user);
        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
        $this->abgemeldet();
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));

        User::query()->where('email', 'lea@schule.example')->sole()->delete();
        $user->fresh()->forceFill(['email' => 'lea@schule.example', 'status' => 'active', 'blocked_at' => null, 'deletion_scheduled_at' => null])->save();
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, subject: 'fake-sub-0001', involved: [(string) $this->erste->id]);
        DB::table(IdentityLinks::BLOCKS)->update(['released_until' => now('UTC')->addDays(3)]);
        CoreBackup::afterRestore($sicherung);

        $alt = $user->fresh();
        $this->assertTrue(AccountManager::isReplaced($alt));
        $this->assertNotNull($alt->deletion_scheduled_at);
        $this->assertDatabaseEmpty(LinkRequests::TABLE);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id, 'released_until' => null]);
    }
}
