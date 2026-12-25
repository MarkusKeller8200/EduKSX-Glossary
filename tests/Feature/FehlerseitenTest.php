<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Fehlerseiten mit Fehlernummer (#586, Konzept Protokollierung §7). */
final class FehlerseitenTest extends TestCase
{
    public function test_404_zeigt_fehlernummer_wie_in_der_kopfzeile(): void
    {
        $response = $this->get('/gibt-es-nicht-'.uniqid())->assertNotFound()->assertSee('Seite nicht gefunden');
        $id = (string) $response->headers->get('X-Request-Id');
        $this->assertNotSame('', $id);
        $response->assertSee('Fehlernummer: <code>'.$id.'</code>', false);
    }

    public function test_wartung_zeigt_die_gemeinsame_seite(): void
    {
        $datei = resource_path('wartungsseite.html');
        if (! is_file($datei)) {
            $this->markTestSkipped('Frontend nicht gebaut (scripts/eduksx-icons.mjs)');
        }
        $this->wartung(function () use ($datei): void {
            $response = $this->get('/')->assertStatus(503)->assertHeader('Retry-After', '60');
            $this->assertSame(trim((string) file_get_contents($datei)), trim((string) $response->getContent()));
        });
    }

    public function test_wartung_mit_nonce_in_der_seite(): void
    {
        Route::middleware('web')->get('/test-503', fn () => abort(503));
        $html = (string) $this->get('/test-503')->assertStatus(503)->assertSee('Im Moment nicht erreichbar')->getContent();
        $this->assertMatchesRegularExpression('/<style\s+nonce="[^"]+"/', $html);
    }

    public function test_wartung_ohne_gebaute_datei(): void
    {
        $this->assertStringContainsString('Im Moment nicht erreichbar', view('errors.wartung-einfach')->render());
    }

    public function test_api_antwortet_in_der_wartung_mit_problem_json(): void
    {
        $this->wartung(function (): void {
            $this->getJson('/api/v1/terms')
                ->assertStatus(503)
                ->assertHeader('Retry-After', '60')
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 503)
                ->assertJsonPath('code', 'service_unavailable');
        });
    }

    private function wartung(callable $pruefen): void
    {
        $this->artisan('down', ['--retry' => 60])->assertSuccessful();
        try {
            $pruefen();
        } finally {
            $this->artisan('up');
        }
    }
}
