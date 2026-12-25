<?php

namespace Tests\Feature;

use App\Access\AccountManager;
use App\Data\PersonalData;
use App\Http\Controllers\Admin\IdentRequestController;
use App\Mail\SecurityNotice;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Support\CoreBackup;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationAudit;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\LinkRequests;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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
        $this->assertEqualsWithDelta(now()->addDays(7)->getTimestamp(), CarbonImmutable::parse(session(IdentRequestController::RESULT)['gueltig_bis'])->getTimestamp(), 60);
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
        // die Verwaltung sieht, was geschehen ist, statt eines Platzhalters und eines Knopfs, der nie gelingt
        $this->actingAs($this->dritte)->get("/admin/benutzer/{$alt->id}")->assertInertia(fn (Assert $p) => $p
            ->where('benutzer.email', 'durch ein neues Konto ersetzt')->where('benutzer.darf_wiederherstellen', false));
        Mail::fake();
        SecurityNotice::sendTo($alt, SecurityNotice::IDENT_RELEASED);
        Mail::assertNothingQueued();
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

    /** Bisheriges Konto, richtiges Konto als Mitglied der Schule und beide Personen der Verwaltung mit Rolle an dieser Schule (VK4 e). */
    private function falschVerknuepft(): array
    {
        $user = $this->ohnePasswort();
        $richtig = $this->person('mia@schule.example');
        $richtig->forceFill(['last_login_on' => today()])->save();
        $schule = Organization::query()->where('platform_id', $this->ident->organization)->sole();
        $schule->members()->create(['user_id' => $richtig->id, 'role' => 'member', 'status' => 'active']);
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, subject: 'fake-sub-0001', involved: [(string) $this->erste->id]);
        $this->linkIdent($this->zweite, 'fake-sub-0102');
        $this->linkIdent($this->dritte, 'fake-sub-0103');

        return [$user, $richtig, $schule];
    }

    /** Aktion einer Person der Verwaltung in einer Sitzung über Ident, für ihre Schule. */
    private function ueberIdent(User $admin, User $user, string $pfad, array $data = []): TestResponse
    {
        [$subject, $platform, $claims] = [$this->ident->subject, $this->ident->platform, $this->ident->extraClaims];
        $this->ident->subject = $admin->is($this->zweite) ? 'fake-sub-0102' : 'fake-sub-0103';
        $this->ident->extraClaims = [];
        $this->platformRoles('operator', 'editor', 'user_manager', 'service_manager', 'moderator');
        $this->abgemeldet();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
        [$this->ident->subject, $this->ident->platform, $this->ident->extraClaims] = [$subject, $platform, $claims];
        $this->freshRequest();

        return $this->withSession([StepUp::SESSION => now()->getTimestamp()])->post("/admin/benutzer/{$user->id}/{$pfad}", $data);
    }

    public function test_irrtuemlich_verknuepftes_konto(): void
    {
        [$user, $richtig] = $this->falschVerknuepft();
        $fremd = $this->person('ina@andere.example');
        $fremd->forceFill(['last_login_on' => today()])->save();
        $this->organization($this->person('chef@andere.example'), name: 'Verein Beispiel')->members()->create(['user_id' => $fremd->id, 'role' => 'member', 'status' => 'active']);

        // lokal angemeldet handelt niemand für eine Organisation
        $this->als($this->erste, $user, 'ident/freigeben', ['ziel_email' => 'mia@schule.example'])->assertSessionHasErrors('ziel_email');
        $meldungen = [session('errors')->first('ziel_email')];
        // unbekannt, ausserhalb der Organisation und nie benutzt: gleiche Antwort
        $richtig->forceFill(['last_login_on' => null])->save();
        foreach (['niemand@schule.example', 'ina@andere.example', 'mia@schule.example'] as $ziel) {
            $this->ueberIdent($this->zweite, $user, 'ident/freigeben', ['ziel_email' => $ziel])->assertSessionHasErrors('ziel_email');
            $meldungen[] = session('errors')->first('ziel_email');
        }
        $this->assertCount(1, array_unique($meldungen));
        $richtig->forceFill(['last_login_on' => today()])->save();
        $this->ueberIdent($this->zweite, $user, 'ident/freigeben', ['ziel_email' => 'Mia@schule.example'])->assertSessionHasNoErrors();
        $this->freshRequest();
        $this->get("/admin/benutzer/{$user->id}")->assertInertia(fn (Assert $p) => $p->where('ident_verknuepfung.organisation', 'Schule 0001'));

        $this->abgemeldet();
        $this->actingAs($user->fresh());
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.sperre', ['freigegeben_bis' => null]));   // kein Hinweis auf ein anderes Konto

        $code = $this->code();
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasNoErrors();
        $this->assertSame((string) $richtig->id, session(IdentRequestController::RESULT)['ziel']);
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/zustimmen', ['anfrage' => $code, 'geprueft' => true, 'ziel' => $fremd->id])->assertSessionHasErrors('anfrage');
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/zustimmen', ['anfrage' => $code, 'geprueft' => true, 'ziel' => $richtig->id])->assertSessionHasNoErrors();
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_CORRECTED && $m->hasTo($user->email) && ! str_contains($m->render(), 'mia@'));
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_TARGET && $m->hasTo('mia@schule.example') && ! str_contains($m->render(), 'lea@'));
        $auskunft = app(PersonalData::class)->export($richtig)['tables']['identity_link_requests'];
        $this->assertStringNotContainsString((string) $user->id, (string) json_encode($auskunft));

        $this->bestaetigen();
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $richtig->id]);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id, 'released_until' => null]);
        $this->assertStringNotContainsString('link_organization', (string) json_encode(session()->all()));
    }

    /** Die Person des Zielkontos meldet sich bei Ident an und bestätigt dort mit ihrem Passwort. */
    private function bestaetigen(): void
    {
        $this->travel(2)->minutes();   // Drosselung der Anmeldung
        $this->abgemeldet();
        $this->anmelden()->assertRedirect(route('eduksx.federation.link'));
        $this->assertStringNotContainsString($this->ident->organization, (string) json_encode(session()->all()));
        $this->post(route('eduksx.federation.link.confirm'), ['login' => 'mia@schule.example', 'password' => self::PASSWORD]);
    }

    /** Das Token der bestätigenden Anmeldung muss genau die Organisation der Freigabe nennen (VK4 e). */
    public function test_anderes_konto_nur_mit_der_organisation_im_token(): void
    {
        [$user, $richtig, $schule] = $this->falschVerknuepft();
        $this->ueberIdent($this->zweite, $user, 'ident/freigeben', ['ziel_email' => 'mia@schule.example'])->assertSessionHasNoErrors();
        $code = $this->code();
        $rollen = $this->ident->roles;
        $eigene = $this->ident->organization;

        // die zweite Person handelt ohne oder für eine andere Organisation
        $anfrage = ['anfrage' => $code, 'geprueft' => true, 'ziel' => $richtig->id];
        $this->ident->roles = null;
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/zustimmen', $anfrage)->assertSessionHasErrors('anfrage');
        $this->andereSchule();
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasNoErrors();
        $this->assertFalse(session(IdentRequestController::RESULT)['zustimmbar']);
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/zustimmen', $anfrage)->assertSessionHasErrors('anfrage');
        [$this->ident->organization, $this->ident->roles] = [$eigene, $rollen];
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/zustimmen', $anfrage)->assertSessionHasNoErrors();
        $versuche = 0;
        $abgewiesen = function () use ($richtig, &$versuche): void {
            $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $richtig->id]);
            $this->assertSame(++$versuche, substr_count((string) json_encode(array_column($this->securityEvents('identity.link_refused'), 'details')), 'identity_blocked'));
        };

        // nur eine Plattformrolle, keine Organisation im Token
        $this->ident->roles = null;
        $this->bestaetigen();
        $abgewiesen();

        // eine andere Schule, die das Glossary ebenfalls führt
        $this->andereSchule();
        $this->bestaetigen();
        $abgewiesen();
        $andere = Organization::query()->where('platform_id', $this->ident->organization)->sole();

        // das Konto hat die Organisation seit der Freigabe gewechselt
        OrganizationMember::query()->where('user_id', $richtig->id)->delete();
        $this->travel(1)->minutes();
        $andere->members()->create(['user_id' => $richtig->id, 'role' => 'member', 'status' => 'active']);
        $this->bestaetigen();
        $abgewiesen();

        [$this->ident->organization, $this->ident->roles] = [$eigene, $rollen];
        $this->bestaetigen();
        $abgewiesen();
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id, 'released_to_id' => $richtig->id]);
        $this->assertSame(0, $schule->members()->count());

        // eine neue Freigabe für die neue Organisation scheitert nicht an der alten
        $this->andereSchule();
        $this->ueberIdent($this->zweite, $user, 'ident/freigeben', ['ziel_email' => 'mia@schule.example'])->assertSessionHasNoErrors();
    }

    private function andereSchule(): void
    {
        $this->ident->organization = '00000000-0000-4000-8000-000000000002';
        $this->synced($this->ident->organization);
        $this->ident->roles = [];
        $this->schoolRole();
    }

    /** Dieselbe Regel, wenn die Person des Zielkontos schon angemeldet ist und aus «Mein Konto» verknüpft. */
    public function test_anderes_konto_aus_mein_konto(): void
    {
        [$user, $richtig] = $this->falschVerknuepft();
        $this->ueberIdent($this->zweite, $user, 'ident/freigeben', ['ziel_email' => 'mia@schule.example'])->assertSessionHasNoErrors();
        $code = $this->code();
        $this->ueberIdent($this->dritte, $user, 'ident-anfrage/zustimmen', ['anfrage' => $code, 'geprueft' => true, 'ziel' => $richtig->id])->assertSessionHasNoErrors();
        $verknuepfen = function () use ($richtig): TestResponse {
            $this->travel(2)->minutes();
            $this->abgemeldet();
            $start = $this->actingAs($richtig->fresh())->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]);

            return $this->get($this->ident->authorize((string) $start->headers->get('Location')));
        };
        [$eigene, $rollen] = [$this->ident->organization, $this->ident->roles];
        $this->ident->roles = null;
        $verknuepfen()->assertSessionHasErrors('ident');
        $this->assertStringContainsString('die Organisation, zu der es gehört', session('errors')->first('ident'));
        $this->andereSchule();
        $verknuepfen()->assertSessionHasErrors('ident');
        $this->assertDatabaseMissing(Federation::TABLE, ['account_id' => $richtig->id]);
        [$this->ident->organization, $this->ident->roles] = [$eigene, $rollen];
        $verknuepfen()->assertSessionHas('status', 'EduKSX-Ident verknüpft.');
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => $richtig->id]);
        $this->assertStringNotContainsString('link_organization', (string) json_encode(session()->all()));
    }

    /** Läuft die offene Verknüpfung ab, ist auch der Prüfwert der Organisation weg. */
    public function test_pruefwert_endet_mit_der_offenen_verknuepfung(): void
    {
        $this->geloest($this->ohnePasswort());
        $this->abgemeldet();
        $this->anmelden()->assertRedirect(route('eduksx.federation.link'));
        $this->assertStringContainsString('link_organization', (string) json_encode(session()->all()));
        $this->travel(11)->minutes();
        $this->get(route('eduksx.federation.link'))->assertRedirect('/anmelden');
        $this->assertStringNotContainsString('link_organization', (string) json_encode(session()->all()));
    }

    /** Bestandsabgleich im laufenden Betrieb (VK4 h): ausgeschlossen ist, wer den angehaltenen Lauf freigegeben hat; bestätigt er sich selbst, niemand. */
    public function test_nach_dem_abgleich_entscheidet_nicht_wer_ihn_freigab(): void
    {
        $user = $this->ohnePasswort();
        foreach ([[], [(string) $this->dritte->id]] as $freigegeben) {
            IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, $freigegeben, 'fake-sub-0001', involved: $freigegeben);
            $this->als($this->zweite, $user, 'ident/freigeben')->assertSessionHasNoErrors();
            $code = $this->code();
            $antwort = $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true]);
            $freigegeben === [] ? $antwort->assertSessionHasNoErrors() : $antwort->assertSessionHasErrors('anfrage');
        }
    }

    /** #891: Die Seite des Kontos zeigt das Feld für den Code nur, wer entscheiden darf. */
    public function test_seite_zeigt_wer_entscheiden_darf(): void
    {
        $user = $this->ohnePasswort();
        $sicht = function (User $admin) use ($user): ?string {
            $this->flushSession();
            $this->freshRequest();
            $this->actingAs($admin->refresh())->withSession([StepUp::SESSION => now()->getTimestamp()]);

            return $this->get("/admin/benutzer/{$user->id}")->assertOk()->viewData('page')['props']['ident_verknuepfung']['entscheid'];
        };
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, subject: 'fake-sub-0001', involved: [(string) $this->erste->id]);
        $this->assertNull($sicht($this->dritte));   // noch nicht freigegeben
        $this->geloest($user);
        $this->assertSame(['beteiligt', 'beteiligt', 'moeglich'], array_map($sicht, [$this->erste, $this->zweite, $this->dritte]));

        DB::table(IdentityLinks::BLOCKS)->update(['involved_ids' => null]);
        $this->assertSame('unbekannt', $sicht($this->dritte));
        $this->assertCount(0, DB::table('security_events')->where('action', 'identity.unlink_refused')->get());   // Ansehen ist kein Versuch
    }

    /** Auch ein verknüpftes Microsoft-Konto ist ein eigenes Anmeldemittel (VK4 f): Dann bestätigt nur die Person selbst. */
    public function test_mit_microsoft_bestaetigt_nur_die_person(): void
    {
        $user = $this->ohnePasswort();
        $user->identities()->create(['provider' => 'microsoft', 'issuer' => 'https://microsoft.example/fake', 'subject' => 'fake-ms-0001']);
        $this->geloest($user);
        $code = $this->code();
        config(['services.microsoft.client_id' => 'fake-client-2', 'services.microsoft.client_secret' => 'fake-secret-0002']);
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasNoErrors();
        $this->assertTrue(session(IdentRequestController::RESULT)['microsoft']);
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->assertStringContainsString('Microsoft', session('errors')->first('anfrage'));
        $this->assertDatabaseHas(LinkRequests::TABLE, ['decision' => null]);
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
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
        $this->als($this->dritte, $user, 'ident/freigeben')->assertSessionHasNoErrors();   // der Weg bleibt offen
        DB::table(IdentityLinks::BLOCKS)->update(['released_until' => null]);

        $alt = $user->fresh();
        $this->assertTrue(AccountManager::isReplaced($alt));
        $this->assertNotNull($alt->deletion_scheduled_at);
        $this->assertDatabaseEmpty(LinkRequests::TABLE);
        $this->assertDatabaseHas(IdentityLinks::BLOCKS, ['account_id' => $user->id, 'released_until' => null]);
    }

    /** Eine Sperre nach dem Entscheid gilt; ein seit dem Lösen benutztes Konto gehört jemandem. */
    public function test_neues_konto_umgeht_keine_sperre(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $code = $this->code();
        foreach ([['status' => 'blocked', 'blocked_at' => now()], ['deletion_scheduled_at' => now()], ['last_login_on' => today()->addDay()]] as $stand) {
            $vorher = array_intersect_key($user->fresh()->getAttributes(), $stand);
            $user->fresh()->forceFill($stand)->save();
            $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
            $user->fresh()->forceFill($vorher)->save();
        }
        DB::table('sessions')->insert(['id' => 'offen', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        DB::table('sessions')->where('id', 'offen')->delete();
        config(['mail.default' => 'array']);
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        config(['mail.default' => 'smtp']);

        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
        app(AccountManager::class)->block(null, $user->fresh());
        $anzahl = User::query()->count();
        $this->abgemeldet();
        $this->firstViaIdent()->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame($anzahl, User::query()->count());
    }

    public function test_gesperrtes_konto_wird_nicht_bestaetigt(): void
    {
        $user = $this->ohnePasswort();
        $this->geloest($user);
        $code = $this->code();
        app(AccountManager::class)->block(null, $user);
        $this->als($this->dritte, $user, 'ident-anfrage/pruefen', ['anfrage' => $code])->assertSessionHasNoErrors();
        $this->assertFalse(session(IdentRequestController::RESULT)['nutzbar']);
        $this->assertFalse(session(IdentRequestController::RESULT)['ersetzbar']);
        $this->als($this->dritte, $user, 'ident-anfrage/bestaetigen', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        $this->assertDatabaseHas(LinkRequests::TABLE, ['decision' => null]);
    }

    public function test_einziger_organisations_admin_wird_nicht_ersetzt(): void
    {
        $user = $this->ohnePasswort();
        $this->organization($user, name: 'Verein Beispiel');
        $this->geloest($user);
        $code = $this->code();
        foreach (['neu', 'bestaetigen'] as $aktion) {
            $this->als($this->dritte, $user, "ident-anfrage/{$aktion}", ['anfrage' => $code, 'geprueft' => true])->assertSessionHasErrors('anfrage');
        }
    }

    /** Die neue Adresse gehört schon einer dritten Person: kein Konto, das bisherige bleibt. */
    public function test_vergebene_adresse(): void
    {
        $user = $this->ohnePasswort();
        $this->person('mia@schule.example');
        $this->geloest($user);
        $code = $this->code();
        $this->als($this->dritte, $user, 'ident-anfrage/neu', ['anfrage' => $code, 'geprueft' => true])->assertSessionHasNoErrors();
        $this->ident->extraClaims['email'] = 'mia@schule.example';
        $anzahl = User::query()->count();
        $this->abgemeldet();
        $this->firstViaIdent();
        $this->assertGuest();
        $this->assertSame([$anzahl, 'lea@schule.example', 'active'], [User::query()->count(), $user->fresh()->email, $user->fresh()->status]);
    }

    /** Der Core hält fest, wie der Abgleich bestätigt wurde (Core #517): Das gilt auch nach dem Zurückspielen. */
    public function test_wiederherstellung_kennt_die_bestaetigung_des_abgleichs(): void
    {
        $sicherung = CarbonImmutable::now()->subMinute();
        $dritte = (string) $this->dritte->id;
        $faelle = [
            'automatic' => ['automatic', [], []],
            'person' => ['person', [[$dritte, true]], [$dritte]],
            'fremder-vorgang' => ['person', [[$dritte, false]], null],
            'ohne-namen' => ['person', [], null],
            'unknown' => ['unknown', [], null],
        ];
        foreach ($faelle as $name => [$bestaetigung, $personen, $erwartet]) {
            $user = $this->person("{$name}@schule.example");
            $this->linkIdent($user, "fake-sub-{$name}");
            DB::table(Federation::TABLE)->where('account_id', $user->id)->update(['linked_at' => now()->subDay()]);
            $case = (string) Str::uuid7();
            FederationAudit::link('identity.unlinked', 'ident', (string) $user->id, Actor::system(), 'provider', ['cause' => 'reconciliation', 'confirmation' => $bestaetigung, 'case' => $case]);
            foreach ($personen as [$id, $gleich]) {
                FederationAudit::link('identity.unlink_confirmed', 'ident', (string) $user->id, new Actor('console', $id), 'operator', ['cause' => 'reconciliation', 'case' => $gleich ? $case : (string) Str::uuid7()]);
            }
            $konten[(string) $user->id] = $erwartet;
        }
        CoreBackup::afterRestore($sicherung);
        foreach ($konten as $id => $erwartet) {
            $this->assertSame($erwartet, json_decode((string) DB::table(IdentityLinks::BLOCKS)->where('account_id', $id)->value('involved_ids'), true));
            if ($erwartet === [$dritte]) {   // wer bestätigt hat, gibt auch nicht frei (VK14)
                $user = User::query()->findOrFail($id);
                $this->als($this->dritte, $user, 'ident/freigeben')->assertSessionHasErrors('code');
                $this->als($this->zweite, $user, 'ident/freigeben')->assertSessionHasNoErrors();
            }
        }
    }

    /** Nach dem Zurückspielen bleibt ausgeschlossen, wer gelöst hat; beim Abgleich ohne Angabe im Protokoll entscheidet niemand. */
    public function test_wiederherstellung_kennt_die_beteiligten(): void
    {
        $sicherung = CarbonImmutable::now()->subMinute();
        foreach (['lea@schule.example' => [new Actor('user', (string) $this->erste->id), 'management', []], 'mia@schule.example' => [Actor::system(), 'provider', ['cause' => 'reconciliation']]] as $email => [$actor, $by, $extra]) {
            $users[] = $user = $this->person($email);
            $this->linkIdent($user, 'fake-sub-'.count($users));
            DB::table(Federation::TABLE)->where('account_id', $user->id)->update(['linked_at' => now()->subDay()]);
            FederationAudit::link('identity.unlinked', 'ident', (string) $user->id, $actor, $by, $extra);
        }
        CoreBackup::afterRestore($sicherung);
        $beteiligt = fn (User $user): ?string => DB::table(IdentityLinks::BLOCKS)->where('account_id', $user->id)->value('involved_ids');
        $this->assertSame([(string) $this->erste->id], json_decode((string) $beteiligt($users[0]), true));
        $this->assertNull($beteiligt($users[1]));
        $this->assertEqualsCanonicalizing(array_map(fn (User $u): string => (string) $u->id, $users), CoreBackup::review());
        $this->als($this->zweite, $users[1], 'ident/freigeben')->assertSessionHasNoErrors();
        $this->als($this->dritte, $users[1], 'ident-anfrage/pruefen', ['anfrage' => 'AAAAA-AAAAA'])->assertSessionHasErrors('anfrage');
        $this->assertStringContainsString('nicht festgehalten', session('errors')->first('anfrage'));
        $this->als($this->dritte, $users[1], 'ident-anfrage/neu', ['anfrage' => 'AAAAA-AAAAA', 'geprueft' => true])->assertSessionHasErrors('anfrage');   // auch kein neues Konto (VK4 h)
        $this->assertStringContainsString('nicht festgehalten', session('errors')->first('anfrage'));
    }
}
