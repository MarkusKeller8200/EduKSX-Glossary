<?php

namespace App\Access\Sso;

use App\Models\OrganizationMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\DormantAssignments;
use EduKSX\Core\Federation\Events\IdentityLinkChanged;
use EduKSX\Core\Federation\IdentAccounts;
use Illuminate\Support\Facades\DB;

/**
 * Was beim Verknüpfen mit Ident im Glossary ruht (#186, MX5, MX6). Zuweisungen führt der Core ({@see DormantAssignments});
 * den Organisations-Admin führt das Glossary in der Mitgliedschaft.
 */
final class IdentLinkEffects
{
    public static function handle(IdentityLinkChanged $event): void
    {
        if ($event->linked && IdentRoles::enabled() && IdentAccounts::isIdentIssuer($event->issuer)) {
            self::rest([$event->accountId]);
        }
    }

    /**
     * Täglicher Lauf: auch Konten, die schon vor dem Einschalten der Rollen aus Ident verknüpft waren.
     *
     * @return int Anzahl neu ruhender Organisations-Admins
     */
    public static function restAll(): int
    {
        $issuer = IdentRoles::enabled() ? IdentAccounts::issuer() : null;

        return $issuer === null ? 0 : self::rest(array_values(DB::table('identity_links')->where('issuer', $issuer)->pluck('account_id')->map(strval(...))->all()));
    }

    /**
     * Nach dem Zurückspielen: Wer sich seit der Sicherung verknüpft hat, dessen Organisations-Admin ruht wieder, auch wenn
     * die Verknüpfung inzwischen gelöst ist (Auflage 131). Wurde er seither neu ernannt, bestätigt ihn ein anderer erneut.
     */
    public static function restSince(CarbonImmutable $since): int
    {
        if (! IdentRoles::enabled()) {
            return 0;
        }
        $accounts = DB::table('security_events')->where('result', 'ok')->whereIn('action', ['identity.linked', 'identity.unlinked'])->whereNotNull('target_id')
            ->where('occurred_at', '>=', $since->utc()->toDateTimeString())->get(['target_id', 'details'])
            ->filter(fn (object $e): bool => str_contains((string) $e->details, '"'.IdentLogin::PROVIDER.'"'))
            ->map(fn (object $e): string => (string) $e->target_id);

        return self::rest(array_values($accounts->unique()->all()));
    }

    /**
     * Einziger wirksamer Organisations-Admin? Dann zuerst die Nachfolge regeln, sonst könnte niemand mehr die
     * Organisation verwalten.
     */
    public static function blocksLinking(User $user): ?string
    {
        if (! IdentRoles::enabled()) {
            return null;
        }
        $member = OrganizationMember::query()->where('user_id', $user->id)->first();
        if ($member === null || ! $member->isAdmin() || ! $member->isActive()
            || OrganizationMember::query()->effectiveAdmins()->where('organization_id', $member->organization_id)->whereKeyNot($member->id)->exists()) {
            return null;
        }

        return 'Sie sind der einzige Organisations-Admin Ihrer Organisation. Nach dem Verknüpfen ruht diese Aufgabe. Ernennen Sie zuerst ein anderes Mitglied oder löschen Sie die Organisation.';
    }

    /** @param  list<string>  $accounts */
    private static function rest(array $accounts): int
    {
        $count = 0;
        foreach (array_chunk($accounts, 500) as $chunk) {
            $count += OrganizationMember::query()->whereIn('user_id', $chunk)->where('role', OrganizationMember::ADMIN)->whereNull('admin_dormant_at')
                ->update(['admin_dormant_at' => now()]);
        }

        return $count;
    }
}
