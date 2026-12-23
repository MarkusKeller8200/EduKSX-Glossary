<?php

namespace Tests\Feature;

use App\Data\PersonalData;
use App\Models\User;
use EduKSX\Core\Federation\Federation;
use Illuminate\Support\Facades\DB;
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
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/konto');

        $user = User::query()->where('email', 'neu@schule.example')->firstOrFail();
        $this->assertSame(['Mia', 'Muster', false], [$user->first_name, $user->last_name, $user->has_password]);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, DB::table(Federation::TABLE)->where('account_id', $user->id)->count());
        $this->assertCount(1, $this->securityEvents('identity.linked'));   // die Registrierung selbst steht beim Konto, nicht im Protokoll
        $this->freshRequest();
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('auth.can.moderate', true));

        // zweite Anmeldung: dasselbe Konto; geänderte Angaben bei Ident überschreiben nichts
        $this->post('/abmelden');
        $this->ident->extraClaims = ['email' => 'anders@schule.example', 'given_name' => 'Anders'] + self::PROFILE;
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/');
        $this->assertSame(1, User::query()->count());
        $this->assertSame(['Mia', 'neu@schule.example'], [$user->fresh()->first_name, $user->fresh()->email]);
    }

    /** Auflage 134: ohne Zuweisung, bei vergebener und bei unbestätigter Adresse dieselbe Antwort, und nichts entsteht. */
    public function test_gleiche_antwort_ohne_konto(): void
    {
        $existing = $this->person('neu@schule.example');
        $answers = [];
        foreach (['vergeben' => [self::PROFILE, true], 'ohne Zuweisung' => [['email' => 'frei@schule.example'] + self::PROFILE, false],
            'unbestätigt' => [['email' => 'frei@schule.example', 'email_verified' => false] + self::PROFILE, true]] as $case => [$profile, $assigned]) {
            $this->flushSession();
            $this->ident->extraClaims = $profile;
            $assigned ? $this->platformRoles('moderator') : $this->platformRoles();
            $this->ident->freshLogin = true;
            $second = $this->viaIdent('/anmelden/extern/ident');
            $this->assertStringStartsWith('https://ident.eduksx.invalid', (string) $second->headers->get('Location'), $case);   // neue Anmeldung vor dem Verknüpfen
            $this->get($this->ident->authorize((string) $second->headers->get('Location')))->assertRedirect(route('eduksx.federation.link'));
            $this->assertGuest();
            $page = (string) $this->get(route('eduksx.federation.link'))->assertOk()->getContent();
            $answers[$case] = preg_replace(['/name="_token" value="[^"]*"/', '/nonce="[^"]*"/'], '', $page);
        }
        $this->assertCount(1, array_unique($answers));
        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->assertSame('neu@schule.example', $existing->fresh()->email);
    }

    /** Auflage 135: Ohne Passwort bleiben Auskunft, Adresse, Passwort setzen und Löschen möglich. */
    public function test_konto_ohne_passwort(): void
    {
        $this->ident->extraClaims = self::PROFILE;
        $this->platformRoles('moderator');
        $this->viaIdent('/anmelden/extern/ident');
        $user = User::query()->firstOrFail();
        $this->assertSame('neu@schule.example', app(PersonalData::class)->export($user)['tables']['users']['rows'][0]['email']);

        // Lösen erst mit eigenem Passwort, sonst bliebe keine Anmeldung
        $link = DB::table(Federation::TABLE)->value('id');
        $this->freshRequest();
        $this->delete('/konto/anmeldedienste/ident/'.$link, ['password' => 'x'])->assertSessionHasErrors('ident');
        $this->assertSame(1, DB::table(Federation::TABLE)->count());

        $user->delete();
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        // weiterhin zugewiesen: Die nächste Anmeldung legt ein neues, leeres Konto an
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/konto');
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
