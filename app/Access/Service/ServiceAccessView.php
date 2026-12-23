<?php

namespace App\Access\Service;

use App\Models\Organization;
use App\Models\ServiceAccountAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Service\IdentServiceTokens;
use EduKSX\Core\Service\ServiceAccessLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Zugriffe im Protokoll der Servicekonten lesen (#852, Auflage 213): jene der Dienste mit Zugriffstoken von EduKSX-Ident und
 * jene eigener Servicekonten, getrennt von den Änderungen der Verwaltung.
 *
 * Dienste von EduKSX-Ident haben kein Servicekonto im Glossary. Wer alle Servicekonten verwaltet, sieht alle Einträge;
 * Organisations-Admins nur jene, deren geprüftes Token ihre Organisation nennt. Abweisungen ohne geprüftes Token nennen
 * keine Organisation und bleiben dem Betrieb vorbehalten.
 */
final class ServiceAccessView
{
    /** Einträge ohne Servicekonto, die der Core für Dienste von EduKSX-Ident schreibt. */
    private const IDENT_ACTIONS = [ServiceAccessLog::ACCESS, ServiceAccessLog::SENSITIVE, ServiceAccessLog::USED, 'ident_token.used', 'ident_token.rejected'];

    /** Änderungen der Verwaltung an einem Servicekonto (Glossary und Core). */
    private const CHANGES = [
        'service.created', 'service.enabled', 'service.disabled', 'service.scopes', 'token.created', 'token.revoked', 'token.rotated',
        'service.responsible_proposed', 'service.responsible_accepted', 'service.responsible_lost', 'service.responsible_restored', 'service.responsible_suspended',
    ];

    /** Zeitraum der Übersicht je Dienst in Tagen. */
    public const DAYS = 30;

    public const LIMIT = 100;

    public function __construct(private readonly ServiceAccountManager $accounts) {}

    /** Hat $user etwas zu sehen? Der Betrieb immer, Organisations-Admins nur mit einer EduKSX-Ident zugeordneten Organisation. */
    public function visible(User $user): bool
    {
        return $this->available() && ($this->all($user) || $this->organization($user) !== null);
    }

    /** Eingeschaltet oder früher benutzt: Nach dem Ausschalten bleiben die Einträge bis zum Ablauf ihrer Frist lesbar. */
    private function available(): bool
    {
        return IdentServiceTokens::enabled() || $this->entries()->exists();
    }

    public function all(User $user): bool
    {
        return Gate::forUser($user)->allows('service-accounts.manage-all');
    }

    /**
     * Übersicht der letzten {@see DAYS} Tage: je Dienst und Organisation die Anzahl und der letzte Zugriff.
     *
     * @return list<array{dienst: string|null, organisation: string|null, zugriffe: int, abgewiesen: int, zuletzt: string}>
     */
    public function summary(User $user): array
    {
        $rows = $this->entriesFor($user)->where('created_at', '>=', CarbonImmutable::now()->subDays(self::DAYS))
            ->select(['details->service as dienst', 'details->organization as organisation', 'result'])
            ->selectRaw('count(*) as anzahl, max(created_at) as zuletzt')
            ->groupBy('details->service', 'details->organization', 'result')->toBase()->get();
        $names = $this->organizationNames($rows->pluck('organisation'));

        return array_values($rows->groupBy(fn (object $r): string => $r->dienst.'|'.$r->organisation)->map(fn (Collection $group): array => [
            'dienst' => self::text($group->first()->dienst),
            'organisation' => $this->organizationLabel($names, $group->first()->organisation, $user),
            'zugriffe' => (int) $group->where('result', 'ok')->sum('anzahl'),
            'abgewiesen' => (int) $group->where('result', '!=', 'ok')->sum('anzahl'),
            'zuletzt' => CarbonImmutable::parse((string) $group->max('zuletzt'))->toIso8601String(),
        ])->sortByDesc('zuletzt')->all());
    }

    /**
     * Die neusten Einträge einzeln.
     *
     * @return list<array{am: string, dienst: string|null, organisation: string|null, scopes: list<string>, ergebnis: string, grund: string|null}>
     */
    public function latest(User $user): array
    {
        $entries = $this->entriesFor($user)->latest('id')->limit(self::LIMIT)->get();
        $names = $this->organizationNames($entries->map(fn (ServiceAccountAudit $e): mixed => $e->details['organization'] ?? null));

        return array_values($entries->map(fn (ServiceAccountAudit $e): array => [
            'am' => $e->created_at->toIso8601String(),
            'dienst' => self::text($e->details['service'] ?? null),
            'organisation' => $this->organizationLabel($names, $e->details['organization'] ?? null, $user),
            'scopes' => array_values(array_filter((array) ($e->details['scopes'] ?? $e->details['scope'] ?? []), is_string(...))),
            'ergebnis' => $e->result,
            'grund' => self::reason($e),
        ])->all());
    }

    /**
     * Protokoll eines eigenen Servicekontos: Änderungen der Verwaltung oder alles andere (Zugriffe, MCP, Entwicklungs-Sync,
     * Abweisungen). Eine neue, hier unbekannte Art steht damit bei den Zugriffen und geht nie verloren.
     *
     * @return Builder<ServiceAccountAudit>
     */
    public static function accountLog(string $accountId, bool $changes): Builder
    {
        $query = ServiceAccountAudit::query()->where('service_account_id', $accountId);

        return $changes ? $query->whereIn('action', self::CHANGES) : $query->whereNotIn('action', self::CHANGES);
    }

    /** @return Builder<ServiceAccountAudit> */
    private function entries(): Builder
    {
        return ServiceAccountAudit::query()->whereNull('service_account_id')->whereIn('action', self::IDENT_ACTIONS);
    }

    /** @return Builder<ServiceAccountAudit> */
    private function entriesFor(User $user): Builder
    {
        if ($this->all($user)) {
            return $this->entries();
        }
        $organization = $this->organization($user);

        // ohne zugeordnete Organisation nichts, nie «alles»
        return $organization === null ? $this->entries()->whereRaw('1 = 0') : $this->entries()->where('details->organization', $organization);
    }

    /** Kennung der eigenen Organisation bei EduKSX-Ident. */
    private function organization(User $user): ?string
    {
        $id = $this->accounts->adminOrganization($user);
        $platformId = $id === null ? null : Organization::query()->whereKey($id)->value('platform_id');

        return is_string($platformId) && $platformId !== '' ? $platformId : null;
    }

    /**
     * @param  Collection<int, mixed>  $ids  Kennungen bei EduKSX-Ident; was keine UUID ist, wiese PostgreSQL mit einem Fehler ab
     * @return array<string, string>
     */
    private function organizationNames(Collection $ids): array
    {
        $ids = $ids->filter(fn (mixed $id): bool => is_string($id) && Str::isUuid($id))->unique()->values()->all();

        /** @var array<string, string> */
        return $ids === [] ? [] : Organization::withTrashed()->whereIn('platform_id', $ids)->pluck('name', 'platform_id')->all();
    }

    /**
     * Name der Organisation; eine hier unbekannte Kennung sieht nur der Betrieb, damit er Fehlzugriffe zuordnen kann.
     *
     * @param  array<string, string>  $names
     */
    private function organizationLabel(array $names, mixed $id, User $user): ?string
    {
        $id = self::text($id);

        return $id === null ? null : ($names[$id] ?? ($this->all($user) ? "nicht zugeordnet ({$id})" : 'nicht zugeordnet'));
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function reason(ServiceAccountAudit $entry): ?string
    {
        if ($entry->result === 'ok') {
            return null;
        }

        return match ($entry->details['reason'] ?? null) {
            'service_organization' => 'Organisation nicht zugeordnet oder gesperrt',
            'service_blocked' => 'Dienst in EduKSX-Ident gesperrt',
            'state_disabled', 'state_stale' => 'Kein aktueller Sperrstand',
            'discovery_failed', 'jwks_failed' => 'EduKSX-Ident nicht erreichbar',
            'Scope fehlt' => 'Scope fehlt',
            default => 'Token ungültig',
        };
    }
}
