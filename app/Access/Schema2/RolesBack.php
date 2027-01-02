<?php

namespace App\Access\Schema2;

use App\Access\CoreAccess;
use App\Access\SecurityEvents;
use App\Mail\AccessSwitchNotice;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\Assignment;
use EduKSX\Core\Access\LocalClaim;
use EduKSX\Core\Access\PlatformAssignments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Rückweg vom Rollenmodell des Core zu den bisherigen Rollen des Glossary (#682, Auflage 69, Kachel 19.12.2026
 * «Ausschalten per Befehl mit Vorschau»). Wird der Schalter `GLOSSARY_ACCESS_CORE` wieder ausgeschaltet, gilt das
 * Modell des Core weiter, bis `glossary:rechte-zurueck --ausfuehren` die bisherigen Rollen aus den wirksamen
 * Zuweisungen des Core neu setzt. So kehrt kein in Core entzogenes Recht zurück.
 *
 * Regel: Eine bisherige Rolle erhält ein Konto nur, wenn es jeden Teil ihrer Zerlegung ({@see Manifest::split()})
 * wirksam hat: die Plattformrollen über Plattformzuweisungen, die Rollen der Organisation in der eigenen Organisation
 * mit Admin-Mitgliedschaft (U3). Nie mehr Rechte als in Core; eine Rolle mit Teilen ohne Modulrolle wird nie gesetzt.
 * `developer` nur mit wirksamer Betriebsrolle, die Grundrolle für neue Konten bleibt immer. Die Vorschau nennt nur
 * Anzahlen je Rolle (Auflage 15).
 */
final class RolesBack
{
    /** Daten des Rollenmodells, die beim Rückweg entfallen (Auflage 80). */
    private const CORE_TABLES = ['access_role_proposals', 'access_platform_assignments', 'access_assignments',
        'access_emergency_grants', 'access_platform_audit_requests', 'access_closed_audit_requests', 'access_platform_cutover_marks', 'access_state_entries'];

    /**
     * Neue Rollen je Konto und Unterschiede zur Tabelle `user_roles`.
     *
     * @return array{accounts: array<string, array{add: list<string>, remove: list<string>}>, counts: array<string, array{add: int, remove: int}>}
     */
    public static function plan(): array
    {
        $roles = Role::query()->orderBy('sort_order')->get();
        $now = CarbonImmutable::now('UTC');
        $accounts = [];
        $counts = [];
        // Auflage 78: alle Konten; gesperrte behalten höchstens die Grundrolle (keine ungeprüften Rechte nach dem Entsperren)
        foreach (User::query()->orderBy('id')->get() as $user) {
            $id = (string) $user->id;
            [$platform, $organization] = $user->status === 'active' ? self::holdings($user, $now) : [[], []];
            $current = DB::table('user_roles')->where('user_id', $id)->pluck('role_id')->map(fn ($v): string => (string) $v)->all();
            $target = [];
            foreach ($roles as $role) {
                if (self::earns($role, $user, $platform, $organization)) {
                    $target[] = (string) $role->id;
                }
            }
            $add = array_values(array_diff($target, $current));
            $remove = array_values(array_diff($current, $target));
            if ($add === [] && $remove === []) {
                continue;
            }
            $keys = fn (array $ids): array => array_values($roles->whereIn('id', $ids)->pluck('key')->map(fn ($v): string => (string) $v)->all());
            $accounts[$id] = ['add' => $keys($add), 'remove' => $keys($remove)];
            foreach ($accounts[$id]['add'] as $key) {
                $counts[$key]['add'] = ($counts[$key]['add'] ?? 0) + 1;
                $counts[$key]['remove'] ??= 0;
            }
            foreach ($accounts[$id]['remove'] as $key) {
                $counts[$key]['remove'] = ($counts[$key]['remove'] ?? 0) + 1;
                $counts[$key]['add'] ??= 0;
            }
        }
        ksort($counts);

        return ['accounts' => $accounts, 'counts' => $counts];
    }

    /**
     * Bisherige Rollen setzen, Vermerk des Umschaltens löschen, alles im Sicherheitsprotokoll mit System als Akteur
     * (Auflage 70). Nur bei ausgeschaltetem Schalter.
     *
     * @return int Anzahl geänderter Konten
     */
    public static function apply(string $reason): int
    {
        $plan = self::plan();
        $ids = Role::query()->pluck('id', 'key')->map(fn ($v): string => (string) $v)->all();
        $recipients = AccessSwitchMail::recipients();   // vor dem Löschen der Betriebsrolle bestimmen (Auflage 70)
        DB::transaction(function () use ($plan, $ids, $reason): void {
            foreach ($plan['accounts'] as $account => $change) {
                foreach ($change['remove'] as $key) {
                    DB::table('user_roles')->where('user_id', $account)->where('role_id', $ids[$key])->delete();
                }
                foreach ($change['add'] as $key) {
                    DB::table('user_roles')->insertOrIgnore(['user_id' => $account, 'role_id' => $ids[$key]]);
                }
                $target = User::query()->find($account);
                SecurityEvents::record(null, $target, 'access.roles_restored', ['rolle' => $change['add'], 'entfallen' => $change['remove']], 'ok', 'automatisch');
            }
            // Auflage 80: ohne Modell läuft der tägliche Lauf nicht mehr; Zuweisungen, Vorschläge und Sperrstand entfallen
            // (die Entscheide stehen im Sicherheitsprotokoll)
            foreach (self::CORE_TABLES as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
            DB::table('settings')->whereIn('key', [CoreAccess::SINCE, CoreAccess::SWITCH])->delete();
            SecurityEvents::record(null, null, 'access.core_disabled', ['an' => false, 'count' => count($plan['accounts']), 'grund' => mb_substr($reason, 0, 100)], 'ok', 'automatisch');
        });
        CoreAccess::refresh();
        foreach (array_keys($plan['accounts']) as $account) {
            User::query()->find($account)?->flushPermissions();
        }
        AccessSwitchMail::send(AccessSwitchNotice::RESTORED, $recipients);

        return count($plan['accounts']);
    }

    /**
     * Wirksame Modulrollen des Kontos: Plattform und eigene Organisation (nur mit Admin-Mitgliedschaft, U3).
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function holdings(User $user, CarbonImmutable $now): array
    {
        $platform = [];
        $organization = [];
        try {
            foreach (PlatformAssignments::effective((string) $user->id) as $entry) {
                if ($entry['actor'] === Assignment::PERSON) {
                    $platform[] = $entry['role'];
                }
            }
            $org = DB::table('organization_members')->where('user_id', $user->id)->where('status', 'active')
                ->where('role', 'admin')->whereNull('admin_dormant_at')->value('organization_id');
            if ($org !== null) {
                foreach (LocalClaim::forAccount(strtolower((string) $org), (string) $user->id)->entriesAt($now) as $entry) {
                    $organization[] = $entry->role;
                }
            }
        } catch (Throwable) {
            return [[], []];   // im Zweifel keine Rechte (R34)
        }

        return [array_values(array_unique($platform)), array_values(array_unique($organization))];
    }

    /**
     * @param  list<string>  $platform
     * @param  list<string>  $organization
     */
    private static function earns(Role $role, User $user, array $platform, array $organization): bool
    {
        if ($role->key === Role::DEFAULT_FOR_NEW) {
            return true;
        }
        if ($role->key === Manifest::OPERATOR_ROLE) {
            return $user->status === 'active' && CoreAccess::isOperator($user);
        }
        $split = Manifest::split($role->key, $role->permissionKeys());
        if ($split['unmapped'] !== [] || ($split['platform'] === [] && $split['organization'] === [])) {
            return false;
        }

        return array_diff($split['platform'], $platform) === [] && array_diff($split['organization'], $organization) === [];
    }
}
