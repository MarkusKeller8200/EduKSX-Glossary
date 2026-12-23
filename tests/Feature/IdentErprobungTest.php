<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\GlossarySystemChecks;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdent;

/** Erprobung auf test (Core #402, #405): zweiter Faktor und Refresh-Token von EduKSX-Ident. */
final class IdentErprobungTest extends TestCase
{
    use WithIdent;

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    /** @return array<string, string> */
    protected function identEnvironment(): array
    {
        return [...self::IDENT_ENVIRONMENT, 'EDUKSX_IDENT_ERPROBUNG' => 'true'];
    }

    private function viaIdent(string $path): TestResponse
    {
        return $this->get($this->ident->authorize((string) $this->get($path)->headers->get('Location')));
    }

    private function anmelden(bool $mfa, bool $twoFactor = false): User
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', $twoFactor);
        $this->linkIdent($user);
        $this->ident->mfa = $mfa;
        $this->viaIdent('/anmelden/extern/ident');

        return $user;
    }

    public function test_zweiter_faktor_von_ident_wird_erkannt(): void
    {
        $this->assertAuthenticatedAs($this->anmelden(true));

        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.erprobung', ['faktor' => true, 'bestaetigt' => null, 'moeglich' => true]));
        $this->assertStringContainsString('offline_access', $this->ident->authorizations[0]['scope']);
    }

    public function test_nur_passwort_gilt_nicht_als_zweiter_faktor(): void
    {
        $this->assertAuthenticatedAs($this->anmelden(false));

        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.erprobung.faktor', false));
    }

    public function test_bestaetigung_gelingt_nur_mit_zweitem_faktor_und_widerruft_sonst_nur_das_neue_token(): void
    {
        $user = $this->anmelden(true);
        $this->post('/konto/anmeldedienste/ident/bestaetigen')->assertRedirect(route('eduksx.federation.step-up', ['provider' => 'ident']));

        $this->ident->mfa = false;
        $this->viaIdent('/anmelden/extern/ident/bestaetigen')->assertRedirect('/konto')->assertSessionHasErrors('ident');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(1, $this->ident->revoked, 'nur das neue Refresh-Token');
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.erprobung.bestaetigt', null)->where('ident.erprobung.moeglich', true));

        $this->ident->mfa = true;
        $this->post('/konto/anmeldedienste/ident/bestaetigen');
        $this->viaIdent('/anmelden/extern/ident/bestaetigen')->assertRedirect('/konto')->assertSessionHasNoErrors();
        $this->assertSame('login', $this->ident->authorizations[2]['prompt']);
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->whereNot('ident.erprobung.bestaetigt', null));
    }

    public function test_eigener_zweiter_faktor_bleibt_verlangt(): void
    {
        $this->anmelden(true, twoFactor: true);

        $this->assertGuest();
        $this->assertCount(1, $this->ident->revoked);
    }

    /** Auflage 119: auch beim direkten Aufruf der Adresse des Core */
    public function test_bestaetigung_bei_ident_ersetzt_nie_den_eigenen_zweiten_faktor(): void
    {
        $this->anmelden(true);
        foreach ([null, now()->subHour()->getTimestamp()] as $own) {
            $this->withSession([StepUp::SESSION => $own]);
            $this->viaIdent('/anmelden/extern/ident/bestaetigen')->assertSessionHas('status', __('eduksx::auth.step_up_required'));
            $this->assertSame($own, session(StepUp::SESSION));
        }
    }

    public function test_loesen_verwirft_das_refresh_token(): void
    {
        $this->anmelden(true);
        $this->delete('/konto/anmeldedienste/ident/'.DB::table(Federation::TABLE)->value('id'), ['password' => self::PASSWORD])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->ident->revoked);
        $this->assertGuest();   // die Sitzung stammte aus der Verknüpfung (Core #453)
    }

    /** Core #456: Der Core beendet die Sitzung bei Ident selbst, das ID-Token geht nie über den Browser. */
    public function test_abmelden_beendet_die_sitzung_bei_ident_ohne_auswahlseite(): void
    {
        $this->anmelden(true);
        $this->travel(20)->minutes();   // das ID-Token ist längst abgelaufen

        $this->post('/abmelden', [], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', url('/'));
        $this->assertGuest();
        $this->assertCount(1, $this->ident->endedSessions);
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('flash.status', __('eduksx::auth.federation_logout_done')));
    }

    /** AB7: Bleibt die Sitzung bei Ident offen, steht das da, mit dem Weg zur Abmeldung dort. */
    public function test_abmelden_weist_auf_die_offene_sitzung_bei_ident_hin(): void
    {
        $this->anmelden(true);
        $this->ident->acceptLogoutHint = false;

        $this->post('/abmelden', [], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', route('ident.signed-out'));
        $this->assertGuest();
        $page = $this->get('/anmelden/ident/abgemeldet')->assertOk()->assertSee('Bei EduKSX-Ident abmelden')->assertSee(FakeIdent::ISSUER);
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $page->assertDontSee('id_token_hint');
        $this->get('/anmelden/ident/abgemeldet')->assertRedirect('/');
    }

    public function test_eigener_zweiter_faktor_verwirft_das_refresh_token(): void
    {
        $this->anmelden(true)->forceFill(['two_factor_secret' => self::TOTP_SECRET])->save();
        $this->app['auth']->forgetGuards();
        $this->post(route('account.two-factor.confirm'), ['code' => Totp::code(self::TOTP_SECRET)])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->ident->revoked);
    }

    public function test_abmelden_widerruft_das_refresh_token(): void
    {
        $this->anmelden(true);
        $this->post('/abmelden');

        $this->assertGuest();
        $this->assertCount(1, $this->ident->revoked);
    }

    public function test_gesperrtes_konto_verliert_auch_das_refresh_token(): void
    {
        $user = $this->anmelden(true);
        $user->forceFill(['status' => 'blocked'])->save();
        $this->app['auth']->forgetGuards();   // wie bei einer neuen Anfrage

        $this->get('/konto')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertCount(1, $this->ident->revoked);
    }

    public function test_systemseite_warnt(): void
    {
        $status = collect(GlossarySystemChecks::run())->first(fn ($c): bool => $c->name === 'Erprobung mit EduKSX-Ident');

        $this->assertStringContainsString('nur mit erfundenen Personen', (string) $status?->hint);
    }

    /** Mit einem anderen Anmeldedienst (prod) bleibt es bei der sparsamen Anbindung. */
    public function test_ohne_wirkung_mit_einem_anderen_anmeldedienst(): void
    {
        $off = ['generic', false];
        $on = ['ident', true];
        foreach ([['https://login.eduksx.ch', 'test', $off], ['https://login-test.eduksx.ch.example.org', 'test', $off], ['https://login-test.eduksx.ch', 'master', $off],
            ['https://login-test.eduksx.ch', '', $off], ['https://login-test.eduksx.ch/', 'test', $on], [FakeIdent::ISSUER, 'master', $on]] as [$issuer, $role, $expected]) {
            $_ENV['EDUKSX_IDENT_ISSUER'] = $_SERVER['EDUKSX_IDENT_ISSUER'] = $issuer;
            $_ENV['GLOSSARY_SYNC_ROLE'] = $_SERVER['GLOSSARY_SYNC_ROLE'] = $role;
            Env::enablePutenv();
            $provider = (require config_path('eduksx.php'))['federation']['providers']['ident'];
            $this->assertSame($expected, [$provider['kind'], $provider['second_factor']], $issuer.' '.$role);
        }
        unset($_ENV['GLOSSARY_SYNC_ROLE'], $_SERVER['GLOSSARY_SYNC_ROLE']);
        Env::enablePutenv();
        config(['eduksx.federation.providers.ident' => [...$provider, 'kind' => 'generic', 'second_factor' => false]]);

        $user = $this->anmelden(true);
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.erprobung', null));
        $this->post('/konto/anmeldedienste/ident/bestaetigen')->assertNotFound();
        $this->assertStringContainsString('Bitte entfernen', (string) collect(GlossarySystemChecks::run())->first(fn ($c): bool => $c->name === 'Erprobung mit EduKSX-Ident')?->hint);
        $this->assertFalse(Federation::providerFactor(request()));
        $this->assertNotNull($user->fresh());
    }
}
