<?php

namespace Tests\Feature;

use App\Access\Schema2\Manifest;
use App\Data\PersonalData;
use App\Mail\SecurityNotice;
use App\Models\User;
use EduKSX\Core\Federation\Federation;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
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
        $this->platformRoles('moderator');
        $this->firstViaIdent()->assertRedirect('/konto');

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

    /** GR6: Vor dem Hinweis und nach dem Abbrechen ist nichts gespeichert; die Bestätigung gilt nur für dieselbe Person. */
    public function test_hinweis_vor_dem_anlegen(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->platformRoles('moderator');
        $this->get(route('ident.new-account'))->assertRedirect('/anmelden');
        $this->post(route('ident.new-account.confirm'))->assertRedirect('/anmelden');

        $this->viaIdent('/anmelden/extern/ident')->assertRedirect(route('ident.new-account'));
        $this->assertStringNotContainsStringIgnoringCase('neu@schule.example', (string) json_encode(session()->all()));
        $this->get(route('ident.new-account'))->assertOk()->assertSee('Noch ist nichts gespeichert')->assertDontSee('Mia');
        $this->get(route('ident.abort'));
        $this->get(route('ident.new-account'))->assertRedirect('/anmelden');
        $this->assertSame(0, User::query()->count());

        // auf einem geteilten Gerät meldet sich inzwischen jemand anderes bei Ident an: Für sie erscheint der Hinweis neu
        $this->flushSession();
        $this->viaIdent('/anmelden/extern/ident');
        $location = (string) $this->post(route('ident.new-account.confirm'))->headers->get('Location');
        $this->ident->subject = 'fake-sub-0002';
        $this->get($this->ident->authorize($location))->assertRedirect(route('ident.new-account'));
        $this->assertSame(0, User::query()->count());
    }

    /** Auflage 134: bei vergebener und bei unbestätigter Adresse dieselbe Antwort, und nichts entsteht; ohne Zuweisung keine Anmeldung (OA5). */
    public function test_gleiche_antwort_ohne_konto(): void
    {
        $existing = $this->person('neu@schule.example');
        $answers = [];
        foreach (['vergeben' => self::PROFILE, 'unbestätigt' => ['email' => 'frei@schule.example', 'email_verified' => false] + self::PROFILE] as $case => $profile) {
            $this->flushSession();
            $this->ident->extraClaims = $profile;
            $this->platformRoles('moderator');
            $this->ident->freshLogin = true;
            $second = $this->viaIdent('/anmelden/extern/ident');
            $this->assertStringStartsWith('https://ident.eduksx.invalid', (string) $second->headers->get('Location'), $case);   // neue Anmeldung vor dem Verknüpfen
            $this->get($this->ident->authorize((string) $second->headers->get('Location')))->assertRedirect(route('eduksx.federation.link'));
            $this->assertGuest();
            $page = (string) $this->get(route('eduksx.federation.link'))->assertOk()->getContent();
            $answers[$case] = preg_replace(['/name="_token" value="[^"]*"/', '/nonce="[^"]*"/'], '', $page);
        }
        $this->assertCount(1, array_unique($answers));

        $this->flushSession();
        $this->ident->extraClaims = ['email' => 'frei@schule.example'] + self::PROFILE;
        $this->platformRoles();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->assertSame('neu@schule.example', $existing->fresh()->email);
    }

    /** Mit einer Rolle bei der Schule genügt die Grundrolle: Konto mit Grundrechten, ohne weitere Rechte. */
    public function test_grundrolle_der_mitarbeitenden(): void
    {
        $mapped = array_keys(Manifest::definition()['function_roles'], ['member'], true);
        $this->assertContains('pedagogy.teacher', $mapped);
        $this->assertContains('administration.clerk', $mapped);
        $this->assertSame([], array_filter($mapped, fn (string $key): bool => preg_match('/^(pupil|parent|external|partner|provider|transition|board|governance|org_admin)/', $key) === 1));

        $this->ident->extraClaims = self::PROFILE;
        $this->ident->roles['glossary'] = [['role' => 'member', 'scopes' => ['organization' => $this->ident->organization], 'inherited' => false,
            'assignment' => (string) Str::uuid7(), 'source_role' => 'pedagogy.teacher', 'valid_until' => now('UTC')->addMonths(3)->format('Y-m-d\TH:i:s\Z')]];
        $this->organization($this->person('noe@schule.example'), $this->ident->organization);
        $this->firstViaIdent()->assertRedirect('/konto');
        $user = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->freshRequest();
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('auth.can.propose', true)->missing('auth.can.moderate')->missing('auth.can.service-tokens'));
        $this->assertSame(['user'], $user->roles()->pluck('key')->all());
    }

    /** Die Begrüssung bleibt über die Kenntnisnahme der Datenschutzerklärung hinweg sichtbar; ein Hinweis geht per Mail. */
    public function test_begruessung_und_mail(): void
    {
        config(['glossary.privacy_version' => '1.1', 'mail.default' => 'smtp', 'mail.from.address' => 'noreply@eduksx.example']);
        Mail::fake();
        $this->ident->extraClaims = ['given_name' => str_repeat('ä', 100), 'family_name' => ''] + self::PROFILE;
        $this->platformRoles('moderator');
        $this->firstViaIdent()->assertRedirect('/konto');
        Mail::assertQueued(SecurityNotice::class, fn (SecurityNotice $m): bool => $m->kind === SecurityNotice::IDENT_CREATED && $m->hasTo('neu@schule.example'));
        $this->assertSame([str_repeat('ä', 80), ''], [User::query()->firstOrFail()->first_name, User::query()->firstOrFail()->last_name]);

        $this->freshRequest();
        $this->get('/konto')->assertRedirect(route('privacy.acknowledge'));
        $this->get(route('privacy.acknowledge'))->assertInertia(fn (Assert $p) => $p->where('flash.status', fn (string $text): bool => str_starts_with($text, 'Willkommen!')));
    }

    /** Zwei erste Anmeldungen gleichzeitig: die langsamere versucht es nochmals, statt nach einem Passwort zu fragen. */
    public function test_gleichzeitige_erste_anmeldung(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident');
        $location = (string) $this->post(route('ident.new-account.confirm'))->headers->get('Location');
        $done = false;
        Event::listen(TransactionBeginning::class, function () use (&$done): void {
            if (! $done) {
                $done = true;
                $this->person('neu@schule.example');
            }
        });
        $this->get($this->ident->authorize($location))->assertRedirect('/anmelden')->assertSessionHasErrors('email');
        $this->assertTrue($done);
        $this->assertGuest();
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    /** Auflage 135: Ohne Passwort bleiben Auskunft, Passwort setzen und Löschen möglich (Löschlink: KontoLoeschenOhnePasswortTest). */
    public function test_konto_ohne_passwort(): void
    {
        $this->ident->extraClaims = self::PROFILE;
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
        $this->firstViaIdent()->assertRedirect('/konto');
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
