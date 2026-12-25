<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Testing\FakeIdent;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\WithIdent;

/** Abmelden bei EduKSX-Ident beendet die Sitzung im Glossary (#342, Back-Channel-Logout). */
final class IdentAbmeldungTest extends TestCase
{
    use WithIdent;

    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    private function anmelden(bool $twoFactor = false): User
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', $twoFactor);
        $this->linkIdent($user);
        $this->get($this->ident->authorize((string) $this->get('/anmelden/extern/ident')->headers->get('Location')));

        return $user;
    }

    /** @param  array<string, mixed>  $claims */
    private function melden(array $claims = [], string $type = 'logout+jwt'): TestResponse
    {
        return $this->post('/anmelden/extern/ident/abmeldung', ['logout_token' => $this->ident->logoutToken($claims, $type)]);
    }

    public function test_abmelden_bei_ident_beendet_die_sitzung(): void
    {
        $user = $this->anmelden();
        $this->assertAuthenticatedAs($user);
        $this->get('/konto')->assertOk();

        $this->melden()->assertOk();

        $this->get('/konto')->assertRedirect('/anmelden')->assertSessionHas('status');
        $this->assertGuest();
        $this->assertCount(1, $this->securityEvents('logout.by_provider'));
    }

    public function test_abmelden_ueberall_ohne_sid(): void
    {
        $this->anmelden();

        $this->melden(['sid' => null])->assertOk();

        $this->get('/konto')->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_andere_sitzung_und_anmeldung_mit_passwort_bleiben(): void
    {
        $user = $this->anmelden();
        $this->melden(['sid' => 'fake-sid-9999'])->assertOk();
        $this->get('/konto')->assertOk();

        $this->post('/abmelden');
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->melden(['sid' => null])->assertOk();
        $this->get('/konto')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    /** #895: Nahm Ident eine Abmeldung nicht an, verlangt auch nach dem Abmelden im Glossary die nächste Anmeldung dort eine neue Eingabe. */
    public function test_eigene_abmeldung_behaelt_den_vermerk(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        foreach ([true, false] as $offen) {
            $this->flushSession();
            $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
            $this->assertAuthenticatedAs($user);
            session([Federation::SESSION_REAUTHENTICATE => 'ident', 'anderes' => 'x']);
            if (! $offen) {
                session()->forget(Federation::SESSION_REAUTHENTICATE);
            }
            $token = session()->token();

            $this->post('/abmelden')->assertRedirect('/')->assertSessionMissing('anderes');

            $this->assertGuest();
            $this->assertNotSame($token, session()->token());
            $ziel = (string) $this->get('/anmelden/extern/ident')->headers->get('Location');
            $this->assertSame($offen, str_contains($ziel, 'prompt=login'));
        }
    }

    /** Ein gesperrtes Konto verliert die Sitzung auf demselben Weg. */
    public function test_sperre_behaelt_den_vermerk(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $user->forceFill(['status' => 'blocked'])->save();
        $this->actingAs($user)->withSession([Federation::SESSION_REAUTHENTICATE => 'ident'])->get('/konto')->assertRedirect('/anmelden');
        $this->assertGuest();
        $this->assertSame('ident', session(Federation::SESSION_REAUTHENTICATE));
    }

    /** Die Abmeldung trifft auch eine Anmeldung, die noch auf den eigenen zweiten Faktor wartet. */
    public function test_abmelden_waehrend_der_code_abfrage(): void
    {
        $this->anmelden(twoFactor: true);
        $this->assertGuest();

        $this->melden()->assertOk();

        $this->post('/anmelden/code', ['code' => Totp::code(self::TOTP_SECRET)])->assertRedirect('/anmelden');
        $this->assertGuest();
    }

    public function test_nach_der_code_abfrage_gilt_die_abmeldung_weiterhin(): void
    {
        $user = $this->anmelden(twoFactor: true);
        $this->post('/anmelden/code', ['code' => Totp::code(self::TOTP_SECRET)]);
        $this->assertAuthenticatedAs($user);

        $this->melden()->assertOk();

        $this->get('/konto')->assertRedirect('/anmelden');
    }

    /** Auflage 123: Das Verknüpfen öffnet eine Sitzung bei Ident, Abmelden beendet auch sie. */
    public function test_nach_dem_verknuepfen_fuehrt_abmelden_zu_ident(): void
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', twoFactor: false);
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
        $start = $this->post('/konto/anmeldedienste/ident', ['password' => self::PASSWORD]);
        $this->get($this->ident->authorize((string) $start->headers->get('Location')))->assertRedirect('/konto')->assertSessionHasNoErrors();
        $this->get('/konto')->assertOk();

        $this->post('/abmelden')->assertRedirectContains(FakeIdent::ISSUER.'/oidc/v1/end_session');
        $this->assertGuest();
    }

    public function test_ungueltige_oder_fremde_tokens(): void
    {
        $this->anmelden();

        foreach ([['aud' => 'fremd'], ['iss' => 'https://fremd.example'], ['events' => null], ['exp' => now()->subHour()->getTimestamp()], ['nonce' => 'x']] as $claims) {
            $this->melden($claims)->assertStatus(400);
        }
        $this->post('/anmelden/extern/ident/abmeldung', ['logout_token' => 'kein.token.hier'])->assertStatus(400);
        $this->post('/anmelden/extern/ident/abmeldung')->assertStatus(400);

        $this->get('/konto')->assertOk();
        $this->assertDatabaseEmpty(FederatedSessions::TABLE);
    }
}
