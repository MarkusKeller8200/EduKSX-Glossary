<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;
use Tests\TestCase;

/** Strukturierte Protokolle und Metriken (#192, seit #698 aus eduksx/core). */
final class MetrikenTest extends TestCase
{
    private const TOKEN = 'geheimes-metrik-token-mit-mindestens-32-zeichen';

    public function test_ohne_token_aus(): void
    {
        config(['glossary.metrics_token' => '']);
        $this->get('/metrics')->assertNotFound();
    }

    public function test_zu_kurzes_token_gilt_als_aus(): void
    {
        // Core verlangt mindestens 32 Zeichen (Geheimnis); kürzere schalten die Messwerte nicht ein (#698)
        config(['glossary.metrics_token' => 'zu-kurz']);
        $this->get('/metrics', ['Authorization' => 'Bearer zu-kurz'])->assertNotFound();
    }

    public function test_nur_mit_token_und_im_format_von_prometheus(): void
    {
        config(['glossary.metrics_token' => self::TOKEN]);
        $this->get('/metrics')->assertStatus(401);
        $this->get('/metrics', ['Authorization' => 'Bearer falsch'])->assertStatus(401);

        $this->getJson('/api/v1/terms')->assertOk();
        $this->get('/')->assertOk();
        $this->post('/anmelden', ['email' => 'niemand@example.org', 'password' => 'falsch-falsch-falsch']);

        $body = (string) $this->get('/metrics', ['Authorization' => 'Bearer '.self::TOKEN])
            ->assertOk()->assertHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8')->getContent();
        // Namen und Labels von eduksx/core (#698): module, class statt group
        $this->assertStringContainsString('eduksx_build_info{module="glossary",version="', $body);
        $this->assertMatchesRegularExpression('/^eduksx_http_requests_total\{module="glossary",class="read_public",status="2xx"\} [1-9]/m', $body);
        $this->assertStringContainsString('eduksx_http_request_duration_seconds_bucket{module="glossary",class="read_public",le="+Inf"}', $body);
        $this->assertStringContainsString('eduksx_logins_total{module="glossary",result="failed"} 1', $body);
        $this->assertStringContainsString('eduksx_glossary_terms_published{module="glossary"} 0', $body);
        $this->assertStringContainsString('eduksx_glossary_proposals_open{module="glossary"}', $body);
        $this->assertStringNotContainsString('glossary_http_requests_total{group=', $body, 'alte Namen des Glossary sind weg');
        $this->assertStringNotContainsString('@', $body, 'keine Personendaten');
    }

    public function test_protokoll_als_json_mit_request_id(): void
    {
        config(['logging.channels.stderr.formatter' => JsonFormatter::class]);
        $handler = Log::channel('stderr')->getLogger()->getHandlers()[0] ?? null;
        $this->assertNotNull($handler);
        $this->assertInstanceOf(JsonFormatter::class, $handler->getFormatter());

        $this->actingAs($this->userWithRoles([Role::USER], 'lea@schule.example'));
        $response = $this->getJson('/api/v1/terms');
        $this->assertNotSame('', (string) $response->headers->get('X-Request-Id'));
    }
}
