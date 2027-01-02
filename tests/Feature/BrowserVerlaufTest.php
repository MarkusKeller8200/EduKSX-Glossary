<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * «Zurück» nach dem Ende der Sitzung zeigt nichts mehr vom Konto (#973): Inertia verschlüsselt den Verlauf des Browsers, und die
 * nächste Seite verlangt, den Schlüssel zu verwerfen. Den Teil im Browser prüft `resources/js/lib/verlauf.test.ts`.
 */
final class BrowserVerlaufTest extends TestCase
{
    private const PASSWORD = 'ein-langes-Test-Passwort-1';

    private function konto(): User
    {
        $user = $this->userWithRoles([Role::USER], 'lea@schule.example', false);
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function seite(TestResponse $response): array
    {
        return $response->assertOk()->viewData('page');
    }

    public function test_verlauf_ist_verschluesselt_und_bleibt_waehrend_der_sitzung(): void
    {
        $this->konto();
        $this->get('/');   // erste Seite nach der Anmeldung

        $page = $this->seite($this->get('/konto'));
        $this->assertTrue($page['encryptHistory'] ?? false);
        $this->assertArrayNotHasKey('clearHistory', $page);
    }

    public function test_kennung_gilt_je_sitzung(): void
    {
        $this->assertNull($this->seite($this->get('/'))['props']['auth']['sitzung']);
        $user = $this->konto();
        $mark = $this->seite($this->get('/konto'))['props']['auth']['sitzung'];
        $this->assertSame($mark, $this->seite($this->get('/'))['props']['auth']['sitzung']);

        $this->post('/abmelden');
        $this->assertNull($this->seite($this->get('/'))['props']['auth']['sitzung']);
        $this->post('/anmelden', ['email' => $user->email, 'password' => self::PASSWORD]);
        $again = $this->seite($this->get('/konto'))['props']['auth']['sitzung'];
        $this->assertIsString($again);
        $this->assertNotSame($mark, $again);
    }

    public function test_abmelden_verwirft_den_verlauf_einmal(): void
    {
        $this->konto();
        $this->get('/konto');
        $this->post('/abmelden')->assertRedirect('/');

        $this->assertTrue($this->seite($this->get('/'))['clearHistory'] ?? false);
        $this->assertArrayNotHasKey('clearHistory', $this->seite($this->get('/')));
    }

    /** Die abgelaufene Sitzung beendet der Core; verworfen wird der Verlauf auf der Anmeldeseite. */
    public function test_abgelaufene_sitzung_verwirft_den_verlauf(): void
    {
        $this->konto();
        $this->get('/konto')->assertOk();
        session([SessionTimeout::SEEN => now()->subHours(9)->getTimestamp()]);

        $this->get('/konto')->assertRedirect('/anmelden');

        $this->assertGuest();
        $this->assertTrue($this->seite($this->get('/anmelden'))['clearHistory'] ?? false);
    }

    public function test_konto_loeschen_verwirft_den_verlauf(): void
    {
        $this->konto();
        $this->post('/konto/loeschen', ['password' => self::PASSWORD])->assertRedirect('/');

        $this->assertGuest();
        $this->assertTrue($this->seite($this->get('/'))['clearHistory'] ?? false);
    }
}
