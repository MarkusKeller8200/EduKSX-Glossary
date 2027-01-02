<?php

namespace App\Access;

use App\Access\Schema2\AccessSwitchMail;
use App\Access\Schema2\Manifest;
use App\Access\Schema2\PreviousRoles;
use App\Access\Schema2\RolesBack;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentRoles;
use App\Http\Middleware\ConfirmWithIdent;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RequireAssignmentExpiry;
use App\Http\Middleware\RequireTwoFactor;
use App\Mail\AccessSwitchNotice;
use App\Models\User;
use App\Organizations\OrganizationService;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use EduKSX\Core\Access\AccessAdmin;
use EduKSX\Core\Access\AccessAudit;
use EduKSX\Core\Access\AccessGates;
use EduKSX\Core\Access\AccessManifest;
use EduKSX\Core\Access\AccessSession;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\ClaimEntry;
use EduKSX\Core\Access\CommandProof;
use EduKSX\Core\Access\LocalClaim;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Access\PlatformClaim;
use EduKSX\Core\Access\PlatformEntry;
use EduKSX\Core\Access\RoleClaim;
use EduKSX\Core\Access\RoleProposals;
use EduKSX\Core\Access\RoleTakeoverSource;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Http\Middleware\EnsureRecentTwoFactor;
use EduKSX\Core\Mail\MailLog;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Umschalten der Rechte auf das Rollenmodell aus eduksx/core (#682, docs/PLAN-RECHTE-MATRIX-2026-12.md Abschnitt 8).
 *
 * Einzige Stelle, die entscheidet, welches Modell gilt ({@see self::active()}):
 *
 * - Schalter `GLOSSARY_ACCESS_CORE` (`glossary.access_core`), ab Werk aus. Aus: Rollen und Rechte des Glossary wie
 *   bisher.
 * - Rückweg (Auflage 69): Beim ersten Start mit eingeschaltetem Schalter vermerkt das Glossary den Zeitpunkt in der
 *   Tabelle `settings` ({@see self::SINCE}). Ist er vermerkt, gilt das Modell des Core weiter, auch wenn der Schalter
 *   wieder aus ist, bis `glossary:rechte-zurueck --ausfuehren` die bisherigen Rollen aus den Zuweisungen des Core
 *   neu setzt (Kachel 19.12.2026, {@see RolesBack}); so kehren entzogene Rechte nicht zurück. Die Systemseite warnt dann
 *   ({@see self::checks()}). Erstes Einschalten und jeder spätere Wechsel des Schalters stehen im Sicherheitsprotokoll
 *   mit System als Akteur (Auflage 70).
 *
 * Eingeschaltet:
 *
 * - {@see self::apply()} setzt die Konfiguration des Core: Manifest nach Schema 2 ({@see Manifest::definition()}),
 *   lokaler Sperrstand, Zuordnung je Organisation, Betriebsrolle `operator`, Vergabe der Moderation mit `users.manage`
 *   (RO13), Seiten «Rechte» unter `/rechte` hinter Anmeldung, aktivem Konto, zweitem Faktor und frischer Bestätigung
 *   (Auflage 73).
 * - {@see self::boot()} meldet die Gates des Core an (`AccessGates::register`) mit dem lokalen Claim: Organisation aus
 *   der aktiven Mitgliedschaft, Zeitpunkt der letzten Bestätigung mit dem zweiten Faktor (Step-up), nicht der
 *   Anmeldung; ohne aktive Organisation keine Rechte der Organisation; Rechte der Plattform über den Claim der
 *   Plattform (Auflage 74).
 * - Mit den Rollen aus Ident ({@see IdentRoles}, #186) wählt der Core je Sitzung die Quelle: über Ident der Claim aus dem
 *   Token, sonst der lokale. Der zweite Faktor stammt dann von Ident.
 * - Die bisherigen Gates (`edit-terms`, `moderate` …) bleiben mit ihren Namen und zeigen über {@see self::allows()}
 *   auf die Rechte des Manifests ({@see Manifest::PERMISSIONS}). Grundrechte und Servicekonten prüft weiter das
 *   Glossary (S4).
 * - {@see self::permissionsOf()} liefert die Rechte, die ein Konto über wirksame Zuweisungen hat (Anzeige, Menüs,
 *   `User::permissions()`); ausgeübt wird ein Recht nur über das Gate mit frischer Bestätigung.
 */
final class CoreAccess
{
    /** Einstellung: Zeitpunkt (ISO 8601) des ersten Starts mit eingeschaltetem Schalter. */
    public const SINCE = 'access.core_since';

    /** Einstellung: zuletzt gesehener Stand des Schalters (für den Eintrag bei einem Wechsel, Auflage 70). */
    public const SWITCH = 'access.core_switch';

    /** Pfad der Seiten «Rechte» aus dem Core (S5). */
    public const ADMIN_PATH = 'rechte';

    private const SETTINGS_TABLE = 'settings';

    private static ?bool $remembered = null;

    /** Anwendung, für die boot() schon lief (je Instanz einmal, auch über Tests hinweg). */
    private static ?int $booted = null;

    /** Gilt das Rollenmodell des Core? Einzige Stelle der Entscheidung (Auflage 69). */
    public static function active(): bool
    {
        return self::requested() || self::remembered();
    }

    /** Ist der Schalter `GLOSSARY_ACCESS_CORE` gesetzt? */
    public static function requested(): bool
    {
        return config('glossary.access_core', false) === true;
    }

    /** Ist das Modell des Core eingeschaltet worden und noch nicht per glossary:rechte-zurueck zurückgenommen? */
    public static function remembered(): bool
    {
        if (self::$remembered !== null) {
            return self::$remembered;
        }
        try {
            $value = DB::table(self::SETTINGS_TABLE)->where('key', self::SINCE)->value('value');
        } catch (Throwable) {
            return false;   // vor der Migration (erster Start, Build ohne Datenbank): nichts vermerkt, nichts merken
        }

        return self::$remembered = is_string($value) && $value !== '';
    }

    /** Zwischenspeicher des Vermerks verwerfen (Tests, nach dem Vermerken). */
    public static function refresh(): void
    {
        self::$remembered = null;
    }

    /**
     * Konfiguration des Core für das Rollenmodell setzen. Im `register()` aufgerufen, damit der Core seine Routen und
     * den Zeitplan danach ausrichtet.
     */
    public static function apply(): void
    {
        config([
            'eduksx.access' => Manifest::definition(),
            'eduksx.access_state.enabled' => true,
            'eduksx.access_state.local' => true,
            'eduksx.access_mappings.enabled' => true,
            'eduksx.access_platform.operator_role' => Manifest::PLATFORM_OPERATOR_ROLE,
            'eduksx.access_platform.grant_ability' => Manifest::GRANT_ABILITY,
            'eduksx.access_admin.enabled' => true,
            'eduksx.access_admin.path' => self::ADMIN_PATH,
            // Auflage 73: Anmeldung, aktives Konto, zweiter Faktor eingerichtet und frisch bestätigt; Auflage 72
            'eduksx.access_admin.middleware' => ['web', 'auth', EnsureAccountActive::class, RequireTwoFactor::class,
                EnsureRecentTwoFactor::class, RequireAssignmentExpiry::class],
            // Bestätigung mit dem zweiten Faktor (Step-up) aus dem Core; nach Ablauf führt RequireTwoFactor dorthin
            'eduksx.step_up.routes' => true,
            'eduksx.step_up.middleware' => ['web', 'auth', EnsureAccountActive::class, ConfirmWithIdent::class],
            'eduksx.step_up.home' => '/admin',
        ]);
    }

    /**
     * Empfänger im Mail-Protokoll (Core #390): Der Core fragt sein Gate bei jedem Aufruf der Systemseite. Wer das Recht nicht hat, erhält die
     * Antwort ohne Eintrag, sonst stünde jedes Mal eine Abweisung im Protokoll (P47 Auflage 251). Freigeben kann nur das Gate des Core.
     */
    private static function quietRecipients(): void
    {
        $decide = Gate::abilities()[MailLog::RECIPIENTS] ?? null;
        if ($decide instanceof Closure) {
            Gate::define(MailLog::RECIPIENTS, fn (mixed $user): bool => AccessGates::shows(MailLog::RECIPIENTS) && $decide($user) === true);
        }
    }

    /**
     * Gates, Protokoll, Kontext der Seiten «Rechte» und Quelle der Übernahme anmelden (im `boot()`). Danach vermerkt
     * das Glossary den Stand des Schalters ({@see self::remember()}).
     */
    public static function boot(): void
    {
        if (self::$booted !== spl_object_id(app())) {
            self::$booted = spl_object_id(app());
            // jede Entscheidung über ein Recht der Plattform steht im Sicherheitsprotokoll (R43); ohne Protokoll verweigert der Core
            AccessAudit::toSecurityLog();
            AccessGates::register(fn (mixed $user): ?RoleClaim => self::claimOf($user), fn (mixed $user): ?PlatformClaim => self::platformClaimOf($user));
            self::quietRecipients();
            AccessAdmin::using(function (Request $request): ?array {
                $user = $request->user();
                if (! $user instanceof User || ! $user->isActive()) {
                    return null;
                }

                // Organisations-Admins sehen nur die eigene Organisation (Auflage 73): die aktive Mitgliedschaft
                return ['organization' => self::organizationOf($user), 'account' => (string) $user->id];
            });
            // Übernahme nur bei eingeschaltetem Modell (S6); die Ausgabe des Befehls nennt nur Anzahlen (Auflage 15)
            app()->bind(RoleTakeoverSource::class, PreviousRoles::class);
        }
        if (app()->runningInConsole()) {
            try {
                // Zuordnung der bisherigen Rollen aus der Datenbank (U1); nur für den Befehl der Übernahme nötig
                if (Schema::hasTable('roles')) {
                    config(['eduksx.access_takeover.map' => PreviousRoles::map()]);
                }
            } catch (Throwable) {
                // vor der Migration: keine Zuordnung, der Befehl meldet das selbst
            }
        }
        self::remember();
    }

    /**
     * Stand des Schalters vermerken (Auflagen 69, 70): beim ersten Einschalten den Zeitpunkt, bei jedem Wechsel einen
     * Eintrag im Sicherheitsprotokoll mit System als Akteur. Ohne Tabelle (vor der Migration) geschieht nichts.
     */
    public static function remember(): void
    {
        try {
            if (! Schema::hasTable(self::SETTINGS_TABLE) || ! SecurityLog::installed()) {
                return;
            }
            $requested = self::requested();
            $since = DB::table(self::SETTINGS_TABLE)->where('key', self::SINCE)->value('value');
            $seen = DB::table(self::SETTINGS_TABLE)->where('key', self::SWITCH)->value('value');
            $seen = is_string($seen) ? json_decode($seen, true) : null;
            if ((! is_string($since) || $since === '') && ! $requested) {
                return;   // nie eingeschaltet: nichts zu vermerken
            }
            if (! is_string($since) || $since === '') {
                self::store(self::SINCE, CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z'));
                self::store(self::SWITCH, true);
                self::refresh();
                SecurityEvents::record(null, null, 'access.core_enabled', ['an' => true], 'ok', 'automatisch');
                AccessSwitchMail::send(AccessSwitchNotice::ENABLED);   // Auflage 70
                Log::warning('Rechte: Rollenmodell aus eduksx/core eingeschaltet (docs/ROLLEN-RECHTE.md «Umschalten»)');

                return;
            }
            if ($seen !== $requested) {
                self::store(self::SWITCH, $requested);
                // ausgeschaltet bleibt das Modell des Core wirksam bis glossary:rechte-zurueck; der Wechsel steht im Protokoll
                SecurityEvents::record(null, null, 'access.core_switch_changed', ['an' => $requested, 'anlass' => $requested ? 'eingeschaltet' : 'ausgeschaltet, Rollenmodell des Core gilt weiter'], 'ok', 'automatisch');
                AccessSwitchMail::send($requested ? AccessSwitchNotice::SWITCHED_ON : AccessSwitchNotice::SWITCHED_OFF);   // Auflage 70
                Log::warning($requested ? 'Rechte: Schalter GLOSSARY_ACCESS_CORE wieder eingeschaltet'
                    : 'Rechte: Schalter GLOSSARY_ACCESS_CORE ausgeschaltet; das Rollenmodell des Core gilt bis glossary:rechte-zurueck weiter');
            }
        } catch (Throwable $e) {
            Log::warning('Rechte: Stand des Schalters nicht vermerkt', ['exception' => $e::class]);
        }
    }

    /**
     * Bisheriges Recht über das Rollenmodell des Core prüfen (Adapter-Gate, S3). Grundrechte prüft weiter das Glossary
     * (S4); die Rechte 13 und 14 hat nur die Betriebsrolle ({@see Manifest::OPERATOR_PERMISSIONS}).
     */
    public static function allows(User $user, string $permission): bool
    {
        if (! $user->isActive()) {
            return false;
        }
        if (Permission::isBasic($permission)) {
            return $user->hasPermission($permission);
        }
        if (! self::hasFactor($user)) {
            return false;
        }
        $abilities = self::abilitiesOf($permission);
        // Auflage 83: nur das Recht über das Gate prüfen, das das Konto überhaupt hat (keine falschen Ablehnungen im Protokoll)
        if (count($abilities) > 1 && ! in_array($permission, self::permissionsOf($user), true)) {
            return false;
        }
        foreach ($abilities as $ability) {
            if (Gate::has($ability) && Gate::forUser($user)->allows($ability)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zeigt die Seite der angemeldeten Person einen Knopf oder ein Feld? Wie {@see self::allows()}, aber ohne Eintrag im
     * Sicherheitsprotokoll (Core E107, #804). Gibt nie etwas frei: Die Aktion und das Laden von Daten prüfen immer das Gate.
     */
    public static function shows(string $permission): bool
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $user->isActive()) {
            return false;
        }
        if (! self::active() || Permission::isBasic($permission)) {
            return Gate::allows($permission);   // ohne Rollenmodell des Core schreibt das Gate nichts ins Protokoll
        }

        return self::hasFactor($user) && array_any(self::abilitiesOf($permission), fn (string $ability): bool => AccessGates::shows($ability));
    }

    /** @return list<string> Rechte des Manifests hinter einem bisherigen Recht */
    private static function abilitiesOf(string $permission): array
    {
        return in_array($permission, Manifest::OPERATOR_PERMISSIONS, true) ? [Manifest::OPERATOR_ABILITY] : (Manifest::PERMISSIONS[$permission] ?? []);
    }

    /**
     * Kann das Konto Rollen und Rechte haben? Ein Notfallkonto nie, auch wenn ihm jemand unter «Rechte» eine Rolle zuweist: Seine Rolle legt erst #202
     * fest, nur auf dem Server (#893, P48 Auflage 264). Der Core schützt es erst, wenn EduKSX-Ident angeschlossen ist.
     */
    private static function mayHold(User $user): bool
    {
        return $user->isActive() && ! $user->isEmergency();
    }

    /**
     * Rechte (bisherige Schlüssel ohne Grundrechte), die das Konto über wirksame Zuweisungen hat: Plattformrollen und
     * Rollen der aktiven Organisation. Ohne Prüfung des Step-up und ohne Eintrag im Protokoll: nur für Anzeige und
     * Regeln, nie als Ersatz für das Gate.
     *
     * @return list<string>
     */
    public static function permissionsOf(User $user): array
    {
        if (! self::mayHold($user)) {
            return [];
        }

        return IdentRoles::session($user) ? self::permissionsFromIdent() : self::localPermissionsOf($user);
    }

    /**
     * Rechte aus den lokalen Zuweisungen, unabhängig von der laufenden Sitzung: für Schutzregeln, die fragen, wer das
     * Glossary ohne Ident verwalten kann.
     *
     * @return list<string>
     */
    public static function localPermissionsOf(User $user): array
    {
        if (! self::mayHold($user)) {
            return [];
        }
        $abilities = [];
        /** @var array<string, list<string>> $manifestRoles */
        $manifestRoles = (array) config('eduksx.access.roles', Manifest::ROLES);
        foreach (array_keys(self::localRolesOf($user)) as $role) {
            array_push($abilities, ...($manifestRoles[$role] ?? []));
        }
        $out = [];
        foreach (Manifest::PERMISSIONS as $permission => $mapped) {
            if (in_array($permission, Manifest::OPERATOR_PERMISSIONS, true)) {
                $mapped = [Manifest::OPERATOR_ABILITY];
            }
            if (array_intersect($mapped, $abilities) !== []) {
                $out[] = $permission;
            }
        }

        return $out;
    }

    /**
     * Wirksame Rollen der laufenden Sitzung mit ihrem Ablauf (exklusiv, null = unbefristet), nur für die Anzeige (#838).
     * Über Ident nur Rollen, deren Rechte alle gelten: Sperren und Freigaben sind so berücksichtigt.
     *
     * @return array<string, DateTimeInterface|null>
     */
    public static function rolesInEffect(User $user): array
    {
        if (! self::mayHold($user)) {
            return [];
        }
        if (! IdentRoles::session($user)) {
            return self::localRolesOf($user);
        }
        /** @var array<string, list<string>> $manifestRoles */
        $manifestRoles = (array) config('eduksx.access.roles', Manifest::ROLES);
        $shown = [];
        $out = [];
        foreach (self::entriesInToken() as $entry) {
            $abilities = $manifestRoles[$entry->role] ?? [];
            foreach ($abilities as $ability) {
                $shown[$ability] ??= AccessGates::shows($ability);
            }
            $access = $entry->role === config('eduksx.access.access_role');   // Zugangsrolle: ohne Rechte, sie begründet das Konto (GR9)
            if (($abilities !== [] || $access) && ! in_array(false, array_intersect_key($shown, array_flip($abilities)), true)) {
                $out = self::latest($out, $entry->role, $entry->validUntil);
            }
        }

        return $out;
    }

    /**
     * Hinweis in der Benutzerverwaltung, wo Rechte vergeben werden (S5): `pfad` nennt die erste Seite «Rechte», die das
     * angemeldete Konto öffnen kann, null ohne eine solche. `/rechte` selbst gilt für die Rollen einer Organisation und führt
     * sonst auf die erste erlaubte Seite (Core #507), der Plattformbetrieb arbeitet unter `/rechte/plattform`. Null: Das Rollenmodell ist aus.
     *
     * @return array{pfad: string|null, ident: bool}|null
     */
    public static function rightsNotice(): ?array
    {
        if (! self::active()) {
            return null;
        }
        $pages = AccessAdmin::navigation(request());
        $path = match (true) {
            $pages['platform'] => '/'.self::ADMIN_PATH.'/plattform',
            $pages['index'] => '/'.self::ADMIN_PATH,
            $pages['assignments'] => '/'.self::ADMIN_PATH.'/zuweisungen',
            default => null,
        };

        return ['pfad' => $path, 'ident' => IdentRoles::enabled()];
    }

    /** @return array<string, DateTimeInterface|null> wirksame lokale Rollen mit ihrem Ablauf */
    private static function localRolesOf(User $user): array
    {
        $out = [];
        try {
            foreach (PlatformAssignments::effective((string) $user->id) as $entry) {
                if ($entry['actor'] === Assignment::PERSON) {
                    $out = self::latest($out, $entry['role'], $entry['fixed'] ? null : $entry['valid_until']);
                }
            }
            $organization = self::organizationOf($user);
            if ($organization !== null) {
                foreach (LocalClaim::forAccount($organization, (string) $user->id)->entriesAt(CarbonImmutable::now('UTC')) as $entry) {
                    $out = self::latest($out, $entry->role, $entry->validUntil);
                }
            }
        } catch (Throwable) {
            return [];   // im Zweifel keine Rechte (R34)
        }

        return $out;
    }

    /**
     * Rolle aufnehmen; bei mehreren Zuweisungen zählt der späteste Ablauf.
     *
     * @param  array<string, DateTimeInterface|null>  $roles
     * @return array<string, DateTimeInterface|null>
     */
    private static function latest(array $roles, string $role, ?DateTimeInterface $until): array
    {
        if (! array_key_exists($role, $roles) || ($roles[$role] !== null && ($until === null || $until > $roles[$role]))) {
            $roles[$role] = $until;
        }

        return $roles;
    }

    /**
     * Rechte der laufenden Sitzung über Ident, nur für die Anzeige (ohne Eintrag im Protokoll).
     *
     * @return list<string>
     */
    private static function permissionsFromIdent(): array
    {
        // nur prüfen, was eine Rolle im Token überhaupt enthält: Jede Prüfung liest den Sperrstand
        $granted = self::abilitiesInToken();
        $out = [];
        foreach ($granted === [] ? [] : Manifest::PERMISSIONS as $permission => $abilities) {
            $abilities = in_array($permission, Manifest::OPERATOR_PERMISSIONS, true) ? [Manifest::OPERATOR_ABILITY] : $abilities;
            foreach ($abilities as $ability) {
                if (in_array($ability, $granted, true) && AccessGates::shows($ability)) {
                    $out[] = $permission;
                    break;
                }
            }
        }

        return $out;
    }

    /** @return list<string> Rechte aus den Rollen im Token, vor jeder Prüfung */
    private static function abilitiesInToken(): array
    {
        /** @var array<string, list<string>> $roles */
        $roles = (array) config('eduksx.access.roles', Manifest::ROLES);
        $out = [];
        foreach (self::entriesInToken() as $entry) {
            array_push($out, ...($roles[$entry->role] ?? []));
        }

        return array_values(array_unique($out));
    }

    /** @return list<ClaimEntry|PlatformEntry> gültige Einträge im Token, vor jeder Prüfung */
    private static function entriesInToken(): array
    {
        $out = [];
        foreach ([AccessGates::ROLE_CLAIM, AccessGates::PLATFORM_CLAIM] as $key) {
            $claim = request()->attributes->get($key);
            if ($claim instanceof RoleClaim || $claim instanceof PlatformClaim) {
                array_push($out, ...$claim->entriesAt(CarbonImmutable::now('UTC')));
            }
        }

        return $out;
    }

    /** Zweiter Faktor vorhanden: in einer Sitzung über Ident der dort belegte, sonst der eigene. */
    public static function hasFactor(User $user): bool
    {
        return IdentRoles::session($user) ? IdentRoles::factorProven() : $user->hasTwoFactor();
    }

    /** Hat das Konto wirksam die Betriebsrolle der Plattform (ersetzt «Developer»)? */
    public static function isOperator(User $user): bool
    {
        if (! self::mayHold($user)) {
            return false;
        }
        if (IdentRoles::session($user)) {
            return AccessGates::shows(Manifest::OPERATOR_ABILITY);
        }

        return self::isLocalOperator($user);
    }

    /** Betriebsrolle aus den lokalen Zuweisungen, unabhängig von der laufenden Sitzung. */
    public static function isLocalOperator(User $user): bool
    {
        if (! self::mayHold($user)) {   // auch als «anderes Konto des Betriebs» zählt ein Notfallkonto nie
            return false;
        }
        try {
            return PlatformAssignments::isOperator((string) $user->id);
        } catch (Throwable) {
            return false;
        }
    }

    /** Organisation des Kontos für den Claim: nur die aktive Mitgliedschaft eines aktiven Kontos (Auflage 74). */
    public static function organizationOf(User $user): ?string
    {
        $organization = app(OrganizationService::class)->activeOrganizationOf($user);

        return $organization !== null ? strtolower((string) $organization->id) : null;
    }

    /**
     * Zeitpunkt der letzten Bestätigung mit dem zweiten Faktor in der Sitzung des angemeldeten Kontos (Step-up; die
     * Anmeldung mit zweitem Faktor zählt als erste Bestätigung). Für andere Konten nie (Auflage 74).
     */
    public static function secondFactorAt(User $user): ?int
    {
        if (! app()->bound('session') || auth()->id() !== $user->id) {
            return null;
        }
        $at = app('session')->get(StepUp::SESSION);

        return is_int($at) && $at > 0 ? $at : null;
    }

    /** Claim der Organisation; ohne aktive Organisation keiner (Auflage 74). */
    public static function claimOf(mixed $user): ?RoleClaim
    {
        if (! $user instanceof User || ! self::mayHold($user)) {
            return null;
        }
        $organization = app(OrganizationService::class)->activeOrganizationOf($user);
        if ($organization === null) {
            return null;
        }
        // Ident nennt die Organisation mit der Kennung der Plattform; im Glossary eine andere gewählt: keine Rollen
        $id = strtolower(IdentRoles::session($user) ? (string) $organization->platform_id : (string) $organization->id);
        try {
            return $id === '' ? null : AccessSession::roleClaim(request(), $id, (string) $user->id, self::secondFactorAt($user));
        } catch (Throwable) {
            return null;
        }
    }

    /** Claim der Plattform über den lokalen Baustein (`platformClaimOf`, Auflage 74). */
    public static function platformClaimOf(mixed $user): ?PlatformClaim
    {
        if (! $user instanceof User || ! self::mayHold($user)) {
            return null;
        }
        try {
            return AccessSession::platformClaim(request(), (string) $user->id, self::secondFactorAt($user));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Zur Bestätigung mit dem zweiten Faktor führen, wenn ein Recht nur wegen einer abgelaufenen Bestätigung fehlt
     * (Seiten mit Inertia: über `Inertia::location`). Null: nicht zuständig.
     */
    public static function stepUpResponse(Request $request): ?Response
    {
        $user = $request->user();
        $ident = $user instanceof User && IdentRoles::session($user);
        if (! self::active() || ! $user instanceof User || (! $ident && ! $user->hasTwoFactor()) || ! $request->hasSession()
            || StepUp::isFresh($request) || self::permissionsOf($user) === [] || $request->expectsJson() && ! $request->header('X-Inertia')) {
            return null;
        }
        if (! Route::has('eduksx.step-up') || ($ident && ! IdentRoles::canConfirm($request))) {
            return null;
        }
        $request->session()->put('url.intended', $request->isMethod('GET') ? $request->fullUrl() : url()->previous());
        $target = $ident ? route('eduksx.federation.step-up', ['provider' => IdentLogin::PROVIDER]) : route('eduksx.step-up');

        return $request->header('X-Inertia') ? Inertia::location($target) : redirect()->to($target);
    }

    /**
     * Zuweisungen, Plattformrollen und Vorschläge eines gelöschten Kontos entfernen, unabhängig vom Schalter
     * (Auflage 71). Sperren des Kontos im lokalen Sperrstand gehen mit.
     */
    public static function forgetAccount(string $accountId): void
    {
        // Auflage 81: auch Notfallzugriffe und Anträge auf das Protokoll, dazu Vermerke und offene Befehle zu diesem Konto (#961)
        foreach (['access_assignments' => 'subject', PlatformAssignments::TABLE => 'subject', RoleProposals::TABLE => 'subject',
            'access_emergency_grants' => 'subject', 'access_platform_audit_requests' => 'account', 'access_closed_audit_requests' => 'account',
            'access_platform_cutover_marks' => 'account_id', CommandProof::TABLE => 'account'] as $table => $column) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where($column, $accountId)->delete();
            }
        }
        if (Schema::hasTable('access_state_entries')) {
            DB::table('access_state_entries')->where('kind', AccessState::ACCOUNT)->where('entry_id', $accountId)->delete();
        }
    }

    /**
     * Prüfungen für die Systemseite (Rückweg, Auflage 69; lokaler Betrieb in Produktion, E59).
     *
     * @return list<array{pruefung: string, status: 'ok'|'warnung'|'fehler', hinweis: string}>
     */
    public static function checks(): array
    {
        if (! self::active()) {
            return [['pruefung' => 'Rollenmodell', 'status' => 'ok', 'hinweis' => 'Rollen und Rechte des Glossary (Schalter GLOSSARY_ACCESS_CORE aus)']];
        }
        $out = [];
        if (! self::requested()) {
            $out[] = ['pruefung' => 'Rollenmodell', 'status' => 'warnung', 'hinweis' => 'GLOSSARY_ACCESS_CORE ist aus, das Rollenmodell aus Core gilt aber weiter bis zum Rückweg: php artisan glossary:rechte-zurueck (Vorschau), dann mit --ausfuehren.'];
        } else {
            $out[] = ['pruefung' => 'Rollenmodell', 'status' => 'ok', 'hinweis' => 'Rollenmodell aus Core; Rechte unter /'.self::ADMIN_PATH];
        }
        $operations = trim((string) config('glossary.operations_email', ''));
        if ($operations === '') {
            $out[] = ['pruefung' => 'Meldung an den Plattformbetrieb', 'status' => 'warnung', 'hinweis' => 'GLOSSARY_BETRIEB_EMAIL setzen: Mails zum Umschalten gehen sonst nur an Konten mit Betriebsrolle (Auflage 70).'];
        } elseif (filter_var($operations, FILTER_VALIDATE_EMAIL) === false) {
            $out[] = ['pruefung' => 'Meldung an den Plattformbetrieb', 'status' => 'warnung', 'hinweis' => 'GLOSSARY_BETRIEB_EMAIL ist keine gültige Adresse; Mails zum Umschalten gehen nur an Konten mit Betriebsrolle (Auflage 70).'];
        }
        $problems = AccessManifest::problems((array) config('eduksx.access', []));
        if ($problems !== []) {
            $out[] = ['pruefung' => 'Berechtigungsmanifest', 'status' => 'fehler', 'hinweis' => implode(' | ', $problems)];
        }
        if (AccessState::localUnconfirmed()) {
            $out[] = ['pruefung' => 'Lokaler Betrieb der Rechte', 'status' => 'fehler', 'hinweis' => 'In Produktion EDUKSX_ACCESS_STATE_LOCAL_PRODUCTION=true setzen, sonst verweigert der Core alle Rechte (E59).'];
        }
        try {
            if (PlatformAssignments::operatorRole() !== null && ! DB::table(PlatformAssignments::TABLE)->where('role', Manifest::PLATFORM_OPERATOR_ROLE)->where('state', PlatformAssignments::ACTIVE)->exists()) {
                $out[] = ['pruefung' => 'Plattformbetrieb', 'status' => 'warnung', 'hinweis' => 'Noch keine Betriebsrolle: php artisan eduksx:plattformbetrieb <Konto-ID> --auftrag=<Nummer> (zwei Personen).'];
            }
        } catch (Throwable) {
            // ohne Tabelle: die Migrationen fehlen, das meldet die Prüfung der Datenbank
        }

        return $out;
    }

    /** Wert in der Tabelle `settings` (JSON wie die Einstellungen des Core), ohne Definition: nur für den Vermerk. */
    private static function store(string $key, mixed $value): void
    {
        DB::table(self::SETTINGS_TABLE)->updateOrInsert(['key' => $key], ['value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
    }
}
