<?php

namespace Tests\Feature;

use App\Glossary\ApiPresenter;
use Tests\TestCase;

/** Öffentliche API: Einstieg, OpenAPI, Doku-Seite, Fehlerformat (#25, #26). */
class ApiTest extends TestCase
{
    public function test_einstieg_v1(): void
    {
        $this->getJson('/api/v1')
            ->assertOk()
            ->assertJsonPath('api_version', 'v1')
            ->assertJsonPath('release.release', 0)
            ->assertJsonPath('stability', 'preview')
            ->assertJsonPath('license.name', 'CC BY 4.0')
            ->assertJsonStructure(['name', 'api_version', 'app_version', 'app_label', 'app_stage', 'release', 'openapi', 'docs', 'endpoints']);
    }

    public function test_openapi_json_und_yaml(): void
    {
        $spec = $this->get('/api/openapi.json')->assertOk()->assertHeader('Content-Type', 'application/json; charset=utf-8')->json();
        $this->assertSame('3.1.0', $spec['openapi']);
        foreach (['/v1', '/v1/terms', '/v1/terms/{id_or_slug}', '/v1/categories', '/v1/sources', '/v1/releases/latest', '/v1/changes', '/v1/exports'] as $path) {
            $this->assertArrayHasKey($path, $spec['paths'], "Pfad {$path} fehlt in der OpenAPI-Beschreibung");
        }

        $this->assertStringStartsWith('application/yaml', (string) $this->get('/api/openapi.yaml')->assertOk()->headers->get('Content-Type'));
    }

    /** Jede Route unter /api steht in der Beschreibung, auch die internen (#703, API-Standard G4). */
    public function test_jede_route_der_api_ist_beschrieben(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi/glossary-v1.json')), true);
        // die Beschreibung selbst und die Doku-Seiten sind keine Operationen
        $ohne = ['api/openapi.json', 'api/openapi.yaml', 'api/postman.json', 'api/docs', 'api/swagger'];
        $geprueft = 0;
        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            // Routen von eduksx/core (eduksx.*, z. B. Empfang S4) beschreibt spec/ der Plattform
            // /api/sync/* ist der frühere Pfad von /api/v1/sync/* (bis 1.0, #703)
            $name = (string) $route->getName();
            if (! str_starts_with($uri, 'api/') || in_array($uri, $ohne, true) || str_starts_with($name, 'eduksx.') || str_starts_with($name, 'api.sync.')) {
                continue;
            }
            $path = rtrim('/'.substr($uri, strlen('api/')), '/');
            $this->assertArrayHasKey($path, $spec['paths'], "Route {$uri} fehlt in openapi/glossary-v1.json");
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->assertArrayHasKey(strtolower($method), $spec['paths'][$path], "{$method} {$uri} fehlt in openapi/glossary-v1.json");
            }
            $geprueft++;
        }
        $this->assertGreaterThan(15, $geprueft);
        foreach (['/v1/sync/state', '/v1/sync/items', '/v1/sync/dump', '/v1/sync/upload'] as $path) {
            foreach ($spec['paths'][$path] as $operation) {
                $this->assertTrue($operation['x-eduksx-internal'] ?? false, "{$path} ist nicht als intern markiert");
            }
        }
    }

    /** Öffentliche Beschreibung, Doku und Postman zeigen die internen Endpunkte nicht (#703). */
    public function test_oeffentliche_beschreibung_ohne_interne_endpunkte(): void
    {
        foreach (['/api/openapi.json', '/api/openapi.yaml'] as $url) {
            $spec = json_decode((string) $this->get($url)->assertOk()->getContent(), true);
            $this->assertArrayNotHasKey('/v1/sync/state', $spec['paths']);
            $this->assertArrayHasKey('/v1/proposals', $spec['paths']);
            $this->assertStringNotContainsString('x-eduksx-internal', (string) json_encode($spec));
            $this->assertNotContains('Entwicklungs-Sync', array_column($spec['tags'], 'name'));
        }
        $this->assertStringNotContainsString('/sync/', (string) $this->get('/api/postman.json')->assertOk()->getContent());
    }

    /** Postman-Sammlung (#158): jeder Endpunkt der OpenAPI-Beschreibung ist enthalten und herunterladbar. */
    public function test_postman_sammlung_deckt_alle_endpunkte_ab(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi/glossary-v1.json')), true);
        $collection = $this->get('/api/postman.json')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="eduksx-glossary.postman_collection.json"')->json();
        $this->assertSame('https://schema.getpostman.com/json/collection/v2.1.0/collection.json', $collection['info']['schema']);

        $requests = [];
        foreach ($collection['item'] as $folder) {
            foreach ($folder['item'] as $item) {
                $path = '/'.implode('/', array_map(fn (string $s): string => str_starts_with($s, ':') ? '{'.substr($s, 1).'}' : $s, $item['request']['url']['path']));
                $requests[] = strtolower($item['request']['method']).' '.$path;
            }
        }
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if ($operation['x-eduksx-internal'] ?? false) {
                    continue;   // interne Endpunkte gehören nicht in die Sammlung (#703)
                }
                $this->assertContains("{$method} {$path}", $requests, "{$method} {$path} fehlt in der Postman-Sammlung");
            }
        }
    }

    public function test_swagger_seite(): void
    {
        $this->get('/api/swagger')->assertOk()->assertSee('swagger-ui', false)->assertSee('/api/postman.json', false);
    }

    /** Beschreibung und Positivliste passen zusammen, auch in den Beispielen (DEC-020: keine own_*). */
    public function test_term_schema_entspricht_der_positivliste(): void
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi/glossary-v1.json')), true);
        $this->assertSame([...ApiPresenter::PUBLIC_TERM_FIELDS, ...ApiPresenter::LOCALIZED_FIELDS], array_keys($spec['components']['schemas']['Term']['properties']));

        $check = function (mixed $node) use (&$check): void {
            if (! is_array($node)) {
                return;
            }
            if (isset($node['slug'], $node['revision'], $node['categories'])) {
                $this->assertSame([], array_diff(array_keys($node), [...ApiPresenter::PUBLIC_TERM_FIELDS, ...ApiPresenter::LOCALIZED_FIELDS]), 'Beispiel mit Feldern ausserhalb der Positivliste');
            }
            foreach ($node as $child) {
                $check($child);
            }
        };
        $check($spec);
    }

    public function test_doku_seite(): void
    {
        $this->get('/api/docs')->assertOk()->assertSee('api-reference', false)->assertSee('/api/openapi.json', false)
            ->assertSee('Vorschau')->assertSee('CC BY 4.0');
        $this->getJson('/api/v1/exports?format=json')->assertJsonPath('license.attribution', 'EduKSX-Glossary, glossary.eduksx.ch');
        $this->assertSame('CC BY 4.0 (Daten)', $this->get('/api/openapi.json')->json('info.license.name'));
    }

    public function test_unbekannter_pfad_als_problem_json(): void
    {
        $this->get('/api/v1/gibt-es-nicht')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 404)
            ->assertJsonPath('title', 'Nicht gefunden.')
            ->assertJsonPath('code', 'not_found')
            ->assertJsonPath('type', 'https://docs.eduksx.ch/problems/not_found')
            ->assertHeader('X-Request-Id');
    }

    /** Fehlerformat nach API-Standard A6/C7 (#320): type, code, request_id, Titel in der Sprache; auch 401 und 429. */
    public function test_fehlerformat_nach_standard(): void
    {
        $missing = $this->getJson('/api/v1/terms/gibt-es-nicht', ['Accept-Language' => 'de-CH'])->assertNotFound()
            ->assertJsonPath('type', 'https://docs.eduksx.ch/problems/not_found')
            ->assertJsonPath('code', 'not_found')->assertJsonPath('title', 'Nicht gefunden.');
        $this->assertSame($missing->headers->get('X-Request-Id'), $missing->json('request_id'));
        $this->assertNotEmpty($missing->json('request_id'));

        foreach (['/api/v1', '/api/v1/terms', '/api/v1/categories'] as $path) {
            $this->assertNotEmpty($this->getJson($path)->headers->get('X-Request-Id'), $path);
        }

        $this->getJson('/api/v1/service/whoami')->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'unauthenticated')->assertJsonStructure(['type', 'title', 'request_id']);

        config(['eduksx.rate_limit.api' => 1]);
        $this->getJson('/api/v1/categories');
        $this->getJson('/api/v1/categories?locale=de')->assertStatus(429)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'too_many_requests')->assertJsonPath('title', 'Zu viele Anfragen.');
    }

    /** Datenstand als EduKSX-Release, bis 1.0 zusätzlich X-Glossary-Release (#327). */
    public function test_release_kopfzeilen(): void
    {
        $response = $this->getJson('/api/v1/terms');

        $this->assertNotNull($response->headers->get('EduKSX-Release'));
        $this->assertSame($response->headers->get('EduKSX-Release'), $response->headers->get('X-Glossary-Release'));
    }

    public function test_cors_fuer_lesezugriffe(): void
    {
        $this->get('/api/v1', ['Origin' => 'https://intranet.example.org'])
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }
}
