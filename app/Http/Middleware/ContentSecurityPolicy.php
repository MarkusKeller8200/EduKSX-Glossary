<?php

namespace App\Http\Middleware;

use App\Access\Sso\IdentLogin;
use Closure;
use EduKSX\Core\Spam\SpamGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vollständige Content Security Policy mit Nonce und Trusted Types (#397, Pentest 15.11.2026). Ergänzt die
 * Kopfzeilen aus eduksx/core (frame-ancestors, frame-src, object-src, base-uri), die unverändert bleiben.
 *
 * Stufe 1 (Vorgabe): `Content-Security-Policy-Report-Only` – Verstösse landen über /csp-bericht im Protokoll, nichts
 * wird blockiert. Stufe 2 mit `GLOSSARY_CSP_ENFORCE=true`: die Richtlinie wird zusätzlich erzwungen (Trusted Types
 * bleiben bis zur eigenen Freigabe Report-Only, weil Mermaid und andere Stellen innerHTML nutzen).
 */
class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        if (! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }
        $policy = self::policy($nonce);
        $response->headers->set('Content-Security-Policy-Report-Only', implode('; ', [...$policy, "require-trusted-types-for 'script'", self::TRUSTED_TYPES, 'report-uri /csp-bericht']));
        $response->headers->set(self::PENDING, implode('; ', $policy));

        return $response;
    }

    /**
     * Zugelassene Trusted-Types-Regeln (#512): «glossary-sw» für die Registrierung des Service Workers, «dompurify» für
     * DOMPurify (auch in Mermaid gebündelt, darum doppelt erlaubt), «default» nur für Titel und Ladebalken von Inertia
     * (#761, resources/js/lib/trusted-types.ts). Weitere Regeln mit der Freigabe von Trusted Types.
     */
    public const TRUSTED_TYPES = "trusted-types glossary-sw dompurify default 'allow-duplicates'";

    /** Interne Kopfzeile: Richtlinie zum Erzwingen, bis die Kopfzeilen aus eduksx/core gesetzt sind. */
    public const PENDING = 'X-Glossary-Csp';

    /**
     * Nach allen Middlewares (Ereignis RequestHandled): mit GLOSSARY_CSP_ENFORCE=true die Richtlinie an die von
     * eduksx/core anhängen. Die interne Kopfzeile verlässt den Server nie.
     */
    public static function finalize(Response $response): void
    {
        $pending = $response->headers->get(self::PENDING);
        $response->headers->remove(self::PENDING);
        if ($pending === null || ! (bool) config('glossary.csp_enforce', false)) {
            return;
        }
        $core = (string) $response->headers->get('Content-Security-Policy');
        $response->headers->set('Content-Security-Policy', implode('; ', array_filter([$core, $pending])));
    }

    /** Adresse von EduKSX-Ident ohne Pfad; leer, solange die Anmeldung damit aus ist. */
    private static function identOrigin(): string
    {
        $url = IdentLogin::enabled() ? parse_url((string) config('eduksx.federation.providers.ident.issuer')) : null;

        return is_array($url) && isset($url['scheme'], $url['host']) ? $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '') : '';
    }

    /** @return list<string> */
    public static function policy(string $nonce): array
    {
        // Cloudflare nur, wenn Turnstile eingeschaltet ist (#739); sonst kein externer Dienst in der Richtlinie
        $turnstile = implode(' ', SpamGuard::frameSources());

        return [
            "default-src 'self'",
            trim("script-src 'self' 'nonce-{$nonce}' {$turnstile}"),
            "style-src 'self' 'nonce-{$nonce}'",
            // React setzt Stile als Attribut (style="…"); das erlaubt keine Scripts
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            trim("connect-src 'self' {$turnstile}"),
            "worker-src 'self'",
            "manifest-src 'self'",
            trim("form-action 'self' https://login.microsoftonline.com ".self::identOrigin()),   // Formulare, die zu Ident weiterleiten (#185, #808)
        ];
    }
}
