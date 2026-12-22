<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Notfall (#774): glossary:sitzungen-beenden meldet alle ab, ohne Personendaten in Ausgabe und Protokoll. */
final class SitzungenBeendenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
    }

    private function sitzungAnlegen(?string $userId): void
    {
        DB::table('sessions')->insert([
            'id' => Str::random(40), 'user_id' => $userId, 'ip_address' => '192.0.2.1', 'user_agent' => 'Test',
            'payload' => base64_encode('{}'), 'last_activity' => time(),
        ]);
    }

    public function test_vorschau_und_fehlender_grund_aendern_nichts(): void
    {
        $this->sitzungAnlegen((string) $this->admin()->id);
        $this->sitzungAnlegen(null);

        $this->assertSame(0, Artisan::call('glossary:sitzungen-beenden'));
        $this->assertStringContainsString('2 Sitzungen, davon 1 angemeldet', Artisan::output());
        $this->assertSame(1, Artisan::call('glossary:sitzungen-beenden', ['--ausfuehren' => true]));
        $this->assertSame(2, DB::table('sessions')->count());
        $this->assertSame([], $this->securityEvents('system.sessions_ended'));
    }

    public function test_beendet_alle_sitzungen_ohne_personendaten(): void
    {
        $admin = $this->admin();
        $this->sitzungAnlegen((string) $admin->id);
        $this->sitzungAnlegen(null);
        DB::table('password_reset_tokens')->insert(['email' => $admin->email, 'token' => 'x', 'created_at' => now()]);

        $this->assertSame(0, Artisan::call('glossary:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => 'Vorfall 2026-01']));
        $output = Artisan::output();
        $this->assertStringContainsString('2 Sitzungen beendet', $output);
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        $events = $this->securityEvents('system.sessions_ended');
        $this->assertCount(1, $events);
        $this->assertSame(2, $events[0]->details['count']);
        $this->assertSame('console', $events[0]->details['trigger']);
        foreach ([$output, (string) json_encode($events)] as $text) {
            $this->assertStringNotContainsString((string) $admin->id, $text);
            $this->assertStringNotContainsString($admin->email, $text);
            $this->assertStringNotContainsString('192.0.2.1', $text);
        }
    }

    public function test_bestehendes_cookie_gilt_danach_nicht_mehr(): void
    {
        $user = $this->userWithRoles([], 'person@example.org', false);
        // Sitzung wie nach einer Anmeldung, geprüft über das Cookie statt über actingAs
        $id = Str::random(40);
        DB::table('sessions')->insert([
            'id' => $id, 'user_id' => (string) $user->id, 'ip_address' => null, 'user_agent' => null,
            'payload' => base64_encode((string) json_encode([Auth::guard('web')->getName() => (string) $user->id])),
            'last_activity' => time(),
        ]);
        $open = function () use ($id): TestResponse {
            Auth::forgetGuards();
            $this->app?->forgetInstance('session');
            $this->app?->forgetInstance('session.store');

            return $this->withCookie((string) config('session.cookie'), $id)->get('/konto');
        };

        $open()->assertOk();
        Artisan::call('glossary:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => 'Übung']);
        $open()->assertRedirect('/anmelden');
    }

    public function test_ohne_datenbank_sitzungen_bricht_der_befehl_ab(): void
    {
        config(['session.driver' => 'file']);

        $this->assertSame(1, Artisan::call('glossary:sitzungen-beenden', ['--ausfuehren' => true, '--grund' => 'Übung']));
        $this->assertStringContainsString('nichts beendet', Artisan::output());
    }
}
