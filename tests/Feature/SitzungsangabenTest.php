<?php

namespace Tests\Feature;

use App\Auth\SparseSessionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sitzungen speichern weder IP-Adresse noch Browser-Kennung (#876). */
class SitzungsangabenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
    }

    public function test_sitzung_ohne_ip_adresse_und_browser(): void
    {
        $this->withHeader('User-Agent', 'Testbrowser')->get('/anmelden')->assertOk();

        $session = DB::table('sessions')->sole();
        $this->assertNull($session->ip_address);
        $this->assertNull($session->user_agent);
        $this->assertNotSame('', $session->payload);
    }

    public function test_bisherige_angaben_werden_geleert_und_das_konto_bleibt(): void
    {
        $user = $this->admin();
        DB::table('sessions')->insert(['id' => str_repeat('a', 40), 'user_id' => $user->id, 'ip_address' => '192.0.2.1', 'user_agent' => 'Testbrowser', 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($user);

        $handler = $this->app->make('session')->driver('database')->getHandler();
        $this->assertInstanceOf(SparseSessionHandler::class, $handler);
        $handler->read(str_repeat('a', 40));
        $handler->write(str_repeat('a', 40), 'inhalt');

        $session = DB::table('sessions')->where('id', str_repeat('a', 40))->sole();
        $this->assertNull($session->ip_address);
        $this->assertNull($session->user_agent);
        $this->assertEquals($user->id, $session->user_id);
    }
}
