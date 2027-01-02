<?php

namespace App\Access;

use App\Access\Sso\IdentRoles;
use App\Access\Sso\RestingAccounts;
use App\Glossary\TwoFactor;
use App\Models\Role;
use App\Models\User;
use DateTimeInterface;
use EduKSX\Core\Accounts\AccountRank;
use EduKSX\Core\Accounts\ManagedAccount;
use EduKSX\Core\Accounts\ManagedAccounts;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Konten des Glossary für die Benutzerverwaltung des Core (#894): Die Seite «Benutzer» bleibt, Sperren, Entsperren und Zurücksetzen des
 * zweiten Faktors laufen nach den Regeln von `Accounts\AccountManagement`. Aufgerufen wird sie über {@see AccountManager}, der zuerst die
 * eigenen Schutzregeln prüft.
 *
 * Alle Konten gehören zur Plattform (`organizationId` null): Wer «Benutzer und Rollen verwalten» darf, darf es für alle. Die
 * Organisations-Admins haben ihren eigenen Weg für einfache Mitglieder (docs/KONZEPT-ORGANISATION.md).
 */
final class UserAccounts implements ManagedAccounts
{
    /** So lange zählen verlorene Rechte noch als privilegiert (PP6). */
    private const RECENT_DAYS = 7;

    public function __construct(private readonly AccountManager $accounts, private readonly TwoFactor $twoFactor) {}

    public function organizationId(Authenticatable $actor): ?string
    {
        return null;
    }

    public function isActive(Authenticatable $actor): bool
    {
        return $actor instanceof User && $actor->maySignIn();
    }

    public function accounts(?string $organizationId): iterable
    {
        foreach ($organizationId === null ? User::query()->where('is_processing_restricted', false)->orderBy('last_name')->orderBy('first_name')->get() : [] as $user) {
            yield self::describe($user);
        }
    }

    /**
     * Rechte aus EduKSX-Ident sind ohne Sitzung der Person nicht bekannt (MX14): Bei einem verknüpften Konto zählt, dass es
     * benutzbar ist; Ident meldet eine Sperre oder einen Austritt.
     */
    public function hasRight(string $accountId, string $right, ?string $organizationId): bool
    {
        $user = self::find($accountId);

        return $organizationId === null && $user !== null && $user->maySignIn() && ! $user->is_processing_restricted
            && ($user->hasPermission('manage-users') || IdentRoles::linked($user));
    }

    public function account(string $accountId, ?string $organizationId): ?ManagedAccount
    {
        $user = $organizationId === null ? self::find($accountId) : null;

        return $user !== null && ! $user->is_processing_restricted ? self::describe($user) : null;
    }

    public function compareRights(Authenticatable $actor, string $accountId): int
    {
        $user = self::find($accountId);
        if (! $actor instanceof User || $user === null || ! AccountManager::mayManage($actor, $user)) {
            return -1;
        }

        // Wer alle Konten der Plattform verwaltet, steht für den Core auf ihrem Rang; was das Konto darf, hat mayManage() verglichen
        return AccountRank::PLATFORM <=> self::rank($user);
    }

    /**
     * Rang des Kontos nach dem Massstab des Core (KONZEPT-ANMELDUNG ZF8): wie geschützt es ist, nicht wie viele Rechte es hat. Es zählt der
     * höchste der letzten 7 Tage. Die Rechte des bisherigen Rollenmodells kennt der Core nicht und stuft sie hier das Glossary ein.
     */
    public static function rank(User $user): int
    {
        $rights = [...$user->permissions(), ...self::lostPermissions($user)];

        return max(AccountRank::of((string) $user->id), match (true) {
            $user->isEmergency() || array_intersect($rights, ['settings', 'system']) !== [] => AccountRank::PLATFORM,
            array_intersect($rights, ['manage-users', 'service-tokens']) !== [] => AccountRank::MANAGEMENT,
            self::isPrivileged($user) => AccountRank::PROTECTED,
            default => AccountRank::NORMAL,
        });
    }

    public function isLastAdministrator(string $accountId, ?string $organizationId): bool
    {
        // alle Konten der Verwaltung sperren, damit zwei Personen einander nicht zugleich sperren
        User::query()->where('status', 'active')->whereNotNull('two_factor_confirmed_at')->orderBy('id')->lockForUpdate()->pluck('id');

        return $this->accounts->isLastAdministrator(self::get($accountId));
    }

    public function lock(string $accountId, string $reason): void
    {
        $this->accounts->applyBlock(self::get($accountId), $reason);
    }

    public function unlock(string $accountId): void
    {
        $actor = Auth::user();
        $this->accounts->applyUnblock($actor instanceof User ? $actor : null, self::get($accountId));
    }

    /** Eine Verknüpfung mit EduKSX-Ident endet im selben Schritt (VK14, #828); dafür muss feststehen, wer handelt. */
    public function clearSecondFactor(string $accountId): void
    {
        $user = self::get($accountId);
        if (! AccountManager::hasIdentLink($user)) {
            $this->twoFactor->reset($user);
            $this->accounts->endSessions($user);

            return;
        }
        $actor = Auth::user();
        if (! $actor instanceof User) {
            throw ValidationException::withMessages(['account' => 'Das Konto ist oder war mit EduKSX-Ident verknüpft. Dafür gibt es php artisan glossary:admin --reset-2fa mit --durch und --auftrag.']);
        }
        $this->accounts->clearLinkedFactor($user, $actor);
    }

    public function verifyPassword(string $accountId, #[\SensitiveParameter] string $password): bool
    {
        $user = self::get($accountId);

        return Hash::check($password, (string) $user->password) && $user->has_password;
    }

    /** Aus dem Sicherheitsprotokoll, das jeden solchen Schritt festhält und länger als diese Frist bleibt. */
    public function passwordResetByLinkAt(string $accountId): ?DateTimeInterface
    {
        return self::lastEvent($accountId, ['account.password_reset', 'account.password_set_on_server']);
    }

    /** Die Adresse ändert nur die Person selbst (#416); durch andere weicht sie höchstens einem Platzhalter, und das Konto ist dann gesperrt. */
    public function addressChangedByOtherAt(string $accountId): ?DateTimeInterface
    {
        return null;
    }

    private static function describe(User $user): ManagedAccount
    {
        return new ManagedAccount(
            id: (string) $user->id,
            organizationId: null,
            name: $user->isEmergency() ? 'Notfallkonto' : $user->name,
            email: $user->email,
            roles: [],
            locked: ! $user->maySignIn(),
            lockReason: $user->blocked_reason,
            secondFactor: $user->hasTwoFactor(),
            privileged: self::isPrivileged($user),
            emergency: $user->isEmergency(),
            unlockable: $user->deletion_scheduled_at === null && ! RestingAccounts::rests($user) && ($user->blocked_at !== null || ! AccountManager::blockedByIdent($user)),
        );
    }

    /**
     * Braucht das Zurücksetzen des zweiten Faktors zwei Personen (PP6)? Bei erhöhten Rechten, auch bis 7 Tage nach deren Ende, und bei jedem Konto,
     * das mit EduKSX-Ident verknüpft ist oder war: Seine Rechte dort sind hier nicht bekannt, und das Lösen allein darf die Regel nicht umgehen.
     */
    public static function isPrivileged(User $user): bool
    {
        return $user->countsAsPrivileged() || AccountManager::hasIdentLink($user) || self::wasPrivileged($user) || AccountRank::of((string) $user->id) > AccountRank::NORMAL;
    }

    /**
     * Darf diese Person einen Antrag bestätigen? Nicht mit einem Konto, das jünger als 7 Tage ist oder dem die erste Person in dieser Zeit eine Rolle
     * gegeben hat: Sonst legte sie sich die zweite Person selbst an.
     */
    public static function independent(User $second, string $firstId): bool
    {
        $since = now()->subDays(self::RECENT_DAYS);

        return $second->created_at !== null && $second->created_at->lessThan($since)
            && ! DB::table('security_events')->where('target_type', 'account')->where('target_id', (string) $second->id)->where('actor_id', $firstId)
                ->whereIn('action', ['role.assigned', 'role.request_accepted'])->where('result', 'ok')->where('occurred_at', '>', $since->utc()->toDateTimeString())->exists();
    }

    /** Hatte das Konto in den letzten 7 Tagen Rechte, die es jetzt nicht mehr hat? */
    public static function wasPrivileged(User $user): bool
    {
        $since = now()->subDays(self::RECENT_DAYS);
        if (self::lastEvent((string) $user->id, ['role.revoked', 'organization.admin_revoked', 'organization.admin_dormant'])?->greaterThan($since) === true) {
            return true;
        }

        if (array_intersect(self::lostPermissions($user), Permission::privilegedArea()) !== []) {
            return true;
        }

        return array_any(['access_platform_assignments', 'access_assignments'], fn (string $table): bool => Schema::hasTable($table)
            && DB::table($table)->where('subject', (string) $user->id)->where(fn ($q) => $q->where('updated_at', '>', $since)->orWhere('valid_until', '>', $since))->exists());
    }

    /**
     * Rechte, die das Konto in den letzten 7 Tagen hatte, aus dem Sicherheitsprotokoll: entzogene Rollen und Rechte, die seine Rolle verloren hat.
     *
     * @return list<string>
     */
    private static function lostPermissions(User $user): array
    {
        $since = now()->subDays(self::RECENT_DAYS)->utc()->toDateTimeString();
        $details = fn (string $type, array $ids, string $action): array => DB::table('security_events')->where('target_type', $type)->whereIn('target_id', $ids)->where('action', $action)
            ->where('result', 'ok')->where('occurred_at', '>', $since)->pluck('details')->map(fn (mixed $json): array => (array) json_decode((string) $json, true))->all();
        $keys = array_column($details('account', [(string) $user->id], 'role.revoked'), 'role');
        $roles = Role::query()->whereIn('key', $keys)->orWhereIn('id', DB::table('user_roles')->where('user_id', $user->id)->select('role_id'))->get();
        $lost = $roles->whereIn('key', $keys)->flatMap(fn (Role $role): array => $role->key === Role::DEVELOPER ? Permission::keys() : $role->permissionKeys())->all();
        foreach ($details('role', $roles->map(fn (Role $role): string => (string) $role->id)->all(), 'role.permissions') as $change) {
            array_push($lost, ...array_filter((array) ($change['permissions_old'] ?? []), is_string(...)));
        }

        return array_values(array_unique($lost));
    }

    /**
     * Ab wann die Person ihren zweiten Faktor selbst über den Link per E-Mail entfernen darf; null = jetzt (Auflage 281). Nach «Passwort
     * vergessen» 7 Tage warten: Sonst genügte allein der Zugriff auf das Postfach.
     */
    public static function selfResetFrom(User $user): ?Carbon
    {
        $from = self::lastEvent((string) $user->id, ['account.password_reset'])?->addDays(self::RECENT_DAYS);

        return $from?->isFuture() === true ? $from : null;
    }

    /** @param  list<string>  $actions */
    private static function lastEvent(string $accountId, array $actions): ?Carbon
    {
        $at = DB::table('security_events')->where('target_type', 'account')->where('target_id', $accountId)->whereIn('action', $actions)->where('result', 'ok')->max('occurred_at');

        return is_string($at) ? Carbon::parse($at, 'UTC') : null;
    }

    private static function find(string $accountId): ?User
    {
        return Str::isUuid($accountId) ? User::query()->find($accountId) : null;
    }

    private static function get(string $accountId): User
    {
        return self::find($accountId) ?? throw new LogicException('Konto nicht gefunden.');
    }
}
