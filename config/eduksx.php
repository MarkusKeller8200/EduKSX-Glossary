<?php

use App\Http\Middleware\IdentLinkFailure;
use App\Http\Middleware\RequireTwoFactor;

// Konfiguration von eduksx/core (#334), aus vendor/eduksx/core/config/eduksx.php; Modulschlüssel fest «glossary».

// Anmeldung mit EduKSX-Ident (#185): ein, sobald Aussteller und Client-ID gesetzt sind
$ident = (string) env('EDUKSX_IDENT_ISSUER', '') !== '' && (string) env('EDUKSX_IDENT_CLIENT_ID', '') !== '';
// Erprobung auf test (Core #402, #405): zweiter Faktor und Refresh-Token von Ident. Wirkt nur mit dem Anmeldedienst von
// test UND der Rolle «test» der Instanz (prod: «master»), in Tests nur mit dem nachgestellten Anmeldedienst.
$identTrial = $ident && filter_var(env('EDUKSX_IDENT_ERPROBUNG', false), FILTER_VALIDATE_BOOL)
    && match (rtrim(trim((string) env('EDUKSX_IDENT_ISSUER', '')), '/')) {
        'https://login-test.eduksx.ch' => env('GLOSSARY_SYNC_ROLE') === 'test',
        'https://ident.eduksx.invalid' => env('APP_ENV') === 'testing',
        default => false,
    };
// Rollen aus Ident (#185, #186): nur mit dem Rollenmodell des Core und der Adresse von Ident für den Sperrstand; fehlt
// etwas, bleibt es aus, und die Systemseite nennt es (App\Access\Sso\IdentRoles)
$identRoles = $ident && filter_var(env('GLOSSARY_IDENT_ROLLEN', false), FILTER_VALIDATE_BOOL)
    && filter_var(env('GLOSSARY_ACCESS_CORE', false), FILTER_VALIDATE_BOOL)
    && str_starts_with((string) env('EDUKSX_IDENT_URL', ''), 'https://') && (string) env('EDUKSX_IDENT_TOKEN', '') !== '';

return [
    /*
    | Modulschlüssel aus dem Modulregister (EduKSX-Architektur docs/REGISTER-MODULE.md): englisch, Kleinbuchstaben,
    | ohne Bindestrich, nie geändert. Benennt Fehlertypen, Tokens, Ereignisse und MCP-Werkzeuge (API-Standard G2).
    */
    'module' => 'glossary',

    /*
    | Version für Steckbrief, /health und Historie: leer = Datei VERSION (wie config('glossary.version')).
    */
    'version' => env('EDUKSX_VERSION'),

    /*
    | Steckbrief GET /.well-known/eduksx-module.json (Plattform S5, #189). Nur, was das Glossary heute wirklich bietet:
    | Scopes nach Standard folgen mit #323, Rollen für Ident mit #186, Plugin-Abschnitt «ui» mit der Plugin-Probe.
    */
    'manifest' => [
        'name' => 'EduKSX-Glossary',
        'operation_mode' => 'central',
        'api_versions' => ['v1'],
        // Scope für Dienste mit Token von Ident (#188), nur eingeschaltet; Ident vergibt nichts, was hier nicht steht
        'scopes_offered' => filter_var(env('EDUKSX_IDENT_SERVICE_TOKENS', false), FILTER_VALIDATE_BOOL) ? ['glossary:terms.read'] : [],
        'scopes_required' => [],
        'roles' => [],
        'events_emitted' => [],
        'events_consumed' => ['ident.membership.removed', 'ident.organization.deleted', 'ident.user.deleted', 'ident.user.disabled'],
        'classification' => 'internal',
        'data_license' => 'CC-BY-4.0',
        // Plugins für Gastgeber (#338, KONZEPT-PLUGINS): Web-Komponenten, Kachel «Suche», Suche für die Gastgeber-Suche
        'ui' => [
            'elements' => '/ui/v1/glossary.js',
            'widgets' => [
                ['id' => 'term-search', 'title' => 'Glossary-Suche', 'element' => 'glossary-search', 'audience' => 'public'],
            ],
            'menu' => [
                ['title' => 'Glossary', 'url' => '/'],
            ],
            'search' => ['url' => '/api/v1/terms?q={query}', 'audience' => 'public'],
        ],
        'urls' => [
            'openapi' => '/api/openapi.json',
            'docs' => '/api/docs',
            'security_contact' => 'https://github.com/MarkusKeller8200/EduKSX-Glossary/security',
        ],
    ],

    /*
    | Bereitschaft GET /health (S5): database und migrations kritisch (503), queue und storage → degraded.
    */
    'health' => [
        'checks' => ['database', 'migrations', 'queue', 'storage'],
        'critical' => ['database', 'migrations'],
    ],

    'routes' => [
        'manifest' => true,
        'health' => true,
        'metrics' => true,
    ],

    // Token der Messwerte: kommt aus der Einstellung «metrics.token» (GLOSSARY_METRICS_TOKEN), nicht aus
    // EDUKSX_METRICS_TOKEN; die Middleware MetricsToken übergibt es je Anfrage (#698)
    'metrics' => [
        'token' => null,
    ],

    /*
    | Ereignisse von Ident (S4, #187): aktiv, sobald EDUKSX_EVENTS_KEYS gesetzt ist (Schlüssel von Ident, mehrere
    | durch Komma beim Wechsel). EDUKSX_EVENTS_SOURCES begrenzt auf die Adresse von Ident.
    */
    'events' => [
        'path' => 'api/v1/platform-events',
        'keys' => array_values(array_filter(explode(',', (string) env('EDUKSX_EVENTS_KEYS', '')))),
        'sources' => array_values(array_filter(explode(',', (string) env('EDUKSX_EVENTS_SOURCES', '')))),
        'tolerance' => 300,
        'max_bytes' => 262144,
        'rate_limit' => 600,
        'retention_days' => 30,
    ],

    /*
    | Anmeldung mit EduKSX-Ident (#185, #202, docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md). Ohne EDUKSX_IDENT_ISSUER und
    | EDUKSX_IDENT_CLIENT_ID keine Route, kein Knopf, keine Verbindung nach aussen. Das Geheimnis steht nie hier, sondern
    | in EDUKSX_FEDERATION_IDENT_SECRET. Art `generic`: nur `openid`, kein Refresh-Token, keine Profilangaben, keine Rollen,
    | der eigene zweite Faktor gilt. Mit GLOSSARY_IDENT_ROLLEN Art `ident`: Rollen und zweiter Faktor aus dem Token (#186).
    | Ausnahme: EDUKSX_IDENT_ERPROBUNG auf test, siehe docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md Abschnitt 7.
    | Ganzer Abschnitt, weil die Konfiguration des Core nur auf oberster Ebene zusammengeführt wird.
    */
    'federation' => [
        'routes' => $ident,
        'prefix' => 'anmelden/extern',
        'middleware' => ['web', IdentLinkFailure::class],
        'discovery_ttl' => 3600,
        'jwks_ttl' => 3600,
        'jwks_refresh_seconds' => 60,
        'leeway' => 60,
        'after_logout' => '/',
        // Abmelden bei Ident beendet die Sitzung hier (#342); bei Ident einzutragen: {APP_URL}/anmelden/extern/ident/abmeldung
        'backchannel_logout' => $ident,
        'guard' => null,
        'mixed_allowed' => false,               // lokale Anmeldung sperren: spätere Etappe, braucht Notfallkonten (Core #352)
        // nur mit Rollen aus Ident und nur für ein neues Konto, in einer zweiten Anfrage nach der Hinweisseite (#826, FA8); darum nie
        // `profile` oder `email` in den Scopes unten. Zweck je Feld in docs/DATENSCHUTZ.md (Auflage 134)
        // ohne Rollen aus Ident nur Anmelden und Verknüpfen bestehender Konten (OA5, Core #487); so auch in Ident einzutragen
        'login_only' => $ident && ! $identRoles,
        // wer bei Problemen mit der Anmeldung hilft: Stelle oder Funktion, nie eine Person (#961); steht auf den Seiten der Anmeldung
        'support' => env('EDUKSX_SIGN_IN_SUPPORT'),
        'emergency_contacts' => env('EDUKSX_EMERGENCY_CONTACTS'),   // zwei Funktionsadressen für Meldungen zu den Notfallkonten (#893)
        'profile_claims' => $identRoles ? ['given_name', 'family_name', 'email'] : [],
        // vor dem Verknüpfen die bestätigte E-Mail-Adresse des Ident-Kontos zeigen (#808, VK13), nie ins Konto übernommen
        'link_label' => $identRoles && filter_var(env('GLOSSARY_IDENT_KONTO_ZEIGEN', false), FILTER_VALIDATE_BOOL) ? 'email' : null,
        // nach dem Lösen: Code für die Benutzerverwaltung, die unter «Benutzer» entscheidet (#836, VK4)
        'link_requests' => $ident,
        'link_view' => 'auth.ident-link',
        'account_view' => 'auth.ident-new-account',
        'account_created_view' => 'auth.ident-account-created',
        'logout_view' => 'auth.ident-logout',
        'ident_provider' => $ident ? 'ident' : null,
        'providers' => $ident ? [
            'ident' => [
                'kind' => $identTrial || $identRoles ? 'ident' : 'generic',
                'issuer' => env('EDUKSX_IDENT_ISSUER'),
                'client_id' => env('EDUKSX_IDENT_CLIENT_ID'),
                'scopes' => ['openid'],
                'second_factor' => $identTrial || $identRoles,
                'label' => 'EduKSX-Ident',
            ],
        ] : [],
    ],

    /*
    | Sperrstand und Quelle der Rollen (#682, #186). `enabled` und `local` setzt App\Access\CoreAccess::apply() mit dem
    | Rollenmodell. Die Adresse von Ident gilt nur mit GLOSSARY_IDENT_ROLLEN: Sie allein machte sonst alle lokalen Rollen
    | unwirksam. Ganzer Abschnitt, weil die Konfiguration des Core nur auf oberster Ebene zusammengeführt wird.
    */
    'access_state' => [
        'enabled' => false,
        'local' => false,
        'local_production' => filter_var(env('EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'local_with_ident' => $identRoles,
        'ident_url' => $identRoles ? env('EDUKSX_IDENT_URL') : null,
        'token' => $identRoles ? env('EDUKSX_IDENT_TOKEN') : null,
        'origin_store' => null,
    ],

    /*
    | Bestandsabgleich mit Ident (#820), je Konto ohne Schule: Das Glossary speichert sie nicht (KONZEPT-ROLLEN §8j GR6); in
    | Ident muss diese Form für das Glossary erlaubt sein. Die Adresse gilt auch ohne GLOSSARY_IDENT_ROLLEN: Dann findet er
    | nur Konten, die es in Ident nicht mehr gibt. Ganzer Abschnitt, weil die Konfiguration des Core nur auf oberster Ebene
    | zusammengeführt wird.
    */
    'ident_reconciliation' => [
        'enabled' => filter_var(env('EDUKSX_IDENT_RECONCILIATION', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'ident_url' => env('EDUKSX_IDENT_URL'),
        'token' => env('EDUKSX_IDENT_RECONCILIATION_TOKEN'),    // leer = EDUKSX_IDENT_TOKEN, nur mit GLOSSARY_IDENT_ROLLEN
        'hourly' => false,
        'delete_unknown' => false,                              // erst, wenn die Kennungen in Ident nachweislich stabil sind
        'per_account' => true,
    ],

    /*
    | Basis der Fehlertypen (API-Standard A6). Gemeinsame Typen: {base}/{code}, modul-eigene: {base}/{module}/{code}.
    */
    'problem_base_url' => env('EDUKSX_PROBLEM_BASE_URL', 'https://docs.eduksx.ch/problems'),

    /*
    | Pfade, deren Fehler als application/problem+json kommen (Request::is-Muster).
    */
    'api_paths' => ['api/*'],

    /*
    | Abruflimit «api» je Minute (API-Standard C5): je Token, sonst je Adresse.
    */
    'rate_limit' => [
        'api' => (int) env('EDUKSX_RATE_LIMIT_API', 120),
        'functions' => [],
    ],

    /*
    | Sicherheitsprotokoll des Core (#736, docs/PLAN-SICHERHEITSPROTOKOLL-2026-12.md). Frist im Glossary bis zum
    | Entscheid in EduKSX-Architektur #232 für alle Kategorien 1 Jahr (Plan Abschnitt 7); ein Test hält das fest.
    | Ganzer Abschnitt, weil die Konfiguration des Core nur auf oberster Ebene zusammengeführt wird.
    */
    'security_log' => [
        'table' => 'security_events',
        'retention_days' => 365,
        'retention' => ['roles' => 365, 'approvals' => 365, 'sensitive' => 365, 'emergency' => 365, 'holds' => 365],
        'categories' => ['role.' => 'roles', 'organization.admin_' => 'roles'],
        'end_actions' => [],
        'max_days' => 365,
        'denied_window_minutes' => 60,
        'allowed_window_minutes' => 60,
    ],

    /*
    | Datensicherung über den Core (#741, KONZEPT-DATENSICHERUNG des Core). Ganzer Abschnitt, weil die Konfiguration des
    | Core nur auf oberster Ebene zusammengeführt wird. Schalter: `create` an (tägliche Sicherung `glossary:sicherung`
    | ruft `eduksx:sicherung --ausloeser=scheduled`), `download` aus (Datenschutz-Auflage 17: kein Download über die
    | Oberfläche), `restore_command` an (Zurückspielen nur auf dem Server mit `glossary:wiederherstellen`).
    | Öffentlicher Schlüssel des Betriebs: EDUKSX_BACKUP_PUBLIC_KEY; der private Schlüssel liegt nie auf dem Server.
    | Ohne ihn bleibt `glossary:sicherung` im Übergang bei der bisherigen Kopie (docs/SELBST-HOSTEN.md).
    */
    'backups' => [
        'features' => ['list' => true, 'create' => true, 'download' => false, 'restore_command' => true],
        'sensitive' => false,
        'download_sensitive' => false,
        'self_hosted' => filter_var(env('EDUKSX_SELF_HOSTED', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'public_key' => env('EDUKSX_BACKUP_PUBLIC_KEY'),
        'path' => env('EDUKSX_BACKUP_PATH'),                    // null = storage/app/eduksx/sicherungen
        'work_path' => env('EDUKSX_BACKUP_WORK_PATH'),          // null = storage/app/eduksx/sicherungen-arbeit
        'operation_path' => env('EDUKSX_BACKUP_OPERATION_PATH'),
        'environments' => ['dev', 'test', 'staging', 'prod'],
        // Tabellen von Litestream (prod) nie sichern (#747); nicht in keep_tables, sonst wiese ein Umzug sie als
        // «nicht leer» ab. Sicherungen mit diesen Tabellen gibt es nur auf test (0.23.0-beta.3).
        // Abmeldungen von Ident gehören zu den Sitzungen (#342): beide bleiben beim Zurückspielen stehen.
        'skip_tables' => ['sessions', 'federation_logout_marks', 'cache', 'cache_locks', '_litestream_lock', '_litestream_seq'],
        'keep_tables' => [],
        'download_middleware' => null,
        'download_limit' => 2,
        'retention_days' => 30,                                 // wie die Sicherungen ausser Haus (LOESCHKONZEPT)
        'manifest_retention_days' => 365,
        'max_age_hours' => 26,
        'list_limit' => 50,
        'routes' => false,
        'route_path' => 'admin/sicherungen',
        'middleware' => null,
    ],

    /*
    | Löschregister des Core (#741, DB-Standard B3): jede endgültige Kontolöschung steht dort mit ID und Grund
    | (App\Support\CoreBackup::recordAccount). Schlüssel EDUKSX_ERASURE_KEY, Ablage EDUKSX_ERASURE_PATH auf einem
    | eigenen Volume (nicht mit der Datenbank gesichert). Nach einer Wiederherstellung löscht das Glossary registrierte
    | Konten über das Modell erneut (CoreBackup::eraseAccounts, Rückruf der Art `account`); seine Tabellen stehen darum
    | nicht unter `targets` – dort löschte der Core nur Zeilen, ohne Journal, Historie und Vorschläge zu bereinigen.
    */
    'erasure' => [
        'key' => env('EDUKSX_ERASURE_KEY'),
        'previous_keys' => [],
        'path' => env('EDUKSX_ERASURE_PATH'),   // null = storage/app/eduksx/loeschregister
        'targets' => [
            // Rollenmodell aus Core (#682, Auflage 71): Zuweisungen, Plattformrollen und Vorschläge eines Kontos
            'account' => ['access_assignments.subject', 'access_platform_assignments.subject', 'access_role_proposals.subject',
                'access_emergency_grants.subject', 'access_platform_audit_requests.account', 'access_closed_audit_requests.account',
                'access_platform_cutover_marks.account_id', 'command_requests.account'],
        ],
    ],

    // Spam-Schutz (#739): Block `spam` kommt unverändert aus Core (EDUKSX_SPAM_PROVIDER, Vorgabe honeypot)

    /*
    | Systemseite (#740, Core System\SystemOverview): eingebaute Prüfungen aus Core, eigene über
    | App\Support\GlossarySystemChecks. Werte der Umgebung: Core bringt die gemeinsamen, hier nur die des Glossary
    | ([Name, Gruppe, geheim, Bedeutung]). Hinweis auf neue Versionen: Opt-in je Instanz (Entscheid 18.12.2026) mit
    | EDUKSX_UPDATE_CHECK=true; die Einstellung «Auf neue Versionen prüfen» kann ihn zusätzlich ausschalten.
    */
    'system' => [
        'checks' => ['app_key', 'debug', 'url', 'secure_cookies', 'database', 'storage', 'mail', 'queue', 'health', 'backup', 'erasure', 'rest_register', 'platform_audit', 'emergency_accounts',
            'service_accounts', 'commands', 'modules', 'browser_permissions', 'content_policy', 'trash', 'alerts', 'outbox'],   // Bestandsabgleich mit Ident: GlossarySystemChecks
        'environment' => [
            ['GLOSSARY_HOST', 'Anwendung', false, 'Adresse der Instanz (APP_URL wird daraus gebildet)'],
            ['GLOSSARY_IMAGE', 'Anwendung', false, 'Image und Version des Containers'],
            ['GLOSSARY_REDIRECT_HOST', 'Anwendung', false, 'frühere Adresse, die weiterleitet'],
            ['DB_SCHEMA', 'Datenbank', false, 'Schema auf PostgreSQL'],
            ['LOG_FORMAT', 'Betrieb', false, 'json = eine Zeile JSON je Eintrag'],
            ['GLOSSARY_DEV_BACKUPS', 'Betrieb', false, 'Sicherung (Restore) in der Administration – nur auf dev'],
            ['GLOSSARY_DUMP_PASSWORD', 'Betrieb', true, 'Passwort für glossary:dump ohne Eingabe'],
            ['GLOSSARY_DUMP_REQUIRE_PASSWORD', 'Betrieb', false, 'Dumps nur mit Passwort (sperrt die Einstellung)'],
            ['EDUKSX_COMMAND_CONTACT', 'Betrieb', false, 'Funktionsadresse für heikle Befehle auf dem Server'],
            ['EDUKSX_CONTENT_POLICY', 'Betrieb', false, 'Content-Security-Policy: report oder enforce'],
            ['EDUKSX_TRUSTED_TYPES', 'Betrieb', false, 'Trusted Types: report oder enforce'],
            ['EDUKSX_MAIL_REDIRECT_TO', 'Betrieb', false, 'Ausserhalb des Betriebs: Adresse, die alle Mails erhält'],
            ['EDUKSX_MAIL_ALLOWED_DOMAINS', 'Betrieb', false, 'Ausserhalb des Betriebs: Domänen, die Mails direkt erhalten'],
            ['GLOSSARY_METRICS_TOKEN', 'Betrieb', true, 'Token für /metrics (sperrt die Einstellung)'],
            ['GLOSSARY_SOURCE_URL', 'Betrieb', false, 'Quellcode-Link (sperrt die Einstellung)'],
            ['GLOSSARY_UPDATE_KEY', 'Betrieb', true, 'Schlüssel des Update-Dienstes'],
            ['EDUKSX_UPDATE_CHECK', 'Betrieb', false, 'true = auf neue Versionen prüfen (Opt-in)'],
            ['EDUKSX_UPDATE_REPO', 'Betrieb', false, 'Repository der Releases (owner/name)'],
            ['EDUKSX_SPAM_PROVIDER', 'Anmeldung', false, 'Spam-Schutz der Registrierung: honeypot, turnstile oder none'],
            ['TURNSTILE_SITE_KEY', 'Anmeldung', false, 'Turnstile: öffentlicher Schlüssel (nur nach Freigabe)'],
            ['TURNSTILE_SECRET_KEY', 'Anmeldung', true, 'Turnstile: geheimer Schlüssel'],
            ['EDUKSX_IDENT_ISSUER', 'Anmeldung', false, 'Anmeldung mit EduKSX-Ident: Adresse des Ausstellers'],
            ['EDUKSX_IDENT_CLIENT_ID', 'Anmeldung', false, 'Client-ID des Glossary bei Ident'],
            ['EDUKSX_FEDERATION_IDENT_SECRET', 'Anmeldung', true, 'Geheimnis des Glossary bei Ident'],
            ['GLOSSARY_IDENT_ROLLEN', 'Anmeldung', false, 'Rollen und zweiter Faktor aus Ident für Sitzungen über Ident'],
            ['GLOSSARY_IDENT_KONTO_ZEIGEN', 'Anmeldung', false, 'E-Mail-Adresse des Ident-Kontos vor dem Verknüpfen zeigen'],
            ['GLOSSARY_IDENT_ZUGANGSROLLE', 'Anmeldung', false, 'Zugangsrolle für alle Mitarbeitenden einer Schule im Manifest'],
            ['EDUKSX_IDENT_URL', 'Anmeldung', false, 'Adresse von Ident für Sperren und Entzüge'],
            ['EDUKSX_IDENT_TOKEN', 'Anmeldung', true, 'Dienst-Token des Glossary bei Ident'],
            ['EDUKSX_IDENT_RECONCILIATION', 'Anmeldung', false, 'Täglicher Abgleich der Konten mit Ident'],
            ['EDUKSX_IDENT_RECONCILIATION_TOKEN', 'Anmeldung', true, 'Eigenes Dienst-Token für den Abgleich (leer = EDUKSX_IDENT_TOKEN)'],
            ['EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION', 'Anmeldung', false, 'Lokale Rollen im Betrieb bestätigen'],
            ['EDUKSX_IDENT_SERVICE_TOKENS', 'Anmeldung', false, 'Dienste mit Token von Ident lesen die Darstellung ihrer Organisation'],
            ['EDUKSX_IDENT_SERVICE_AUDIENCE', 'Anmeldung', false, 'Zielgruppe der API des Glossary bei Ident'],
            ['EDUKSX_REST_REGISTER_KEY', 'Anmeldung', true, 'Schlüssel des Ruheregisters'],
            ['EDUKSX_REST_REGISTER_BACKUP_DAYS', 'Anmeldung', false, 'So viele Tage reichen die Sicherungen zurück (Ruheregister)'],
            ['EDUKSX_SIGN_IN_SUPPORT', 'Anmeldung', false, 'Stelle, die bei Problemen mit der Anmeldung hilft'],
            ['EDUKSX_REST_REGISTER_PATH', 'Anmeldung', false, 'Ablage des Ruheregisters auf einem eigenen Volume'],
            ['EDUKSX_IDENT_ERPROBUNG', 'Anmeldung', false, 'Nur test: zweiten Faktor und Refresh-Token von Ident erproben'],
            ['MICROSOFT_CLIENT_ID', 'Anmeldung', false, 'Anmeldung mit Microsoft'],
            ['MICROSOFT_CLIENT_SECRET', 'Anmeldung', true, 'Geheimnis der Anmeldung mit Microsoft'],
        ],
        'update_check' => filter_var(env('EDUKSX_UPDATE_CHECK', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'update_repo' => env('EDUKSX_UPDATE_REPO', 'MarkusKeller8200/EduKSX-Glossary'),
    ],

    /*
    | Sicherheitskopfzeilen (API-Standard C6, Plattform §6). frame-src ergänzen nur, wenn das Modul etwas einbettet.
    */
    'security_headers' => [
        // Turnstile (Registrierung) ergänzt Core nur, wenn eingeschaltet (SpamGuard::frameSources, #739)
        'frame_src' => ["'self'"],
        'hsts' => 'max-age=31536000; includeSubDomains',
        'no_store_when_authenticated' => true,
        'microphone_paths' => [],
        'geolocation_paths' => [],
        'embeddable_paths' => [],
        // Inhaltsregeln (#397, #961): report = nur in der Konsole des Browsers melden, enforce = blockieren, off.
        // Der frühere Schalter GLOSSARY_CSP_ENFORCE=true erzwingt weiter, solange EDUKSX_CONTENT_POLICY leer ist
        'content_policy' => env('EDUKSX_CONTENT_POLICY') ?: ((filter_var(env('GLOSSARY_CSP_ENFORCE', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true) ? 'enforce' : 'report'),
        'script_policy' => env('EDUKSX_SCRIPT_POLICY'),
        'script_src' => [],
        'style_src' => [],
        'style_attributes' => true,     // React setzt Stile als Attribut (style="…"); Skripte laufen damit nicht
        'img_src' => [],
        'font_src' => [],
        'connect_src' => [],
        'media_src' => [],
        'worker_src' => [],
        'manifest_src' => [],
        'form_action' => ['https://login.microsoftonline.com'],     // Anmeldung mit Microsoft (Socialite); EduKSX-Ident kommt von selbst dazu
        // Trusted Types (#512, #761): «glossary-sw» für den Service Worker, «dompurify» für lib/safe-html.ts und Mermaid (darum doppelt erlaubt),
        // «default» nur für Titel und Ladebalken von Inertia (lib/trusted-types.ts)
        'trusted_types' => env('EDUKSX_TRUSTED_TYPES') ?: 'report',
        'trusted_type_policies' => ['glossary-sw', 'dompurify', 'default', "'allow-duplicates'"],
    ],

    /*
    | CORS-Voreinstellung (API-Standard C6), gilt, solange das Modul keine eigene config/cors.php hat:
    | öffentliche GET-Endpunkte für alle Herkünfte, ohne Cookies. Schreibende Endpunkte: eigene config/cors.php mit
    | einer Liste von Herkünften je Instanz, nie «*» mit Anmeldedaten.
    */
    'cors' => [
        'paths' => ['api/*'],
        'allowed_methods' => ['GET', 'HEAD', 'OPTIONS'],
        'allowed_origins' => ['*'],
        'allowed_origins_patterns' => [],
        'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'If-None-Match', 'X-Request-Id'],
        'exposed_headers' => ['ETag', 'EduKSX-Release', 'Retry-After', 'X-Request-Id'],
        'max_age' => 86400,
        'supports_credentials' => false,
    ],

    /*
    | E-Mail-Versand über den Core-Baustein (#657, eduksx/core Mail\MailConnections): Verbindungen in der Tabelle
    | `mail_connections`, Verwaltung unter Administration › System (Recht «system» mit zweitem Faktor). Ist der Versand
    | auf dem Server über die Umgebung eingestellt (MAIL_MAILER bzw. EDUKSX_MAIL_ENVIRONMENT), gilt die Umgebung und die
    | Administration ist gesperrt (wie bisher, #219). Ab Core 0.8 wird die Standard-Verbindung erst nach einer
    | erfolgreichen Testmail verwendet; bis dahin gilt der Mailer der Umgebung.
    */
    'mail' => [
        'table' => 'mail_connections',
        'environment' => env('MAIL_MAILER') !== null || (filter_var(env('EDUKSX_MAIL_ENVIRONMENT', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true),
        'routes' => true,
        'path' => 'admin/system/mail-verbindungen',
        'middleware' => ['web', 'auth', 'can:administration.access', RequireTwoFactor::class, 'can:system'],
        'middleware_write' => null,             // wie middleware
        // Core 0.8 (#646): Standard-Verbindung gilt erst nach erfolgreicher Testmail; SMTP nur zu öffentlichen Adressen
        'default_requires_test' => true,
        'smtp_ca_file' => env('EDUKSX_MAIL_SMTP_CA_FILE'),
        'smtp_private_hosts' => filter_var(env('EDUKSX_MAIL_SMTP_PRIVATE_HOSTS', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'smtp_names_only' => filter_var(env('EDUKSX_MAIL_SMTP_NAMES_ONLY', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'smtp_ports' => [25, 465, 587, 2525],
        'endpoints' => [
            'microsoft_login' => 'https://login.microsoftonline.com',
            'microsoft_graph' => 'https://graph.microsoft.com',
            'google_token' => 'https://oauth2.googleapis.com/token',
            'gmail' => 'https://gmail.googleapis.com',
        ],
    ],

    /*
    | Mail-Protokoll (#463): Baustein von eduksx/core (`EduKSX\Core\Mail\MailLog`, seit #694) in der Tabelle des
    | Glossary (gleicher Aufbau). Core hört auf MessageSent und JobFailed; das Glossary meldet keine eigenen Zuhörer an,
    | sonst stünde jede Mail doppelt im Protokoll. `kinds`: Bezeichnungen für die Systemseite.
    */
    'mail_log' => [
        'enabled' => true,
        'table' => 'mail_log',
        'retention_days' => 90,
        'namespaces' => ['App\\Mail\\', 'App\\Notifications\\'],
        'kinds' => [
            'TestMail' => 'Testmail',
            'ConfirmRegistration' => 'Registrierung bestätigen',
            'ResetPasswordNotification' => 'Passwort zurücksetzen',
            'ConfirmEmailChange' => 'Neue E-Mail-Adresse bestätigen',
            'EmailChangeNotice' => 'Hinweis: E-Mail-Adresse geändert',
            'InactivityNotice' => 'Hinweis vor Löschung (inaktiv)',
            'OrganizationInvitationMail' => 'Einladung in eine Organisation',
            'TwoFactorResetLink' => 'Zweiten Faktor zurücksetzen',
            'TwoFactorRemoved' => 'Hinweis: zweiter Faktor entfernt',
            'RecoveryCodesRenewed' => 'Hinweis: neue Wiederherstellungscodes',
            'ServiceResponsibleLostNotice' => 'Hinweis: Servicekonto ohne verantwortliche Person',
            'SecurityNotice' => 'Hinweis: Passwort, zweiter Faktor oder Anmeldedienst geändert',
            'ConfirmAccountDeletion' => 'Konto löschen bestätigen',
            'InvitationAccepted' => 'Hinweis: Einladung angenommen (nicht mehr verwendet)',
            'DomainMembersJoined' => 'Hinweis: Konten der Domain beigetreten (nicht mehr verwendet)',
            'JoinRequested' => 'Hinweis: Beitrittsanfrage an die Organisation',
            'JoinedByDomain' => 'Hinweis: in Organisation aufgenommen (nicht mehr verwendet)',
            'OrganizationReported' => 'Hinweis: Organisation gemeldet',
            'OrganizationChangedByPlatform' => 'Hinweis: Organisation durch die Plattform geändert',
            'RoleRequestDecided' => 'Bewerbung als Moderator/in entschieden',
            'RoleRequestSubmitted' => 'Hinweis: neue Bewerbung als Moderator/in',
            'SponsorDigest' => 'Hinweis an Paten: Prüfbedarf (monatlich)',
        ],
    ],
];
