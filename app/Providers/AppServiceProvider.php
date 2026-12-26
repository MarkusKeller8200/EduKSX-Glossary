<?php

namespace App\Providers;

use App\Access\AccessTexts;
use App\Access\CoreAccess;
use App\Access\IdentEvents;
use App\Access\PasswordPolicy;
use App\Access\Permission;
use App\Access\Schema2\PlatformGrantNotice;
use App\Access\Service\ServiceAccountManager;
use App\Access\Sso\IdentOrganizations;
use App\Access\UserAccounts;
use App\Auth\SparseSessionHandler;
use App\Data\DataClasses;
use App\Database\PostgresSchema;
use App\Glossary\Journal;
use App\Glossary\PublicCache;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Models\ServiceAccountToken;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Organizations\PlatformChange;
use App\Support\CoreBackup;
use App\Support\GlossarySystemChecks;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\PlatformRoleGranted;
use EduKSX\Core\Access\RightsOverview;
use EduKSX\Core\Accounts\AccountRights;
use EduKSX\Core\Accounts\ManagedAccounts;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Platform\Metrics;
use EduKSX\Core\Security\PseudonymousKey;
use EduKSX\Core\Service\IdentServiceTokens;
use EduKSX\Core\Settings\Settings as CoreSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\Provider as MicrosoftProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Planer im Container (#810): Meldungen geplanter Befehle über den Kanal aus docker/entrypoint.sh. Zur Laufzeit gelesen,
        // nicht aus dem Zwischenspeicher der Einstellungen; ohne den Kanal bleibt es bei stderr
        $stream = getenv('LOG_STDERR_STREAM');
        if (is_string($stream) && preg_match('#^php://fd/[3-9]$#', $stream) === 1) {
            config(['logging.channels.stderr.handler_with.stream' => $stream]);
        }
        // je Anfrage eine Instanz: Schlüssel des Zwischenspeichers nur einmal berechnen (#137)
        $this->app->scoped(PublicCache::class);
        // Konten für die Benutzerverwaltung des Core (#894)
        $this->app->bind(ManagedAccounts::class, UserAccounts::class);
        // Einstellungen über den Baustein von eduksx/core (#523): Definitionen des Glossary anmelden
        $this->app->afterResolving(CoreSettings::class, fn (CoreSettings $settings) => Settings::register($settings));
        // Servicekonten über den Baustein von eduksx/core (#697): Scopes, Regeln und Modelle des Glossary
        config(['eduksx.service_accounts' => array_merge((array) config('eduksx.service_accounts', []), ServiceAccountManager::config())]);
        config(['eduksx.service_accounts.ident.enabled' => config('glossary.ident.service_tokens') === true]);
        // Mit Rollen aus Ident prüft der Core, ob die verantwortliche Person noch Zugang hat (#186, MX15)
        if (config('eduksx.access_state.local_with_ident') === true) {
            config(['eduksx.service_accounts.check_responsible' => true]);
        }
        // Rollenmodell aus eduksx/core (#682): Konfiguration vor dem boot() des Core, damit Routen und Zeitplan stimmen
        if (CoreAccess::active()) {
            CoreAccess::apply();
        }
    }

    public function boot(): void
    {
        // Systemseite (#740): Prüfungen des Glossary zusätzlich zu denen aus Core
        GlossarySystemChecks::register();
        $this->configureDefaults();
        // Sitzungen ohne IP-Adresse und Browser-Kennung (#876)
        Session::extend('database', fn (Application $app): SparseSessionHandler => new SparseSessionHandler(
            DB::connection(config('session.connection')), (string) config('session.table', 'sessions'), (int) config('session.lifetime'), $app,
        ));

        // Datenklassen und Änderungsverlauf aus eduksx/core (#696): Liste des Glossary anmelden, Akteur wie im Journal
        DataClasses::register();
        ServiceAccountManager::register();
        // Dienste mit Token von Ident (#188): nur für zugeordnete, nicht gesperrte Organisationen
        IdentServiceTokens::organizationsUsing(fn (string $id): bool => IdentOrganizations::served($id) !== null);
        DataChanges::resolveActorUsing(function (): Actor {
            // Änderung durch die Verwaltung der Plattform an einer Organisation: ohne Namen (P9 Auflage 47)
            $platform = PlatformChange::actor();
            if ($platform !== null) {
                return $platform;
            }
            $user = auth()->user();
            $user = $user instanceof User ? $user : null;

            return new Actor(Journal::actorType($user), $user?->id, Journal::actorLabel($user));
        });

        // MCP-Server (#261, DEC-029 O5): 60 Anfragen pro Minute und IP-Adresse
        // MCP (#491): mit Token eines Servicekontos je Token, sonst je IP-Adresse
        RateLimiter::for('mcp', fn (Request $request) => Limit::perMinute(60)->by($request->attributes->get('service_token') instanceof ServiceAccountToken
            ? 'mcp-token:'.$request->attributes->get('service_token')->id
            : 'mcp:'.PseudonymousKey::of('glossary-mcp', (string) $request->ip())));
        // #776 (KW10 e): je Herkunft über alle Tokens, auch ungültige
        RateLimiter::for('mcp-herkunft', fn (Request $request) => Limit::perMinute(300)->by('mcp-herkunft:'.PseudonymousKey::of('glossary-mcp-herkunft', (string) $request->ip())));
        // Organisation melden (RO14 SG6): 5 je Stunde und Konto, eigener Zähler
        RateLimiter::for('organization-report', fn (Request $request) => Limit::perHour(5)->by('org-report:'.($request->user()?->getAuthIdentifier() ?? PseudonymousKey::of('glossary-org-report', (string) $request->ip()))));
        // Eigene Zähler (#761): Drosselungen ohne Namen und ohne Präfix teilen sich in Laravel einen Zähler je Adresse
        // bzw. Konto. So brauchten 24 CSP-Berichte das Limit der Anmeldung auf. Alle übrigen `throttle:n,m` tragen
        // darum ein Präfix (Routenname), geprüft in DrosselungTest. IP-Adresse nur pseudonym im Cache (Core #309, PseudonymousThrottle).
        $ip = fn (Request $request, string $zweck): string => 'ip:'.PseudonymousKey::of($zweck, (string) $request->ip());
        RateLimiter::for('anmeldung', fn (Request $request) => Limit::perMinute(10)->by($ip($request, 'glossary-anmeldung')));
        RateLimiter::for('anmeldung-code', fn (Request $request) => Limit::perMinute(10)->by($ip($request, 'glossary-anmeldung-code')));
        RateLimiter::for('csp-bericht', fn (Request $request) => Limit::perMinute(30)->by($ip($request, 'glossary-csp-bericht')));

        // CSP (#397): erst nach den Kopfzeilen von eduksx/core erzwingen bzw. die interne Kopfzeile entfernen
        // Leichte Stufe der Plattformrollen (Core E88, RO13 FP6): Vergabe dem Plattformbetrieb melden
        Event::listen(PlatformRoleGranted::class, [PlatformGrantNotice::class, 'handle']);
        Event::listen(RequestHandled::class, fn (RequestHandled $e) => ContentSecurityPolicy::finalize($e->response));

        // Rechte aus Rollen (#36, DEC-017): je Recht ein Gate; Prüfung immer serverseitig. Privilegierte Rechte nur
        // mit bestätigtem zweitem Faktor und aktivem Konto (#37, KONZEPT-BENUTZER 5.3); Grundrechte ohne (#110)
        // Rollenmodell aus Core (#682, S3): dieselben Namen, die Prüfung läuft dann über CoreAccess und die Gates des Core
        foreach (Permission::keys() as $permission) {
            Gate::define($permission, fn (User $user): bool => CoreAccess::active() && ! Permission::isBasic($permission)
                ? CoreAccess::allows($user, $permission)
                : $user->isActive()
                    && $user->hasPermission($permission)
                    && (Permission::isBasic($permission) || $user->hasTwoFactor()));
        }
        if (CoreAccess::active()) {
            CoreAccess::boot();
            RightsOverview::using(new AccessTexts);   // Rechteübersicht unter «Mein Konto» (#892)
        }
        // Benutzerverwaltung des Core (#894): Ohne sein Rollenmodell hängen seine drei Rechte an «Benutzer und Rollen verwalten»
        foreach (CoreAccess::active() ? [] : AccountRights::MANAGEMENT as $right) {
            Gate::define($right, fn (User $user): bool => Gate::forUser($user)->allows('manage-users'));
        }
        // Zugang zur Administration: irgendein Recht ausser den Grundrechten und dem Entwicklermodus (Einrichtung des zweiten Faktors
        // ist dort möglich; die einzelnen Aktionen verlangen ihn)
        Gate::define('administration.access', fn (User $user): bool => $user->isActive() && $user->mayAdministrate());

        // Ereignisse von EduKSX-Ident (#187): Empfang und Signatur über eduksx/core, Wirkung hier
        IdentEvents::register();

        // Datensicherung über den Core (#741): Löschregister erneut anwenden, danach Sperrstand und Löschfristen
        CoreBackup::register();

        // PostgreSQL: Schema «glossary» anlegen, falls es fehlt (#333, DB-Standard E2) – einmal je Verbindung
        // Verbindungen, die schon vor diesem Punkt aufgebaut wurden (z. B. durch einen anderen Provider), ebenso
        Event::listen(function (ConnectionEstablished $event): void {
            PostgresSchema::ensureFor($event->connection);
        });
        foreach (DB::getConnections() as $connection) {
            PostgresSchema::ensureFor($connection);
        }

        // Anmeldung mit Microsoft (#45): Provider von SocialiteProviders bei Socialite anmelden
        Event::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('microsoft', MicrosoftProvider::class);
        });

        // Mail-Protokoll (#463): Zuhörer meldet eduksx/core an (config/eduksx.php `mail_log`, #694)

        // Messwerte (#698): Anfragen und Anmeldungen zählt eduksx/core, eigene Bestandszahlen als Gauges
        self::registerMetrics();

        // Offene Einladungen in eine Organisation bei der Anmeldung melden (#148); annehmen nur aktiv
        Event::listen(function (Login $event): void {
            if (! $event->user instanceof User || ! app()->bound('session')) {
                return;
            }
            // Beitrittsanfrage über die Domain bestätigt (#462, P9 Auflage 43): einmal darauf hinweisen
            $domain = app(OrganizationService::class)->pendingDomainNotice($event->user);
            if ($domain !== null) {
                session()->flash('status', "Ihre Beitrittsanfrage wurde bestätigt: Sie sind jetzt Mitglied von «{$domain}». Austreten unter «Mein Konto → Meine Organisation».");

                return;
            }
            // Einladungen nimmt die Person selbst an, auch nach der Registrierung (P9 Auflage 44)
            $names = app(OrganizationService::class)->pendingInvitationNames($event->user);
            if ($names !== []) {
                session()->flash('status', 'Einladung in die Organisation «'.implode('», «', $names).'» – unter «Mein Konto → Meine Organisation» annehmen oder ablehnen.');
            }
        });

        // Abruflimit «api» (120/Min. je Token bzw. Adresse) kommt aus eduksx/core (#334).
        // Spam-Schutz (#739): Core ergänzt frame-src selbst, wenn Turnstile eingeschaltet ist (SpamGuard::frameSources)
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Passwörter (#585, KONZEPT-ANMELDUNG AN3): Vorgabe für neue Konten 15 Zeichen; je Konto PasswordPolicy::for()
        Password::defaults(fn (): Password => PasswordPolicy::for(null));
    }

    /**
     * Eigene Bestandszahlen für `GET /metrics` (#698); Core gibt sie als `eduksx_glossary_<name>` aus und zählt
     * Anfragen, Antwortzeiten, Anmeldungen und Warteschlange selbst. Nur Zahlen, keine Personendaten.
     */
    private static function registerMetrics(): void
    {
        Metrics::gauge('terms_published', 'Veröffentlichte Begriffe', fn (): int => DB::table('terms')->whereNotNull('published_revision_id')->whereNull('merged_into_id')->count());
        Metrics::gauge('proposals_open', 'Offene Vorschläge', fn (): int => DB::table('proposals')->whereIn('status', ['organization_review', 'submitted', 'query'])->count());
        Metrics::gauge('users_active', 'Aktive Konten', fn (): int => DB::table('users')->where('status', 'active')->count());
        Metrics::gauge('search_misses', 'Suchbegriffe ohne Treffer (90 Tage)', fn (): int => DB::table('search_misses')->count());
    }
}
