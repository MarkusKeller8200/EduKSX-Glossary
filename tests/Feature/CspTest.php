<?php

namespace Tests\Feature;

use EduKSX\Core\System\ContentPolicy;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Inhaltsregeln (CSP) und Trusted Types aus eduksx/core mit den Angaben des Glossary (#397, #961). */
final class CspTest extends TestCase
{
    public function test_meldet_ab_werk_nur_mit_nonce_und_trusted_types(): void
    {
        $response = $this->get('/')->assertOk();
        $policy = (string) $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("style-src-attr 'unsafe-inline'", $policy);
        $this->assertStringContainsString("form-action 'self' https://login.microsoftonline.com", $policy);
        $this->assertStringContainsString("require-trusted-types-for 'script'", $policy);
        $this->assertStringContainsString("trusted-types glossary-sw dompurify default 'allow-duplicates'", $policy); // #512
        $this->assertStringNotContainsString('report-uri', $policy);   // solche Meldungen enthielten besuchte Seiten
        $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $policy, $m));
        // Inline-Script und -Stil der Seite tragen dieselbe Nonce
        $this->assertStringContainsString('<script nonce="'.$m[1].'">', (string) $response->getContent());
        $this->assertStringContainsString('<style nonce="'.$m[1].'">', (string) $response->getContent());
        // erzwungen sind nur die Regeln, die immer gelten
        $enforced = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('default-src', $enforced);
        $this->assertStringContainsString("frame-ancestors 'self'", $enforced);
        $this->assertSame([], ContentPolicy::invalid());
    }

    public function test_erzwingen_je_schalter(): void
    {
        config(['eduksx.security_headers.content_policy' => 'enforce']);
        $headers = $this->get('/')->headers;
        $this->assertStringContainsString("default-src 'self'", (string) $headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('require-trusted-types-for', (string) $headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('require-trusted-types-for', (string) $headers->get('Content-Security-Policy-Report-Only'));

        config(['eduksx.security_headers.trusted_types' => 'enforce']);
        $this->assertStringContainsString('require-trusted-types-for', (string) $this->get('/')->headers->get('Content-Security-Policy'));
    }

    /** Die Umgebung wirkt, der frühere Schalter des Glossary auch, solange der neue leer ist (#961). */
    public function test_schalter_aus_der_umgebung(): void
    {
        $cases = [
            [[], 'report', 'report'],
            [['EDUKSX_CONTENT_POLICY' => 'enforce', 'EDUKSX_TRUSTED_TYPES' => 'enforce'], 'enforce', 'enforce'],
            [['GLOSSARY_CSP_ENFORCE' => 'true'], 'enforce', 'report'],
            [['GLOSSARY_CSP_ENFORCE' => 'true', 'EDUKSX_CONTENT_POLICY' => 'report'], 'report', 'report'],
        ];
        foreach ($cases as [$environment, $content, $types]) {
            foreach ($environment as $name => $value) {
                $_SERVER[$name] = $value;
            }
            try {
                $headers = (require config_path('eduksx.php'))['security_headers'];
            } finally {
                foreach (array_keys($environment) as $name) {
                    unset($_SERVER[$name]);
                }
            }
            $this->assertSame([$content, $types], [$headers['content_policy'], $headers['trusted_types']]);
        }
    }

    /** Scalar und Swagger setzen eigene Inline-Stile: erlaubt, Skripte nur mit Einmalwert, immer erzwungen (#961). */
    public function test_api_seiten_mit_eigenen_regeln(): void
    {
        foreach (['/api/docs', '/api/swagger'] as $path) {
            $response = $this->get($path)->assertOk();
            $policy = (string) $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $policy);
            $this->assertStringContainsString("connect-src 'self'", $policy);
            $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $policy, $m));
            $this->assertStringContainsString('<style nonce="'.$m[1].'">', (string) $response->getContent());
            $this->assertNull($response->headers->get('Content-Security-Policy-Report-Only'));
        }
    }

    public function test_keine_adresse_fuer_meldungen_des_browsers(): void
    {
        $this->post('/csp-bericht')->assertNotFound();
    }

    /** Trusted Types: HTML setzt die App nur über `safeHtml()`/`safeSvg()` (DOMPurify) ein, sonst bricht die Anzeige mit «enforce». */
    public function test_html_kommt_nur_gereinigt_auf_die_seite(): void
    {
        $gefunden = 0;
        foreach (File::allFiles(resource_path('js')) as $datei) {
            if (str_ends_with($datei->getFilename(), '.test.ts')) {
                continue;
            }
            preg_match_all('/(?:__html:|\.(?:inner|outer)HTML\s*=(?!=))\s*([^\s(;]+)/', $datei->getContents(), $treffer);
            foreach ($treffer[1] as $wert) {
                $gefunden++;
                $this->assertContains($wert, ['safeHtml', 'safeSvg'], $datei->getRelativePathname());
            }
        }
        $this->assertGreaterThanOrEqual(5, $gefunden);
    }
}
