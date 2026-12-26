<?php

namespace App\Access\Service;

use App\Access\AccessDenied;
use App\Access\CoreAccess;
use App\Models\Organization;
use App\Models\ServiceAccount;
use App\Models\ServiceAccountAudit;
use App\Models\ServiceAccountToken;
use App\Models\User;
use App\Organizations\OrganizationService;
use Closure;
use EduKSX\Core\Service\ServiceAccountDenied;
use EduKSX\Core\Service\ServiceAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Einzige Stelle, die Servicekonten und Token ändert und Token prüft (#47, KONZEPT-BENUTZER 2.2, DEC-017).
 *
 * - Anlegen ab Recht «service-tokens» (Organisations-Admin, Admin); verantwortlich ist die anlegende Person.
 * - Verwalten: die verantwortliche Person, mit «manage-users» alle Servicekonten.
 * - Scopes nur innerhalb der eigenen Rechte (z. B. «propose» nur, wer selbst Vorschläge einreichen darf).
 * - Scope «read-org» (#148): nur Organisations-Admins; das Servicekonto gehört dann der Organisation und liest die
 *   Begriffe in deren Darstellung. Alle Organisations-Admins dieser Organisation verwalten es.
 * - Token: 40 zufällige Zeichen mit Präfix «gls_», nur einmal angezeigt, gespeichert als SHA-256-Hash, höchstens
 *   ein Jahr gültig, einzeln widerrufbar. Kein Login, keine Sitzung.
 *
 * Jede Änderung und jeder abgewiesene Zugriff mit bekanntem Token landet im Protokoll.
 *
 * Seit #697 erledigt das `EduKSX\Core\Service\ServiceAccounts` (Core #291): Diese Klasse liefert die Liste und die
 * Regeln des Glossary (Scopes, Rechte je Scope, Organisations-Sicht) und setzt Abweisungen in `AccessDenied` um.
 * Konfiguration unter `eduksx.service_accounts` (config/eduksx.php), Gates `service-accounts.*` siehe register().
 */
final class ServiceAccountManager
{
    /**
     * Scopes → Bezeichnung, nach API-Standard `<modul>:<ressource>.<aktion>` (C2, #323). Schreibende Endpunkte prüfen
     * den Scope zusätzlich zur Geschäftslogik.
     */
    public const SCOPES = [
        'glossary:proposals.write' => 'Vorschläge einreichen und zurückziehen (landen in der Moderation, nie direkt öffentlich)',
        'glossary:proposals.read' => 'Eigene Vorschläge und ihren Stand lesen',
        'glossary:terms.read' => 'Begriffe in der Darstellung der eigenen Organisation lesen (nur Organisations-Admins)',
        // MCP Phase 2 (#491): Arbeitsstand inkl. Entwürfen lesen, z. B. damit eine KI Einträge vervollständigt
        'glossary:term-drafts.read' => 'Arbeitsstand aller Begriffe lesen, auch Entwürfe und interne Notiz (für KI-Recherche über MCP)',
        // KI-Recherche Variante B (#605): Kandidaten über MCP auflisten
        'glossary:candidates.read' => 'Kandidaten (fehlende Begriffe) mit Fundstellen auflisten (für KI-Recherche über MCP)',
        // Entwicklungs-Sync (#478, DEC-041 4a): nur zwischen den eigenen Umgebungen dev, test und prod
        'glossary:sync.read' => 'Entwicklungs-Sync: Stand vergleichen, Datensätze lesen und anonymisierten Dump holen (ohne Konten)',
        'glossary:sync.write' => 'Entwicklungs-Sync: Begriffe und Listen anlegen und nachführen (als Entwurf)',
        'glossary:sync.admin' => 'Entwicklungs-Sync: Begriffe veröffentlichen, wenn sie auf der Quelle veröffentlicht sind',
    ];

    /**
     * Alte Namen → neue; gespeicherte alte Namen gelten weiter. Bis 0.13 «propose» und «read-org» (#323), bis 0.22
     * «glossary:proposals.create» (Aktion nicht nach Standard C2, #702), «glossary:terms.drafts» und
     * «glossary:sync.publish» (#725); diese drei als Alias bis 1.0. Die Auflösung ist transitiv.
     */
    public const LEGACY_SCOPES = [
        'propose' => ['glossary:proposals.create', 'glossary:proposals.read'],
        'read-org' => ['glossary:terms.read'],
        'glossary:proposals.create' => ['glossary:proposals.write'],
        'glossary:terms.drafts' => ['glossary:term-drafts.read'],
        'glossary:sync.publish' => ['glossary:sync.admin'],
    ];

    /** Neue Namen → bisherige, die bis 1.0 mitgespeichert werden (Rücksprung auf die Vorversion, U18; #702, #725). */
    public const STORED_ALIASES = [
        'glossary:proposals.write' => 'glossary:proposals.create',
        'glossary:term-drafts.read' => 'glossary:terms.drafts',
        'glossary:sync.admin' => 'glossary:sync.publish',
    ];

    /** Recht der handelnden Person, das ein Scope voraussetzt (null: Organisations-Admin, ORG_SCOPE). */
    public const SCOPE_PERMISSIONS = [
        'glossary:proposals.write' => 'propose',
        'glossary:proposals.read' => 'propose',
        'glossary:terms.read' => null,
        'glossary:term-drafts.read' => 'edit-terms',
        'glossary:candidates.read' => 'edit-terms',
        'glossary:sync.read' => 'system',
        'glossary:sync.write' => 'edit-terms',
        'glossary:sync.admin' => 'publish',
    ];

    /** Scope der Organisations-Sicht (#148): Die Organisation kommt aus dem Servicekonto. */
    public const ORG_SCOPE = 'glossary:terms.read';

    /** Token-Präfix nach API-Standard C1 (`<modul>_sa_`); Tokens mit `gls_` gelten bis zu ihrem Ablauf. */
    public const PREFIX = 'glossary_sa_';

    public const LEGACY_PREFIX = 'gls_';

    public const MAX_DAYS = ServiceAccounts::MAX_DAYS;

    public function __construct(
        private readonly OrganizationService $organizations,
        private readonly ServiceAccounts $core,
    ) {}

    /**
     * Gates für die Regeln von Core anmelden (#697). Sie prüfen wie bisher die Rechte aus den Rollen (ohne zweiten
     * Faktor), bis die Rechte-Matrix aus Core kommt (#682).
     */
    public static function register(): void
    {
        // Rollenmodell aus Core (#682): über die Gates des Core (Zuweisung und frische Bestätigung), sonst wie bisher
        Gate::define('service-accounts.create', fn (User $user): bool => CoreAccess::active() ? CoreAccess::allows($user, 'service-tokens') : $user->hasPermission('service-tokens'));
        Gate::define('service-accounts.manage-all', fn (User $user): bool => CoreAccess::active() ? CoreAccess::allows($user, 'manage-users') : $user->hasPermission('manage-users'));
        foreach (array_unique(array_filter(self::SCOPE_PERMISSIONS)) as $permission) {
            Gate::define('service-accounts.scope.'.$permission, fn (User $user): bool => $user->hasPermission($permission));
        }
        Gate::define('service-accounts.scope.organization', fn (User $user): bool => app(self::class)->adminOrganization($user) !== null);
        ServiceAccounts::manageUsing(fn (User $user, ServiceAccount $account): bool => $account->organization_id !== null
            && $account->organization_id === app(self::class)->adminOrganization($user));
    }

    /**
     * Konfiguration für Core (config/eduksx.php `service_accounts`).
     *
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        $abilities = [];
        foreach (self::SCOPE_PERMISSIONS as $scope => $permission) {
            $abilities[$scope] = ['service-accounts.scope.'.($permission ?? 'organization')];
        }

        return [
            'scopes' => self::SCOPES,
            'scope_abilities' => $abilities,
            'ability' => 'service-accounts.create',
            'manage_all_ability' => 'service-accounts.manage-all',
            'legacy_prefixes' => [self::LEGACY_PREFIX],
            'legacy_scopes' => self::LEGACY_SCOPES,
            'stored_aliases' => self::STORED_ALIASES,
            'models' => ['account' => ServiceAccount::class, 'token' => ServiceAccountToken::class, 'audit' => ServiceAccountAudit::class],
        ];
    }

    /**
     * Scopes inklusive der neuen Namen für gespeicherte alte (transitiv).
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public static function expand(array $scopes): array
    {
        return ServiceAccounts::expand($scopes);
    }

    /**
     * Für die Anzeige: nur die heutigen Namen.
     *
     * @param  list<string>  $scopes
     * @return list<string>
     */
    public static function current(array $scopes): array
    {
        return ServiceAccounts::current($scopes);
    }

    /**
     * Servicekonten, die $user sehen und verwalten darf.
     *
     * @return Builder<ServiceAccount>
     */
    public function visibleFor(User $user): Builder
    {
        /** @var Builder<ServiceAccount> */
        return $this->core->visibleFor($user);
    }

    public function canManage(User $user, ServiceAccount $account): bool
    {
        return $this->core->canManage($user, $account);
    }

    /** ID der Organisation, die $user als aktiver Organisations-Admin verwaltet. */
    public function adminOrganization(User $user): ?string
    {
        $member = $this->organizations->membershipOf($user);

        return $member !== null && $this->organizations->mayManage($user, $member->organization) ? $member->organization_id : null;
    }

    /**
     * Mit dem Organisations-Scope gehört das Konto der Organisation der anlegenden Person (#148). Ohne Organisation weist
     * schon das Glossary ab, nicht erst das Gate `service-accounts.scope.organization`: So entsteht nie ein Konto mit dem
     * Scope, aber ohne Organisation, auch wenn ein Gate später für alle offen wäre (Auflage privacy-reviewer, #697).
     *
     * @param  list<string>  $scopes
     */
    public function create(User $actor, string $name, string $purpose, array $scopes): ServiceAccount
    {
        $organization = null;
        if (in_array(self::ORG_SCOPE, self::expand($scopes), true)) {
            $organization = $this->adminOrganization($actor);
            if ($organization === null) {
                $this->deny($actor, null, 'service.created', 'Scope «'.self::ORG_SCOPE.'» nur für Organisations-Admins einer Organisation.', ['name' => $name, 'scopes' => self::current($scopes)]);
            }
        }

        /** @var ServiceAccount */
        return $this->denied(fn () => $this->core->create($actor, $name, $purpose, $scopes, $organization));
    }

    /**
     * Neues Token; der Klartext wird nur hier zurückgegeben.
     *
     * @return array{token: ServiceAccountToken, plain: string}
     */
    public function createToken(User $actor, ServiceAccount $account, string $name, int $days): array
    {
        /** @var array{token: ServiceAccountToken, plain: string} */
        return $this->denied(fn () => $this->core->createToken($actor, $account, $name, $days));
    }

    public function revokeToken(User $actor, ServiceAccountToken $token): void
    {
        $this->denied(fn () => $this->core->revokeToken($actor, $token));
    }

    /**
     * Scopes eines bestehenden Kontos ändern (#554): Token bleiben gültig und erhalten die neuen Rechte. Gleiche Regeln
     * wie beim Anlegen; der Organisations-Scope nur bei Konten einer Organisation.
     *
     * @param  list<string>  $scopes
     */
    public function updateScopes(User $actor, ServiceAccount $account, array $scopes): void
    {
        $old = self::current($account->scopes);
        if (in_array(self::ORG_SCOPE, self::expand($scopes), true) && $account->organization_id === null && ! in_array(self::ORG_SCOPE, $old, true)) {
            $this->deny($actor, $account, 'service.scopes', 'Scope «'.self::ORG_SCOPE.'» nur für Servicekonten einer Organisation.', ['old' => $old, 'new' => self::current($scopes)]);
        }
        $this->denied(fn () => $this->core->updateScopes($actor, $account, $scopes));
    }

    public function setStatus(User $actor, ServiceAccount $account, bool $active): void
    {
        $this->denied(fn () => $this->core->setStatus($actor, $account, $active));
    }

    /**
     * Token aus dem Header «Authorization: Bearer …» prüfen. Gibt das Token nur zurück, wenn es gültig ist, das Konto
     * aktiv ist und (falls angegeben) den Scope hat; sonst null (ein bekanntes, aber ungültiges Token wird protokolliert).
     */
    public function authenticate(?string $plain, ?string $scope = null): ?ServiceAccountToken
    {
        $token = $this->core->authenticate($plain, $scope);

        return $token instanceof ServiceAccountToken ? $token : null;
    }

    /**
     * Gehört das Servicekonto des Tokens zu einer durch die Plattform gesperrten Organisation (RO14 SG6, P9 Auflage
     * 48)? Dann weisen API und MCP das Token ab; die Abweisung steht im Protokoll der Servicekonten.
     */
    public function rejectIfOrganizationLocked(ServiceAccountToken $token): bool
    {
        $organizationId = $token->account->organization_id ?? null;
        if ($organizationId === null) {
            return false;
        }
        $locked = Organization::withTrashed()->whereKey($organizationId)->whereNotNull('locked_at')->exists();
        if ($locked) {
            $this->logUse($token, 'token.used', ['reason' => 'organization_locked'], 'denied');
        }

        return $locked;
    }

    /** Gültiges Token, dem nur der Scope fehlt (#613)? Ohne Protokoll und ohne «zuletzt genutzt». */
    public function lacksScope(?string $plain, string $scope): bool
    {
        return $this->core->lacksScope($plain, $scope);
    }

    /**
     * Nutzung eines Tokens protokollieren (z. B. Entwicklungs-Sync, #478).
     *
     * @param  array<mixed>  $details
     */
    public function logUse(ServiceAccountToken $token, string $action, array $details, string $result = 'ok'): void
    {
        $this->core->logUse($token, $action, $details, $result);
    }

    /**
     * Eigene Abweisung des Glossary wie in Core protokollieren und melden.
     *
     * @param  array<string, mixed>  $details
     */
    private function deny(User $actor, ?ServiceAccount $account, string $action, string $reason, array $details): never
    {
        ServiceAccountAudit::query()->create([
            'service_account_id' => $account?->id, 'actor_id' => $actor->id, 'action' => $action,
            'details' => ['reason' => $reason] + $details, 'result' => 'denied',
        ]);

        throw new AccessDenied($reason);
    }

    /**
     * Abweisungen von Core als AccessDenied weitergeben (Controller und Tests des Glossary fangen diese).
     *
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T
     */
    private function denied(Closure $call): mixed
    {
        try {
            return $call();
        } catch (ServiceAccountDenied $e) {
            throw new AccessDenied($e->getMessage(), 0, $e);
        }
    }
}
