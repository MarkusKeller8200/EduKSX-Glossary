<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Eigene Zähler je Drosselung (#761): Laravel zählt `throttle:n,m` ohne Namen und ohne Präfix für Gäste in einem
 * gemeinsamen Zähler je Adresse (angemeldet je Konto). So brauchten CSP-Berichte das Limit der Anmeldung auf.
 */
final class DrosselungTest extends TestCase
{
    public function test_csp_berichte_verbrauchen_das_limit_der_anmeldung_nicht(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postCspBericht()->assertNoContent();
        }
        $this->postCspBericht()->assertStatus(429);

        // Anmeldung geht weiter (falsches Passwort: Rückleitung mit Fehler statt 429)
        $this->post('/anmelden', ['email' => 'niemand@schule.example', 'password' => 'falsch-falsch-falsch'])
            ->assertRedirect()->assertSessionHasErrors('email');
    }

    public function test_fehlversuche_bei_der_anmeldung_werden_weiter_gebremst(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/anmelden', ['email' => "konto{$i}@schule.example", 'password' => 'falsch-falsch-falsch'])
                ->assertRedirect();
        }
        $this->post('/anmelden', ['email' => 'konto@schule.example', 'password' => 'falsch-falsch-falsch'])
            ->assertStatus(429);
    }

    public function test_jede_drosselung_hat_einen_eigenen_zaehler(): void
    {
        /** @var array<string, string> $praefixe Präfix => "n,m" */
        $praefixe = [];
        foreach (Route::getRoutes() as $route) {
            // nur eigene Routen; die Routen aus eduksx/core regelt Core selbst
            if (! str_starts_with($route->getActionName(), 'App\\')) {
                continue;
            }
            $eigene = [];
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware) || ! str_starts_with($middleware, 'throttle:')) {
                    continue;
                }
                $teile = explode(',', substr($middleware, strlen('throttle:')));
                $ort = $route->uri().' ('.$middleware.')';
                if (count($teile) === 1) {
                    $this->assertNotNull(RateLimiter::limiter($teile[0]), "Unbekannte benannte Drosselung: {$ort}");
                    $schluessel = 'benannt:'.$teile[0];
                } else {
                    $this->assertCount(3, $teile, "Drosselung ohne Präfix teilt den Zähler mit allen anderen: {$ort}");
                    $this->assertNotSame('', trim($teile[2]), "Leeres Präfix: {$ort}");
                    $limit = $teile[0].','.$teile[1];
                    $praefixe[$teile[2]] ??= $limit;
                    $this->assertSame($praefixe[$teile[2]], $limit, "Präfix mit zwei verschiedenen Limits: {$ort}");
                    $schluessel = 'praefix:'.$teile[2];
                }
                $this->assertNotContains($schluessel, $eigene, "Zwei Drosselungen auf demselben Zähler: {$ort}");
                $eigene[] = $schluessel;
            }
        }
        $this->assertNotEmpty($praefixe);
    }

    private function postCspBericht(): TestResponse
    {
        return $this->call('POST', '/csp-bericht', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], (string) json_encode(['csp-report' => [
            'violated-directive' => 'require-trusted-types-for', 'blocked-uri' => 'trusted-types-sink', 'document-uri' => 'https://glossary.example/',
        ]]));
    }
}
