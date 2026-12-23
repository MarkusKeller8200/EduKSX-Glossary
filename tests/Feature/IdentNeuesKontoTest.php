<?php

namespace Tests\Feature;

use App\Access\Schema2\Manifest;
use App\Access\Sso\NewAccount;
use App\Data\PersonalData;
use App\Mail\SecurityNotice;
use App\Models\User;
use App\Support\GlossarySystemChecks;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\Testing\FakeIdent;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Neues Konto bei der ersten Anmeldung mit EduKSX-Ident (#185; Plan Etappe 2 R6 und R7, Auflagen 134 und 135). */
final class IdentNeuesKontoTest extends TestCase
{
    use WithIdentRoles;

    private const PROFILE = ['email' => 'Neu@Schule.example', 'email_verified' => true, 'given_name' => 'Mia', 'family_name' => 'Muster', 'name' => 'Nie Übernommen', 'locale' => 'de'];

    public function test_konto_entsteht_mit_zuweisung(): void
    {
        config(['glossary.registration_open' => false]);
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->platformRoles('moderator');
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));

        $user = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->assertSame(['Mia', 'Muster', false], [$user->first_name, $user->last_name, $user->has_password]);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, DB::table(Federation::TABLE)->where('account_id', $user->id)->count());
        $this->assertCount(1, $this->securityEvents('identity.linked'));
        $this->assertSame(['provider' => 'ident', 'trigger' => 'system'], (array) $this->securityEvents('account.ident_created')[0]->details);   // GR9: ohne Namen
        $this->freshRequest();
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('auth.can.moderate', true));

        // zweite Anmeldung: dasselbe Konto; geänderte Angaben bei Ident überschreiben nichts
        $this->post('/abmelden');
        $this->ident->extraClaims = ['email' => 'anders@schule.example', 'given_name' => 'Anders'] + self::PROFILE;
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSame(1, User::query()->count());
        $this->assertSame(['Mia', 'neu@schule.example'], [$user->fresh()->first_name, $user->fresh()->email]);
    }

    /** GR6, FA8: Vor dem Hinweis und nach dem Abbrechen ist nichts gespeichert oder angefordert; die Bestätigung gilt nur für dieselbe Person. */
    public function test_hinweis_vor_dem_anlegen(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->get(route('eduksx.federation.account'))->assertRedirect('/anmelden');
        $this->post(route('eduksx.federation.account.confirm'))->assertRedirect('/anmelden');

        $this->viaIdent('/anmelden/extern/ident')->assertRedirect(route('eduksx.federation.account'));
        $this->assertSame('openid offline_access', $this->ident->authorizations[0]['scope']);
        $page = $this->get(route('eduksx.federation.account'))->assertOk()->assertSee('Noch ist kein Konto angelegt')->assertSee('Vorname, Nachname, E-Mail-Adresse')->assertDontSee('Mia');
        $this->assertStringContainsString("form-action 'self' https://login.microsoftonline.com ".FakeIdent::ISSUER, (string) $page->headers->get('Content-Security-Policy-Report-Only'));
        $this->get(route('ident.abort'))->assertOk()->assertSee(FakeIdent::ISSUER.'/oidc/v1/end_session');   // auch bei Ident
        $this->get(route('eduksx.federation.account'))->assertRedirect('/anmelden');
        $this->assertCount(1, $this->ident->authorizations);
        $this->assertSame(0, User::query()->count());

        // auf einem geteilten Gerät meldet sich inzwischen jemand anderes bei Ident an
        $this->flushSession();
        $this->viaIdent('/anmelden/extern/ident');
        $location = $this->confirmNotice();
        $this->ident->subject = 'fake-sub-0002';
        $this->get($this->ident->authorize($location))->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    /** FA8: Name und Adresse nur in der zweiten Anfrage; ihr Token liegt danach nirgends. */
    public function test_zweite_anfrage(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));
        $this->assertSame(['openid offline_access', 'openid profile email urn:eduksx:org:'.$this->ident->organization], array_column($this->ident->authorizations, 'scope'));
        $this->assertArrayNotHasKey('prompt', $this->ident->authorizations[1]);

        $token = (string) (IdentClaims::take(request())['id_token'] ?? '');
        $this->assertNotSame('', $token);   // das der ersten Anfrage, fürs Abmelden
        $this->assertSame([], array_intersect(['email', 'given_name', 'family_name', 'name'], array_keys((array) json_decode(JWT::urlsafeB64Decode(explode('.', $token)[1]), true))));
        foreach ([(string) json_encode(session()->all()), (string) json_encode(DB::table('security_events')->get())] as $stored) {
            $this->assertStringNotContainsStringIgnoringCase('neu@schule.example', $stored);
            $this->assertStringNotContainsString('Muster', $stored);
        }

        $this->freshRequest();
        $this->get(route('eduksx.federation.account.created'))->assertOk()->assertSeeInOrder(['Mia', 'Muster', 'neu@schule.example', 'Stimmt etwas nicht?', 'Mein Konto']);
        $this->assertSame([], array_filter(array_keys($this->ident->authorizations), fn (int $i): bool => $i > 1));
    }

    public function test_frist_und_andere_schule(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->viaIdent('/anmelden/extern/ident');
        $location = $this->confirmNotice();
        $this->travel(11)->minutes();
        $this->get($this->ident->authorize($location))->assertRedirect('/anmelden');

        $this->flushSession();
        $this->viaIdent('/anmelden/extern/ident');
        $this->travel(11)->minutes();
        $this->assertStringEndsWith('/anmelden', $this->confirmNotice());
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identGrund', 'Es wurde kein Konto angelegt. Bitte melden Sie sich nochmals an.'));

        $this->flushSession();
        $this->viaIdent('/anmelden/extern/ident');
        $location = $this->confirmNotice();
        $this->ident->organization = '00000000-0000-4000-8000-000000000002';
        $this->schoolRole();
        $this->get($this->ident->authorize($location))->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    /** Eine Rolle der Plattform allein lässt kein Konto entstehen, nur eine an der Schule (GR5). */
    public function test_nur_plattformrolle_kein_konto(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->platformRoles('moderator');
        $second = $this->viaIdent('/anmelden/extern/ident');
        $this->get($this->ident->authorize((string) $second->headers->get('Location')))->assertRedirect(route('eduksx.federation.link'));
        $this->assertSame(0, User::query()->count());
    }

    /** Auflage 113: Auch von der Hinweisseite aus führt nur eine neue Anmeldung bei Ident zum Verknüpfen, auch wenn dort die Sitzung offen bleibt. */
    public function test_bestehendes_konto_statt_eines_neuen(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $user = $this->person();
        $this->viaIdent('/anmelden/extern/ident');
        $location = (string) $this->post(route('eduksx.federation.account.link'))->headers->get('Location');
        $this->assertStringContainsString('prompt=login', $location);
        $this->get(route('eduksx.federation.link'))->assertRedirect('/anmelden');
        $this->get($this->ident->authorize($location))->assertRedirect(route('eduksx.federation.link'));
        $this->post(route('eduksx.federation.link.confirm'), ['login' => $user->email, 'password' => 'ein-langes-Test-Passwort-1']);
        $this->assertAuthenticatedAs($user);
        $this->assertSame([(string) $user->id], DB::table(Federation::TABLE)->pluck('account_id')->all());
        $this->assertSame(1, User::query()->count());

        // Wahl nicht zu Ende geführt: Die nächste gewöhnliche Anmeldung einer anderen Person zeigt wieder den Hinweis
        $this->post('/abmelden');
        $this->flushSession();
        $this->freshRequest();
        $this->ident->subject = 'fake-sub-0002';
        $this->viaIdent('/anmelden/extern/ident');
        $this->post(route('eduksx.federation.account.link'));
        $this->viaIdent('/anmelden/extern/ident');
        $this->ident->freshLogin = false;
        $this->travel(5)->minutes();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect(route('eduksx.federation.account'));
    }

    /** Auflage 134: Bei vergebener Adresse entsteht nichts, es bleibt das Verknüpfen; ohne Zuweisung keine Anmeldung (OA5). */
    public function test_vergebene_adresse_ohne_konto(): void
    {
        $existing = $this->person('neu@schule.example');
        $this->schoolRole();
        $this->ident->extraClaims = self::PROFILE;
        $second = $this->firstViaIdent();
        $this->assertStringContainsString('prompt=login', (string) $second->headers->get('Location'));   // neue Anmeldung vor dem Verknüpfen
        $this->get(route('eduksx.federation.link'))->assertRedirect('/anmelden');
        $this->get($this->ident->authorize((string) $second->headers->get('Location')))->assertRedirect(route('eduksx.federation.link'));
        $this->assertGuest();
        $this->get(route('eduksx.federation.link'))->assertOk()->assertDontSee('neu@schule.example');

        $this->flushSession();
        $this->ident->extraClaims = ['email' => 'frei@schule.example'] + self::PROFILE;
        $this->ident->roles = null;
        $this->platformRoles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->assertSame('neu@schule.example', $existing->fresh()->email);
    }

    /** Ohne bestätigte Adresse entsteht kein Konto: Die Person sieht, an wen sie sich wendet; gezählt wird ohne Angaben zu ihr (FA8). */
    public function test_ohne_bestaetigte_adresse(): void
    {
        $this->schoolRole();
        $this->ident->extraClaims = ['email' => 'frei@schule.example', 'email_verified' => false] + self::PROFILE;
        $this->firstViaIdent()->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame([0, 0], [User::query()->count(), DB::table(Federation::TABLE)->count()]);
        $stored = json_encode([session()->all(), DB::table('security_events')->get()]);
        foreach (['frei@schule.example', 'Muster', 'fake-sub-0001'] as $value) {
            $this->assertStringNotContainsString($value, (string) $stored);
        }
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identFehler', true)->where('identGrund', NewAccount::NO_EMAIL_TEXT));

        $count = fn (): array => array_values(array_filter(GlossarySystemChecks::run(), fn (SystemCheck $c): bool => $c->name === 'Erste Anmeldungen ohne Konto'));
        $this->assertStringStartsWith('1 in den letzten 30 Tagen', (string) $count()[0]->hint);
        $this->travel(31)->days();
        $this->assertSame([], $count());
    }

    /** Verknüpfung durch die Verwaltung gelöst: bis zur Freigabe auch kein neues Konto für dieselbe Identität (#834, VK4). */
    public function test_geloeste_identitaet_erhaelt_kein_neues_konto(): void
    {
        $user = $this->person();
        IdentityLinks::block(FakeIdent::ISSUER, (string) $user->id, subject: 'fake-sub-0001');
        $this->schoolRole();
        $this->ident->extraClaims = self::PROFILE;
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/anmelden');
        $this->assertCount(1, $this->ident->authorizations);   // Name und Adresse gar nicht erst angefordert
        $this->assertSame(1, User::query()->count());
        $this->get('/anmelden')->assertInertia(fn (Assert $p) => $p->where('identGrund', __('eduksx::auth.federation_organization_refused')));

        $export = app(PersonalData::class)->export($user)['tables']['identity_link_block_identities']['rows'];
        $this->assertSame(['account_id', 'issuer', 'expires_at'], array_keys($export[0]));

        // eine andere Person derselben Schule betrifft das nicht
        $this->flushSession();
        $this->ident->subject = 'fake-sub-0002';
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));

        $user->delete();
        $this->assertDatabaseEmpty(IdentityLinks::BLOCKED_IDENTITIES);
    }

    /** Mit einer Rolle bei der Schule genügt die Grundrolle: Konto mit Grundrechten, ohne weitere Rechte. */
    public function test_grundrolle_der_mitarbeitenden(): void
    {
        $mapped = array_keys(Manifest::definition()['function_roles'], ['member'], true);
        $this->assertContains('pedagogy.teacher', $mapped);
        $this->assertContains('administration.clerk', $mapped);
        $this->assertSame([], array_filter($mapped, fn (string $key): bool => preg_match('/^(pupil|parent|external|partner|provider|transition|board|governance|org_admin)/', $key) === 1));

        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));
        $user = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->freshRequest();
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('auth.can.propose', true)->missing('auth.can.moderate')->missing('auth.can.service-tokens'));
        $this->assertSame(['user'], $user->roles()->pluck('key')->all());
    }

    /** Die übernommenen Angaben kommen vor der Kenntnisnahme der Datenschutzerklärung; ein Hinweis geht per Mail. */
    public function test_begruessung_und_mail(): void
    {
        config(['glossary.privacy_version' => '1.1', 'mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        Mail::fake();
        $this->ident->extraClaims = ['given_name' => str_repeat('ä', 100), 'family_name' => ''] + self::PROFILE;
        $this->schoolRole();
        $this->platformRoles('moderator');
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_CREATED && $m->hasTo('neu@schule.example'));
        $this->assertSame([str_repeat('ä', 80), ''], [User::query()->firstOrFail()->first_name, User::query()->firstOrFail()->last_name]);

        $this->freshRequest();
        $this->withSession(['status' => 'Hinweis auf eine Einladung', '_flash' => ['old' => ['status'], 'new' => []]])
            ->get(route('eduksx.federation.account.created'))->assertOk()->assertSee('keine Angabe');
        $this->freshRequest();
        $this->get('/konto')->assertRedirect(route('privacy.acknowledge'));
        $this->get(route('privacy.acknowledge'))->assertInertia(fn (Assert $p) => $p->where('flash.status', 'Hinweis auf eine Einladung'));
    }

    /** Zwei erste Anmeldungen gleichzeitig: die langsamere meldet sich nochmals an, statt nach einem Passwort gefragt zu werden. */
    public function test_gleichzeitige_erste_anmeldung(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->viaIdent('/anmelden/extern/ident');
        $location = $this->confirmNotice();
        $done = false;
        Event::listen(TransactionBeginning::class, function () use (&$done): void {
            if (! $done) {
                $done = true;
                $this->linkIdent($this->person('neu@schule.example'));
            }
        });
        $this->get($this->ident->authorize($location))->assertRedirect('/anmelden')->assertSessionHas(Federation::FAILURE);
        $this->assertTrue($done);
        $this->assertGuest();
        $this->assertNull(User::query()->where('first_name', 'Mia')->first());
    }

    /** Auflage 135: Ohne Passwort bleiben Auskunft, Passwort setzen und Löschen möglich (Löschlink: KontoLoeschenOhnePasswortTest). */
    public function test_konto_ohne_passwort(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->schoolRole();
        $this->platformRoles('moderator');
        $this->firstViaIdent();
        $user = User::query()->firstOrFail();
        $this->assertSame('neu@schule.example', app(PersonalData::class)->export($user)['tables']['users']['rows'][0]['email']);

        // Lösen erst mit eigenem Passwort, sonst bliebe keine Anmeldung
        $link = DB::table(Federation::TABLE)->value('id');
        $this->freshRequest();
        $this->delete('/konto/anmeldedienste/ident/'.$link, ['password' => 'x'])->assertSessionHasErrors('ident');
        $this->assertSame(1, DB::table(Federation::TABLE)->count());

        // eigenes Passwort über den Link per Mail; der Hinweis nennt die Verknüpfung
        config(['mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        Mail::fake();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post('/passwort-zuruecksetzen', ['token' => Password::createToken($user), 'email' => 'neu@schule.example', 'password' => 'Ein-langes-Kennwort-2026', 'password_confirmation' => 'Ein-langes-Kennwort-2026'])->assertRedirect('/anmelden');
        $this->assertTrue($user->fresh()->has_password);
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::PASSWORD_RESET_LINKED);

        $user->delete();
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        // weiterhin zugewiesen: Die nächste Anmeldung legt ein neues, leeres Konto an
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->firstViaIdent()->assertRedirect(route('eduksx.federation.account.created'));
        $this->assertNotSame($user->id, User::query()->firstOrFail()->id);
    }

    public function test_ohne_rollen_aus_ident_keine_profilangaben(): void
    {
        $this->assertSame(['given_name', 'family_name', 'email'], config('eduksx.federation.profile_claims'));
        config(['eduksx.access_state.local_with_ident' => false]);
        $this->ident->extraClaims = self::PROFILE;
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident');
        $this->assertSame(0, User::query()->count());
    }
}
