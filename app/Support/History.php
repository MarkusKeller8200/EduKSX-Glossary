<?php

namespace App\Support;

use App\Access\Sso\IdentLogin;
use App\Http\Controllers\Admin\UserController;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserAudit;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\AuditPurpose;
use EduKSX\Core\Security\SecurityLogReader;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Verlauf eines Kontos bzw. einer Organisation (#417): Änderungen an den Angaben aus der Historie (`data_changes`, #286)
 * und Aktionen aus dem Sicherheitsprotokoll (`user_audit`) – wer, wann, was, auch durch Admin und Organisations-Admin.
 * Werte nur nach Datenklasse: personenbezogene Felder erscheinen als «geändert», Geheimnisse nie.
 */
final class History
{
    private const LIMIT = 200;

    /** «wer» bei Einträgen aus dem Sicherheitsprotokoll: nur die Funktion, nie eine Person (Auflage 9). */
    public const PROTOCOL = 'Sicherheitsprotokoll';

    /** Spalten → Bezeichnung; nicht aufgeführte Spalten erscheinen nicht. */
    private const FIELDS = [
        'first_name' => 'Vorname', 'last_name' => 'Nachname', 'name' => 'Name', 'email' => 'E-Mail',
        'community_name' => 'Community-Name', 'function' => 'Funktion', 'institution_kind' => 'Art der Einrichtung',
        'institution_name' => 'Einrichtung', 'is_unified_municipality' => 'Einheitsgemeinde', 'status' => 'Status',
        'has_news_opt_in' => 'News', 'privacy_notice_version' => 'Datenschutzerklärung', 'has_password' => 'Passwort',
        'two_factor_confirmed_at' => 'Zweiter Faktor', 'role' => 'Rolle', 'entra_tenant_id' => 'Microsoft-Tenant',
        'platform_id' => 'Plattform-ID', 'is_processing_restricted' => 'Einschränkung', 'deleted_at' => 'Papierkorb',
        // RO14 SG6: Sperre und Verifizierung durch die Plattform (P9 Auflage 47)
        'locked_at' => 'Gesperrt durch die Plattform', 'verified_at' => 'Verifiziert',
    ];

    private const ACTIONS = [
        'created' => 'angelegt', 'updated' => 'geändert', 'deleted' => 'gelöscht', 'restored' => 'wiederhergestellt',
    ];

    private const TABLES = [
        'users' => 'Konto', 'organizations' => 'Organisation', 'organization_members' => 'Mitgliedschaft',
        'organization_invitations' => 'Einladung',
    ];

    /**
     * Verlauf eines Kontos. Einträge aus dem Sicherheitsprotokoll des Core nur in der Selbstauskunft (`$selfService`):
     * die Benutzerverwaltung hat kein Leserecht am Sicherheitsprotokoll (Auflagen 8 und 56, bis #682 mit
     * `access.audit.read`).
     *
     * @return list<array{am: string, wer: string, was: string, details: string}>
     */
    public static function forUser(User $user, bool $selfService = false): array
    {
        $entries = self::changes(DB::table('data_changes')->where(function ($q) use ($user): void {
            $q->where(fn ($q) => $q->where('subject_type', 'users')->where('subject_id', $user->id));
        }));
        foreach (UserAudit::query()->where('target_user_id', $user->id)->latest('id')->limit(self::LIMIT)->get() as $e) {
            $entries[] = self::audit($e);
        }
        if ($selfService) {
            array_push($entries, ...self::security($user));
        }

        return self::sorted($entries);
    }

    /** Können im eigenen Verlauf Einträge fehlen, weil zu diesem Konto keine Verknüpfung mit Ident besteht (Core #434)? */
    public static function mayMissIdentEntries(User $user): bool
    {
        return IdentLogin::references($user)['unlinked'];
    }

    /**
     * Verlauf der Organisation, nur aus der Historie (`data_changes`): Meldungen und andere Einträge im Protokoll der
     * Plattform erscheinen hier nie (P9 Auflage 46). Änderungen durch die Plattform zeigen als «wer» die Funktion
     * «Verwaltung der Plattform» statt eines Namens (Auflage 47, App\Organizations\PlatformChange).
     *
     * @return list<array{am: string, wer: string, was: string, details: string}>
     */
    public static function forOrganization(Organization $organization): array
    {
        return self::sorted(self::changes(DB::table('data_changes')->where(function ($q) use ($organization): void {
            $q->where(fn ($q) => $q->where('subject_type', 'organizations')->where('subject_id', $organization->id))
                ->orWhere(fn ($q) => $q->whereIn('subject_type', ['organization_members', 'organization_invitations'])
                    ->where('organization_id', $organization->id));
        })));
    }

    /**
     * @param  Builder  $query
     * @return list<array{am: string, wer: string, was: string, details: string}>
     */
    private static function changes($query): array
    {
        $out = [];
        foreach ($query->orderByDesc('occurred_at')->limit(self::LIMIT)->get() as $row) {
            $changes = is_string($row->changes) ? (array) json_decode($row->changes, true) : [];
            $fields = [];
            foreach ($changes as $column => $change) {
                if (! isset(self::FIELDS[$column])) {
                    continue;
                }
                $fields[] = self::field((string) $column, $change, (string) $row->action);
            }
            if ($fields === [] && $row->action === 'updated') {
                continue;   // nur technische Spalten
            }
            $out[] = [
                'am' => (string) $row->occurred_at,
                'wer' => self::actor($row->actor_label, $row->actor_type),
                'was' => (self::TABLES[$row->subject_type] ?? $row->subject_type).' '.(self::ACTIONS[$row->action] ?? $row->action),
                'details' => implode(' · ', $fields),
            ];
        }

        return $out;
    }

    private static function field(string $column, mixed $change, string $action): string
    {
        $label = self::FIELDS[$column];
        if (! is_array($change)) {
            return $label.' geändert';   // personenbezogen bzw. geheim: ohne Werte
        }
        $new = self::value($change['new'] ?? null);
        if ($action === 'created') {
            return $label.': '.$new;
        }

        return $label.': '.self::value($change['old'] ?? null).' → '.$new;
    }

    private static function value(mixed $v): string
    {
        return match (true) {
            $v === null || $v === '' => '–',
            $v === true || $v === 1 || $v === '1' => 'ja',
            $v === false || $v === 0 || $v === '0' => 'nein',
            is_scalar($v) => mb_strimwidth((string) $v, 0, 80, '…'),
            default => '…',
        };
    }

    /** @return array{am: string, wer: string, was: string, details: string} */
    private static function audit(UserAudit $e): array
    {
        $details = is_array($e->new_values) ? $e->new_values : [];
        $text = [];
        // Einträge vor P9 Auflage 49 nennen die Organisation, neuere nur ihre Kennung
        if (isset($details['organization_id']) && is_string($details['organization_id']) && ! isset($details['organization'])) {
            $details['organization'] = Organization::withTrashed()->whereKey($details['organization_id'])->value('name') ?? 'gelöschte Organisation';
        }
        foreach (['reason' => 'Grund', 'organization' => 'Organisation', 'durch' => 'durch'] as $key => $label) {
            if (isset($details[$key]) && is_scalar($details[$key])) {
                $text[] = $label.': '.$details[$key];
            }
        }
        if ($e->result !== 'ok') {
            $text[] = 'abgelehnt';
        }

        return [
            'am' => $e->created_at->utc()->toDateTimeString(),
            'wer' => $e->actor_id !== null ? (string) (User::query()->whereKey($e->actor_id)->value('name') ?? 'gelöschtes Konto') : (string) ($e->actor_label ?? 'System'),
            'was' => UserController::ACTIONS[$e->action] ?? $e->action,
            'details' => implode(' · ', $text),
        ];
    }

    /**
     * Einträge im Sicherheitsprotokoll des Core, in denen das Konto Ziel ist (#736 Schritt 7, Core #329): über die
     * Auskunft des Core, also ohne Angaben, Begründung und Gegenseite. Handelnde Dritte erscheinen nie mit Namen
     * (Auflage 9); `user_audit` bleibt für den Altbestand.
     *
     * @return list<array{am: string, wer: string, was: string, details: string}>
     */
    private static function security(User $user): array
    {
        $id = strtolower((string) $user->id);
        // Mit Ident nennen Einträge das Konto oder die Kennung aus Ident (Core #434)
        $subjects = IdentLogin::references($user)['subjects'];
        $sets = [SecurityLogReader::platformSubject($id, $subjects)['entries']];
        $organizations = DB::table('security_events')->whereNotNull('organization_id')
            ->where('target_type', 'account')->whereIn('target_id', [$id, ...$subjects])->distinct()->limit(self::LIMIT)->pluck('organization_id');
        foreach ($organizations as $organization) {
            $sets[] = SecurityLogReader::subject((string) $organization, self::purpose(), $id, $subjects)['entries'];
        }
        $out = [];
        foreach (array_slice(array_merge(...$sets), 0, self::LIMIT * 2) as $e) {
            if ($e['role'] !== 'target') {
                continue;
            }
            $out[] = [
                'am' => CarbonImmutable::parse($e['occurred_at'])->utc()->toDateTimeString(),
                'wer' => self::PROTOCOL,
                'was' => UserController::ACTIONS[$e['action']] ?? $e['action'],
                'details' => $e['result'] !== null && $e['result'] !== 'ok' ? 'abgelehnt' : '',
            ];
        }

        return $out;
    }

    /** Zweck der Abfrage (Core #436): Auskunft an die Person; der Verlauf auf der Seite hat keine Geschäftsnummer, darum eine feste. */
    private static function purpose(): AuditPurpose
    {
        return new AuditPurpose(AuditPurpose::SUBJECT_ACCESS, 'VERLAUF-417');
    }

    private static function actor(?string $label, ?string $type): string
    {
        if ($label !== null && $label !== '') {
            return $label;
        }

        return $type === 'system' || $type === null ? 'System' : $type;
    }

    /**
     * @param  list<array{am: string, wer: string, was: string, details: string}>  $entries
     * @return list<array{am: string, wer: string, was: string, details: string}>
     */
    private static function sorted(array $entries): array
    {
        usort($entries, fn (array $a, array $b): int => strcmp($b['am'], $a['am']));

        return array_slice($entries, 0, self::LIMIT);
    }
}
