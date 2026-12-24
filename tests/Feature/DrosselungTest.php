<?php

namespace Tests\Feature;

use App\Http\Middleware\PseudonymousThrottle;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter as RateLimiterService;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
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

    /** #763, Auflage 86: Im Cache steht weder die IP-Adresse noch ihr einfacher Hash, auch nicht bei Routen aus eduksx/core. */
    public function test_ip_adresse_nur_pseudonym_im_cache(): void
    {
        $spy = new class extends ArrayStore
        {
            /** @var list<string> */
            public array $keys = [];

            public function get($key)
            {
                $this->keys[] = (string) $key;

                return parent::get($key);
            }
        };
        $this->app->instance(RateLimiterService::class, new RateLimiterService(new Repository($spy)));
        RateLimiter::clearResolvedInstances();
        $ip = '203.0.113.7';
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);
        Route::middleware('throttle:30,1')->get('/probe-core', fn (): string => 'ok');

        $this->get('/probe-core')->assertOk()->assertHeader('X-RateLimit-Limit', '30');
        $this->postJson('/suche/ohne-treffer', ['begriff' => 'Muster']);
        $keys = array_unique($spy->keys);
        $this->assertNotEmpty($keys);
        $this->assertNotEmpty(array_filter($keys, fn (string $key): bool => str_starts_with($key, 'search-miss')));
        foreach ($keys as $key) {
            $this->assertStringNotContainsString($ip, $key);
            $this->assertStringNotContainsString(sha1('|'.$ip), $key);
        }
        // Gegenprobe: gleiche Adresse, gleicher Zähler; andere Adresse, anderer Zähler
        $this->get('/probe-core')->assertHeader('X-RateLimit-Remaining', '28');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])->get('/probe-core')->assertHeader('X-RateLimit-Remaining', '29');
    }

    /** #763: Zähler des zweiten Faktors und seines Zurücksetzens ohne IP-Adresse */
    public function test_schluessel_des_zweiten_faktors_ohne_ip_adresse(): void
    {
        config(['cache.default' => 'database']);
        $this->app->forgetInstance(RateLimiterService::class);
        RateLimiter::clearResolvedInstances();
        $ip = '203.0.113.7';
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);
        $this->withoutMiddleware(PseudonymousThrottle::class);   // hier zählen nur die Schlüssel der Controller
        $user = $this->userWithRoles([], 'person@schule.example');
        $hash = substr(hash_hmac('sha256', $user->id.'|'.$user->two_factor_secret, (string) config('app.key')), 0, 40);

        $this->withSession(['login.id' => $user->id])->post('/anmelden/code', ['code' => 'falsch'])->assertSessionHasErrors('code');
        $this->post(URL::temporarySignedRoute('two-factor.reset.confirm', now()->addMinutes(5), ['user' => $user->id, 'hash' => $hash]), [
            'email' => 'person@schule.example', 'password' => 'falsch-falsch-falsch',
        ])->assertSessionHasErrors('email');
        $keys = DB::table('cache')->pluck('key');
        $this->assertNotEmpty($keys->filter(fn (string $key): bool => str_contains($key, '2fa|')));
        $this->assertNotEmpty($keys->filter(fn (string $key): bool => str_contains($key, '2fa-reset-pw|')));
        $keys->each(fn (string $key) => $this->assertStringNotContainsString($ip, $key));
    }

    /** #763: Abgelaufene Zähler bleiben nicht liegen, gültige Einträge schon. */
    public function test_loeschfristen_entfernen_abgelaufene_eintraege(): void
    {
        config(['cache.default' => 'database']);
        DB::table('cache')->insert([
            ['key' => 'alt', 'value' => 'x', 'expiration' => now()->subMinute()->getTimestamp()],
            ['key' => 'neu', 'value' => 'x', 'expiration' => now()->addHour()->getTimestamp()],
        ]);

        $this->artisan('glossary:loeschfristen', ['--trocken' => true])->assertSuccessful();
        $this->assertTrue(DB::table('cache')->where('key', 'alt')->exists());
        $this->artisan('glossary:loeschfristen')->assertSuccessful();
        $this->assertFalse(DB::table('cache')->where('key', 'alt')->exists());
        $this->assertTrue(DB::table('cache')->where('key', 'neu')->exists());
    }

    private function postCspBericht(): TestResponse
    {
        return $this->call('POST', '/csp-bericht', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], (string) json_encode(['csp-report' => [
            'violated-directive' => 'require-trusted-types-for', 'blocked-uri' => 'trusted-types-sink', 'document-uri' => 'https://glossary.example/',
        ]]));
    }
}
