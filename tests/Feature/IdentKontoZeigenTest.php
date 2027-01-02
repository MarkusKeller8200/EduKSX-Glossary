<?php

namespace Tests\Feature;

use App\Models\User;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\WithIdentRoles;

/** Vor dem Verknüpfen zeigen, mit welchem Konto von EduKSX-Ident (#808, KONZEPT-ANMELDUNG VK13). */
final class IdentKontoZeigenTest extends TestCase
{
    use WithIdentRoles;

    private const ADDRESS = 'lea.muster@schule-ident.example';

    private function show(): void
    {
        config(['eduksx.federation.link_label' => 'email']);
        $this->ident->extraClaims = ['email' => self::ADDRESS, 'email_verified' => true];
    }

    private function startLink(User $user): string
    {
        return (string) $this->actingAs($user)->post('/konto/anmeldedienste/ident', ['password' => 'ein-langes-Test-Passwort-1'])->headers->get('Location');
    }

    private function backFromIdent(string $location): TestResponse
    {
        return $this->get($this->ident->authorize($location));
    }

    public function test_zeigt_das_konto_und_verknuepft_erst_nach_der_bestaetigung(): void
    {
        $this->show();
        $user = $this->person();
        $this->backFromIdent($this->startLink($user))->assertRedirect(route('ident.link-check'));
        $this->assertSame(0, DB::table(Federation::TABLE)->count());

        $response = $this->get(route('ident.link-check'))->assertOk()->assertSee(self::ADDRESS)->assertHeader('Cache-Control', 'no-store, private');
        // die Formulare leiten zu Ident weiter; Browser prüfen auch dieses Ziel
        $this->assertStringContainsString("form-action 'self' ".FakeIdent::ISSUER.' https://login.microsoftonline.com', (string) $response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertStringNotContainsString(self::ADDRESS, (string) json_encode(session()->all()));   // nur verschlüsselt

        $location = (string) $this->post(route('ident.link-check.confirm'))->headers->get('Location');
        $this->assertStringStartsWith(FakeIdent::ISSUER, $location);
        $this->get(route('ident.link-check'))->assertRedirect('/konto');   // die Adresse ist weg
        $this->backFromIdent($location)->assertRedirect('/konto')->assertSessionHas('status', 'EduKSX-Ident verknüpft.');

        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => (string) $user->id]);
        $this->assertStringNotContainsString(self::ADDRESS, (string) json_encode([DB::table('security_events')->get(), DB::table('users')->get()]));
    }

    public function test_anderes_konto_und_abbrechen_verknuepfen_nichts(): void
    {
        $this->show();
        $user = $this->person();
        $this->backFromIdent($this->startLink($user));

        $location = (string) $this->post(route('ident.link-check.other'))->headers->get('Location');
        $this->assertStringContainsString('prompt=login', $location);
        $this->ident->subject = 'fake-sub-0002';
        $this->ident->extraClaims['email'] = 'andere@schule-ident.example';
        $this->backFromIdent($location)->assertRedirect(route('ident.link-check'));
        $this->get(route('ident.link-check'))->assertSee('andere@schule-ident.example')->assertDontSee(self::ADDRESS);

        $this->post(route('ident.link-check.cancel'))->assertRedirect('/konto');
        $this->get(route('ident.link-check'))->assertRedirect('/konto');
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
        $this->post('/abmelden')->assertOk()->assertSee(FakeIdent::ISSUER.'/oidc/v1/end_session');   // auch bei Ident
    }

    /** Zwischen Frage und Rückkehr hat bei Ident jemand anderes die Sitzung: nichts verknüpfen. */
    public function test_bestaetigung_gilt_nur_fuer_dasselbe_ident_konto(): void
    {
        $this->show();
        $this->backFromIdent($this->startLink($this->person()));
        $location = (string) $this->post(route('ident.link-check.confirm'))->headers->get('Location');
        $this->ident->subject = 'fake-sub-0002';
        $this->backFromIdent($location)->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    /** Rückkehr abgebrochen: Eine spätere gewöhnliche Anmeldung verknüpft nicht. */
    public function test_bestaetigung_gilt_nur_fuer_ihre_rueckkehr(): void
    {
        $this->show();
        $this->backFromIdent($this->startLink($this->person()));
        $this->post(route('ident.link-check.confirm'));
        $this->viaIdent('/anmelden/extern/ident')->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    public function test_bestaetigung_laeuft_vor_der_rueckkehr_ab(): void
    {
        $this->show();
        $this->backFromIdent($this->startLink($this->person()));
        $this->travel(9)->minutes();
        $location = (string) $this->post(route('ident.link-check.confirm'))->headers->get('Location');
        $this->travel(2)->minutes();
        $this->backFromIdent($location)->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertSame(0, DB::table(Federation::TABLE)->count());
    }

    public function test_bestaetigung_laeuft_ab(): void
    {
        $this->show();
        $this->backFromIdent($this->startLink($this->person()));
        $this->travel(11)->minutes();
        $this->get(route('ident.link-check'))->assertRedirect('/konto');
        $this->post(route('ident.link-check.confirm'))->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->post(route('ident.link-check.other'))->assertRedirect('/konto')->assertSessionHasErrors('ident');
    }

    /** Ohne bestätigte Adresse und ab Werk läuft das Verknüpfen wie bisher. */
    public function test_ohne_adresse_oder_schalter_keine_frage(): void
    {
        $this->show();
        $this->ident->extraClaims['email_verified'] = false;
        $user = $this->person();
        $this->backFromIdent($this->startLink($user))->assertRedirect('/konto');
        $this->assertDatabaseHas(Federation::TABLE, ['account_id' => (string) $user->id]);

        DB::table(Federation::TABLE)->delete();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        config(['eduksx.federation.link_label' => null]);
        $this->ident->extraClaims['email_verified'] = true;
        $this->backFromIdent($this->startLink($this->person('noe@schule.example')))->assertRedirect('/konto');
        $this->assertSame(1, DB::table(Federation::TABLE)->count());
    }

    /** VK3: Gehört das Ident-Konto schon jemandem, wird ohne Frage und ohne Adresse abgewiesen. */
    public function test_schon_verknuepftes_ident_konto_wird_ohne_frage_abgewiesen(): void
    {
        $this->show();
        $this->linkIdent($this->person('noe@schule.example'));
        $this->backFromIdent($this->startLink($this->person()))->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->get(route('ident.link-check'))->assertRedirect('/konto');
    }

    public function test_anmeldeseite_zeigt_das_konto_beim_verknuepfen(): void
    {
        $this->show();
        $this->person(self::ADDRESS);   // vergebene Adresse: kein neues Konto, nur verknüpfen
        $first = $this->viaIdent('/anmelden/extern/ident');
        $this->backFromIdent((string) $first->headers->get('Location'))->assertRedirect(route('eduksx.federation.link'));
        $this->get(route('eduksx.federation.link'))->assertOk()->assertSee(self::ADDRESS);
    }

    /** Nennt Ident keine bestätigte Adresse, fragt das Glossary nur einmal nach (Core #426). */
    public function test_anmeldeseite_ohne_bestaetigte_adresse_fragt_nur_einmal(): void
    {
        $this->show();
        $this->person(self::ADDRESS);
        $this->ident->extraClaims = ['email' => self::ADDRESS, 'email_verified' => false];
        $first = $this->viaIdent('/anmelden/extern/ident');
        $this->backFromIdent((string) $first->headers->get('Location'))->assertRedirect(route('eduksx.federation.link'));
        $this->get(route('eduksx.federation.link'))->assertOk()->assertDontSee(self::ADDRESS);
    }
}
