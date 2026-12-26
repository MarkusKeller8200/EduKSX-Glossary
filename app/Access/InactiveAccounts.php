<?php

namespace App\Access;

use App\Access\Sso\RestingAccounts;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use EduKSX\Core\Federation\IdentityLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Inaktive Community-Konten (docs/LOESCHKONZEPT.md): aktiv, ohne Recht der Administration und nicht Developer (#110). */
final class InactiveAccounts
{
    /** Tage bis zur Löschung einer nicht bestätigten Registrierung */
    public const PENDING_DAYS = 7;

    /** Monate ohne Anmeldung bis zur Löschung; Konten aus EduKSX-Ident früher (GR8). */
    public static function months(bool $fromIdent): int
    {
        $months = Settings::int('retention.inactive_months');

        return $fromIdent ? min($months, RestingAccounts::INACTIVE_MONTHS) : $months;
    }

    /**
     * Konten, deren letzte Anmeldung (sonst Anlage) vor $since liegt, ohne eingeschränkte Bearbeitung oder laufende Nachfrist.
     *
     * @return Collection<int, User>
     */
    public static function since(DateTimeInterface $since, bool $fromIdent): Collection
    {
        return self::query($since, $fromIdent)
            ->where('is_processing_restricted', false)   // weder Hinweis noch Löschung während einer Einschränkung
            ->where(ProcessingRestriction::withoutGrace(...))
            ->get()
            // ungeklärt, wem das Konto gehört: nicht löschen, bis die Verknüpfung mit Ident geklärt ist (Core #453, VK8)
            ->reject(fn (User $user): bool => IdentityLinks::ambiguousAnywhere((string) $user->id))->values();
    }

    /** Ist die Frist dieses Kontos abgelaufen, auch wenn die Löschung wegen einer Einschränkung wartet? */
    public static function expired(User $user): bool
    {
        return self::query(CarbonImmutable::now()->subMonths(self::months($user->is_from_ident)), $user->is_from_ident)->whereKey($user->id)->exists();
    }

    /** @return Builder<User> */
    private static function query(DateTimeInterface $since, bool $fromIdent): Builder
    {
        return User::query()->whereNull('emergency_number')   // Notfallkonten melden sich kaum je an und bleiben (#893)
            // auch ein von Ident gesperrtes Konto, sonst bliebe es für immer; was die Verwaltung gesperrt hat, entscheidet sie
            ->where(fn ($q) => $q->where('status', 'active')->when($fromIdent, fn ($q) => $q->orWhere(fn ($q) => $q->where('status', 'blocked')
                ->whereNotNull('ident_blocked_at')->whereNull('blocked_at')->whereNull('ident_ended_at')->whereNull('deletion_scheduled_at'))))
            ->where('is_from_ident', $fromIdent)
            ->whereDoesntHave('roles', fn ($q) => $q->where(fn ($q) => $q->where('roles.key', Role::DEVELOPER)
                ->orWhereIn('roles.id', DB::table('role_permissions')->whereIn('permission', Permission::privilegedArea())->select('role_id'))))
            ->where(function ($q) use ($since): void {
                $q->where('last_login_on', '<', $since->format('Y-m-d'))
                    ->orWhere(fn ($q) => $q->whereNull('last_login_on')->where('created_at', '<', $since));
            });
    }
}
