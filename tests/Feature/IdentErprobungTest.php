<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Support\GlossarySystemChecks;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Support\Env;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use Tests\WithIdent;

/** Erprobung auf test (Core #402, #405): zweiter Faktor und Refresh-Token von EduKSX-Ident. */
final class IdentErprobungTest extends TestCase
{
    use WithIdent;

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

    public function test_gesperrtes_konto_verliert_auch_das_refresh_token(): void
    {
        $user = $this->anmelden(true);
        $user->forceFill(['status' => 'blocked'])->save();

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
        foreach (['https://login.eduksx.ch' => ['generic', false], 'https://login-test.eduksx.ch.example.org' => ['generic', false],
            'https://login-test.eduksx.ch/' => ['ident', true], FakeIdent::ISSUER => ['ident', true]] as $issuer => $expected) {
            $_ENV['EDUKSX_IDENT_ISSUER'] = $_SERVER['EDUKSX_IDENT_ISSUER'] = $issuer;
            Env::enablePutenv();
            $provider = (require config_path('eduksx.php'))['federation']['providers']['ident'];
            $this->assertSame($expected, [$provider['kind'], $provider['second_factor']], $issuer);
        }
        config(['eduksx.federation.providers.ident' => [...$provider, 'kind' => 'generic', 'second_factor' => false]]);

        $user = $this->anmelden(true);
        $this->get('/konto')->assertInertia(fn (Assert $p) => $p->where('ident.erprobung', null));
        $this->post('/konto/anmeldedienste/ident/bestaetigen')->assertNotFound();
        $this->assertStringContainsString('Bitte entfernen', (string) collect(GlossarySystemChecks::run())->first(fn ($c): bool => $c->name === 'Erprobung mit EduKSX-Ident')?->hint);
        $this->assertFalse(Federation::providerFactor(request()));
        $this->assertNotNull($user->fresh());
    }
}
