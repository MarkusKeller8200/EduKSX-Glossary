<?php

namespace App\Access\Sso;

use App\Access\Audit;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\DormantAssignments;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Events\IdentityLinkChanged;
use EduKSX\Core\Federation\IdentAccounts;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Was beim Verknüpfen mit Ident im Glossary ruht (#186, MX5, MX6). Zuweisungen führt der Core ({@see DormantAssignments});
 * den Organisations-Admin führt das Glossary in der Mitgliedschaft.
 */
final class IdentLinkEffects
{
    /** Die Aufgabe als Organisations-Admin ruht ab jetzt; Ziel ist das Konto, ohne Kennung aus Ident. */
    public const DORMANT = 'organization.admin_dormant';

    public static function handle(IdentityLinkChanged $event): void
    {
        if (IdentAccounts::isIdentIssuer($event->issuer)) {
            if (! $event->linked) {
                self::assertMayUnlink($event->accountId);
            }
            // Eine neue oder gelöste Verknüpfung erledigt eine offene Meldung. Nach dem Lösen ist das Konto ein eigenes; ein
            // ruhendes bleibt bis zum Löschen oder Übernehmen, wie es ist (GR8).
            User::query()->toBase()->where('id', $event->accountId)->where(fn ($q) => $q->where('is_from_ident', false)->orWhereNull('ident_ended_at'))
                ->update(RestingAccounts::NONE + ($event->linked ? [] : ['is_from_ident' => false]));
        }
        if ($event->linked && IdentRoles::enabled() && IdentAccounts::isIdentIssuer($event->issuer)) {
            self::rest([$event->accountId]);
        }
    }

    /**
     * Der Abgleich löst nach der Frist die Verknüpfung eines eigenen Kontos (#820, GR8); die Nachricht verschickt
     * {@see FederatedAccounts::linkChanged()}. Ist die Bearbeitung eingeschränkt, bleibt die Verknüpfung; der Fehler hält den Schritt zurück.
     */
    private static function assertMayUnlink(string $accountId): void
    {
        $due = IdentReconciliation::enabled() && Auth::id() === null && DB::table(IdentReconciliation::MARKS)->where('account_id', $accountId)->where('organization_id', IdentReconciliation::LINK_SCOPE)
            ->where('first_seen_at', '<=', now('UTC')->subDays(IdentReconciliation::REST_DAYS)->toDateTimeString())->exists();
        if ($due && User::query()->find($accountId)?->is_processing_restricted === true) {
            throw new RuntimeException('Eingeschränkte Bearbeitung: Die Verknüpfung bleibt.');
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
     * Eine ruhende Aufgabe endet spätestens nach 12 Monaten, wie eine ruhende Zuweisung im Core (MX6); das Mitglied bleibt.
     *
     * @return int Anzahl
     */
    public static function endDormant(): int
    {
        $members = OrganizationMember::query()->with('user')->where('role', OrganizationMember::ADMIN)
            ->where('admin_dormant_at', '<=', now()->subMonths(DormantAssignments::MAX_MONTHS))->get();
        foreach ($members as $member) {
            DB::transaction(function () use ($member): void {
                OrganizationMember::query()->whereKey($member->id)->update(['role' => OrganizationMember::MEMBER, 'admin_dormant_at' => null]);
                Audit::log(null, $member->user, 'organization.admin_revoked', ['organization_id' => $member->organization_id], 'ok', 'Frist');
            });
        }

        return $members->count();
    }

    /** Ident führt die Organisation ab jetzt: Die Aufgabe ihrer Organisations-Admins im Glossary ruht sofort (MX9). */
    public static function restOrganization(Organization $organization): int
    {
        return self::rest(array_values($organization->members()->where('role', OrganizationMember::ADMIN)->pluck('user_id')->map(strval(...))->all()));
    }

    /**
     * Nach dem Zurückspielen: Was seit der Sicherung laut Sicherheitsprotokoll ruht, ruht wieder, auch wenn die Verknüpfung
     * inzwischen gelöst oder der Schalter aus ist (Auflage 131). Wurde jemand seither neu ernannt, bestätigt ein anderer erneut.
     */
    public static function restSince(CarbonImmutable $since): int
    {
        $accounts = DB::table('security_events')->where('action', self::DORMANT)->whereNotNull('target_id')
            ->where('occurred_at', '>=', $since->utc()->toDateTimeString())->distinct()->pluck('target_id')->map(strval(...));

        return self::rest(array_values($accounts->all()));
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
            $members = OrganizationMember::query()->with('user')->whereIn('user_id', $chunk)->where('role', OrganizationMember::ADMIN)->whereNull('admin_dormant_at')->get();
            foreach ($members as $member) {
                DB::transaction(function () use ($member): void {
                    OrganizationMember::query()->whereKey($member->id)->update(['admin_dormant_at' => now()]);
                    Audit::log(null, $member->user, self::DORMANT, ['organization_id' => $member->organization_id], 'ok', 'System');   // MX16
                });
                $count++;
            }
        }

        return $count;
    }
}
