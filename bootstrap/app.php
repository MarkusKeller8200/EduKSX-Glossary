<?php

use App\Access\CoreAccess;
use App\Http\Middleware\ApiLocale;
use App\Http\Middleware\AuthenticateServiceToken;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EmergencyAccountReadOnly;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\MetricsToken;
use App\Http\Middleware\NoIndexUnlessPublic;
use App\Http\Middleware\NoStoreWhenAuthenticated;
use App\Http\Middleware\PseudonymousThrottle;
use App\Http\Middleware\RedirectFormerHost;
use App\Http\Middleware\RequirePrivacyAcknowledgement;
use App\Http\Middleware\ResolveIdentRoles;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Http\Middleware\SessionTimeout;
use EduKSX\Core\Http\Problem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Farbschema ohne Cookie, nur im Browser (EduKSX-UI DS16, #622)

        // Sprache der API vor dem Abruflimit, damit auch 429 in der verlangten Sprache kommt (#326)
        $middleware->prependToPriorityList(ThrottleRequests::class, ApiLocale::class);

        // Hinter Traefik (Reverse Proxy): HTTPS und Client-IP aus den Proxy-Headern übernehmen.
        // Der Container ist nur über Traefik erreichbar (kein veröffentlichter Port).
        $middleware->trustProxies(at: '*');

        // Schutz-Kopfzeilen und X-Request-Id für alle Antworten kommen aus eduksx/core (#334)

        // Frühere Adresse weiterleiten (#304), vor allem anderen
        $middleware->prepend(RedirectFormerHost::class);
        // Messwerte zählt eduksx/core (#698); vorher das Token aus der Einstellung übergeben
        $middleware->prepend(MetricsToken::class);
        // Ohne GLOSSARY_SUCHMASCHINEN=true: X-Robots-Tag noindex auf allen Antworten (#393)
        $middleware->append(NoIndexUnlessPublic::class);

        $middleware->web(append: [
            // vollständige CSP mit Nonce, zuerst Report-Only (#397)
            ContentSecurityPolicy::class,
            // Sitzungsdauer aus eduksx/core (#699, KONZEPT-ANMELDUNG AN5): 30 Min. Leerlauf in der Administration,
            // 8 Std. sonst, absolut 12 Std.
            SessionTimeout::class,
            EnsureAccountActive::class,
            EmergencyAccountReadOnly::class,
            // Rollen aus EduKSX-Ident (#186), nur mit GLOSSARY_IDENT_ROLLEN
            ResolveIdentRoles::class,
            RequirePrivacyAcknowledgement::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            // angemeldete Seiten nicht zwischenspeichern (#537)
            NoStoreWhenAuthenticated::class,
        ]);

        // Schreibende API mit Token eines Servicekontos (#47)
        // Drosselungen legen die IP-Adresse nur pseudonym im Cache ab (#763); alias() ersetzt die Liste, darum beides zusammen
        $middleware->alias(['service.token' => AuthenticateServiceToken::class, 'throttle' => PseudonymousThrottle::class]);

        // Nicht angemeldet → Anmeldeseite
        $middleware->redirectGuestsTo('/anmelden');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // eigene Codes und Angaben zu einer anderen Person nie bis zur nächsten Anfrage in der Sitzung ablegen (#836); `nachweis` ist ein Passwort (#894)
        $exceptions->dontFlash(['code', 'anfrage', 'ziel_email', 'nachweis']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Meldungen von Datenbankfehlern enthalten SQL mit den Werten (Name, E-Mail): nur Klasse, SQLSTATE und Stelle im
        // Glossary ins Protokoll (#810)
        $exceptions->report(function (PDOException $e): false {
            $frame = array_values(array_filter($e->getTrace(), fn (array $f): bool => str_starts_with($f['file'] ?? '', app_path().DIRECTORY_SEPARATOR)))[0] ?? null;
            Log::error('glossary.database_error', array_filter([
                'exception' => $e::class,
                'sqlstate' => (string) $e->getCode(),
                'at' => $frame !== null ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $frame['file']).':'.($frame['line'] ?? 0) : null,
            ]));

            return false;
        });

        // Abgelaufener oder veränderter Bestätigungslink (#41): freundlich zur Anmeldung
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('register.verify')) {
                return redirect('/anmelden')->withErrors(['email' => 'Der Bestätigungslink ist abgelaufen. Bitte anmelden – der Link wird dann neu gesendet.']);
            }

            return null;
        });

        // Optimistisches Sperren (#286): inzwischen geändert – nichts überschrieben; Web zurück mit Meldung,
        // API und JSON als 409 «conflict» über eduksx/core (#334)
        $exceptions->render(function (StaleModel $e, Request $request) {
            if (Problem::handles($request) || $request->expectsJson()) {
                return $request->expectsJson() && ! Problem::handles($request) ? Problem::fromThrowable($e, $request) : null;
            }

            return back()->withErrors(['form' => $e->getMessage()])->withInput();
        });

        // Rollenmodell aus Core (#682, Auflage 74): fehlt ein Recht nur wegen einer abgelaufenen Bestätigung mit dem
        // zweiten Faktor, zur Bestätigung statt 403 (Web, ausgeschaltet nie)
        $exceptions->render(fn (AccessDeniedHttpException $e, Request $request) => CoreAccess::stepUpResponse($request));

        // API: Fehler als application/problem+json mit code und request_id aus eduksx/core (API-Standard A6, #334)
        Problem::register($exceptions);
    })->create();
