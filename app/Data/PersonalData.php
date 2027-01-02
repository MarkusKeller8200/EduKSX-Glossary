<?php

namespace App\Data;

use App\Access\AccountManager;
use App\Access\Sso\IdentLogin;
use App\Models\User;
use EduKSX\Core\Data\DataClass;
use EduKSX\Core\Data\DataClasses as CoreDataClasses;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alle Daten einer Person (DB-Standard B8, #312): findet über den Personenbezug (Spalten, die auf ein Konto verweisen)
 * und die Datenklassen (B2) alle Zeilen in allen Tabellen – auch Historie, Vorschläge und Protokolle – und gibt sie
 * maschinenlesbar aus (Felder englisch, Bezeichnungen deutsch).
 *
 * - Geheime Spalten (Passwort, Tokens, zweiter Faktor) erscheinen nie.
 * - Verweise auf **andere** Personen und deren Bezeichnungen werden ersetzt («andere Person»), damit der Export nichts
 *   von anderen enthält.
 */
final class PersonalData
{
    public const FORMAT = 'eduksx.glossary.personal-data/1';

    public const OTHER = 'andere Person';

    /** Spaltennamen, die auf ein Konto verweisen. */
    private const REFERENCE = '/^(user_id|actor_id|author_id|target_user_id|responsible_user_id|responsible_proposed_id|deputy_user_id)$|_by_id$/';

    /**
     * Tabellen mit eigener Auswahl: Im Sicherheitsprotokoll des Core steht das Ziel als Art und ID (`target_type`,
     * `target_id`); die Auswahl über {@see self::REFERENCE} fände nur die handelnde Person (#736, Auflage 36).
     */
    private const OWN_SELECTION = ['security_events'];

    /** Bezeichnung einer Person neben ihrem Verweis (gleiche Zeile). */
    private const LABELS = [
        'actor_label' => 'actor_id',
        'author_label' => 'author_id',
        'user_label' => 'imported_by_id',
    ];

    /**
     * Spalten je Tabelle, die auf ein Konto verweisen.
     *
     * @return array<string, list<string>>
     */
    public static function references(): array
    {
        $out = [];
        foreach (DataClasses::MAP as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                if ($table !== 'users' && ! in_array($table, self::OWN_SELECTION, true) && preg_match(self::REFERENCE, $column) === 1) {
                    $out[$table][] = $column;
                }
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $tables = [];
        $tables['users'] = $this->rows('users', DB::table('users')->where('id', $user->id)->get()->all(), $user);
        $tables['organization_invitations'] = $this->rows('organization_invitations',
            DB::table('organization_invitations')->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->get()->all(), $user);
        foreach (self::references() as $table => $columns) {
            $rows = DB::table($table)->where(function ($q) use ($columns, $user): void {
                foreach ($columns as $column) {
                    $q->orWhere($column, $user->id);
                }
            })->get()->all();
            $tables[$table] = $this->rows($table, array_map(fn (object $row): object => self::withoutOthers($table, $row, $user), $rows), $user, $columns);
        }
        $tables['security_events'] = $this->securityEvents($user);
        // Verknüpfungen mit EduKSX-Ident (#185): Core nennt den Verweis `account_id`
        $tables['identity_links'] = $this->rows('identity_links', DB::table('identity_links')->where('account_id', (string) $user->id)->get()->all(), $user);
        $tables['identity_link_blocks'] = $this->rows('identity_link_blocks', array_map(function (object $row): object {
            unset($row->released_to_id);   // dass es ein anderes Konto gibt, erfährt die Person nicht (VK4 d)

            return $row;
        }, DB::table('identity_link_blocks')->where('account_id', (string) $user->id)->get()->all()), $user, ['triggered_by_ids', 'involved_ids']);
        // ohne den Prüfwert, er sagt der Person nichts (#834)
        $tables['identity_link_block_identities'] = $this->rows('identity_link_block_identities', DB::table('identity_link_block_identities')->where('account_id', (string) $user->id)->get(['account_id', 'issuer', 'expires_at'])->all(), $user);
        $tables['identity_link_requests'] = $this->rows('identity_link_requests', DB::table('identity_link_requests')->where('account_id', (string) $user->id)->get(['account_id', 'issuer', 'decision', 'requested_at', 'expires_at'])->all(), $user);
        // Zustimmung zu diesem Konto (VK4 d), ohne Angaben zum bisherigen
        foreach (DB::table('identity_link_requests')->where('target_id', (string) $user->id)->get(['target_id', 'issuer', 'decision', 'requested_at', 'expires_at']) as $row) {
            $tables['identity_link_requests']['rows'] = [...$tables['identity_link_requests']['rows'], ...$this->rows('identity_link_requests', [$row], $user, ['target_id'])['rows']];
        }
        // Zurücksetzen des zweiten Faktors (#894), ohne Prüfwerte; andere Beteiligte sind maskiert
        $tables['account_factor_resets'] = $this->rows('account_factor_resets', DB::table('account_factor_resets')->where('account_id', (string) $user->id)
            ->get(['account_id', 'status', 'requested_by_id', 'confirmed_by_id', 'reset_at', 'expires_at', 'created_at'])->all(), $user, ['requested_by_id', 'confirmed_by_id']);
        $tables['ident_reconciliation_marks'] = $this->rows('ident_reconciliation_marks', DB::table('ident_reconciliation_marks')->where('account_id', (string) $user->id)->get()->all(), $user, ['confirmed_by_ids']);
        // Zuweisungen aus dem Rollenmodell des Core, auch ruhende (#186, MX6): Der Core nennt den Verweis `subject`
        foreach (['access_assignments', 'access_platform_assignments'] as $table) {
            if (Schema::hasTable($table)) {
                $tables[$table] = $this->rows($table, DB::table($table)->where('subject', (string) $user->id)->get()->all(), $user,
                    ['substitute_for', 'requested_by_id', 'decided_by_id', 'ended_by_id', 'sighted_by_id', 'created_by_id', 'updated_by_id']);
            }
        }
        $ident = IdentLogin::references($user);
        $tables = array_filter($tables, fn (array $t): bool => $t['rows'] !== []);
        ksort($tables);

        return [
            'format' => self::FORMAT,
            'created_at' => now()->utc()->toIso8601ZuluString(),
            'module' => 'glossary',
            'subject' => ['id' => $user->id, 'email' => $user->email],
            'note' => 'Alle Daten des Kontos im Glossary (Auskunft und Datenherausgabe). Verweise auf andere Personen sind ersetzt.'
                .($ident['unlinked'] ? ' Einträge des Sicherheitsprotokolls aus einer früheren, gelösten Verknüpfung mit EduKSX-Ident können fehlen.' : '')
                .($ident['ambiguous'] ? ' Das Konto war zeitweise mit mehreren Konten bei EduKSX-Ident verknüpft. Handlungen aus dieser Zeit lassen sich nicht eindeutig einer Person zuordnen.' : '')
                .(AccountManager::isReplaced($user) ? ' Das Konto wurde durch ein neues ersetzt; seine E-Mail-Adresse ist darum gelöscht und durch einen Platzhalter ersetzt. Einladungen an die frühere Adresse fehlen hier.' : ''),
            'tables' => $tables,
        ];
    }

    /**
     * Einträge des Sicherheitsprotokolls, in denen die Person handelt oder Ziel ist. Handelnde andere Personen und
     * andere Konten als Ziel werden ersetzt, ihre Pseudonyme fallen weg (#736, Auflage 36).
     *
     * @return array{purpose: ?string, labels: array<string, string>, rows: list<array<string, mixed>>}
     */
    private function securityEvents(User $user): array
    {
        $id = strtolower((string) $user->id);
        // Mit Ident nennen Einträge das Konto oder die Kennung aus Ident, handelnd in den Angaben (`by`) (Core #434)
        $subjects = IdentLogin::references($user)['subjects'];
        $rows = DB::table('security_events')
            ->where(fn ($q) => $q->where('actor_id', $id)->orWhereIn('details->by', $subjects)
                ->orWhere(fn ($t) => $t->where('target_type', 'account')->whereIn('target_id', [$id, ...$subjects])))
            ->orderBy('id')->get()->all();
        foreach ($rows as $row) {
            unset($row->actor_salt, $row->target_salt);   // nur technisch, sagt der Person nichts (Auflage 118)
            if ($row->actor_id !== null && $row->actor_id !== $id) {
                $row->actor_id = self::OTHER;
                $row->actor_ref = null;
            }
            if (($row->target_type ?? null) === 'account' && $row->target_id !== null && ! in_array($row->target_id, [$id, ...$subjects], true)) {
                $row->target_id = self::OTHER;
                $row->target_ref = null;
            }
        }

        return $this->rows('security_events', $rows, $user);
    }

    /**
     * @param  array<int, object>  $rows
     * @param  list<string>  $references
     * @return array{purpose: ?string, labels: array<string, string>, rows: list<array<string, mixed>>}
     */
    private function rows(string $table, array $rows, User $user, array $references = []): array
    {
        $out = [];
        foreach ($rows as $row) {
            $values = [];
            foreach ((array) $row as $column => $value) {
                $class = CoreDataClasses::of($table, $column);
                if ($class === DataClass::Secret) {
                    continue;
                }
                if ($value !== null && in_array($column, $references, true) && $value !== $user->id) {
                    $value = self::OTHER;
                }
                $values[$column] = $value;
            }
            foreach (self::LABELS as $label => $reference) {
                if (array_key_exists($label, $values) && ($values[$reference] ?? $user->id) === self::OTHER) {
                    $values[$label] = self::OTHER;
                }
            }
            $out[] = $values;
        }
        $labels = [];
        foreach (array_keys($out[0] ?? []) as $column) {
            $labels[$column] = CoreDataClasses::of($table, $column)->label();
        }
        $purpose = Purposes::of($table);

        return [
            'purpose' => $purpose !== null ? Purposes::MAP[$purpose]['purpose'] : null,
            'labels' => $labels,
            'rows' => $out,
        ];
    }

    /**
     * Übergabe von Servicekonten (#821) ohne Angaben zu anderen: weder ihre Konto-ID noch, ob es zu einer vorgeschlagenen Adresse ein geeignetes Konto
     * gibt (P47 Auflage 243). Der eigene Vorschlag bleibt sichtbar.
     */
    private static function withoutOthers(string $table, object $row, User $user): object
    {
        $values = (array) $row;
        if ($table === 'service_accounts' && ($values['responsible_proposed_id'] ?? null) !== $user->id) {
            unset($values['responsible_proposed_id'], $values['responsible_proposed_at'], $values['updated_at']);
        }
        if ($table === 'service_accounts') {   // Sperre der anderen verantwortlichen Person (Core #560)
            unset($values['responsible_locked_since'], $values['responsible_lock_ended_at'], $values['rests_since'], $values['responsible_proposed_as_deputy']);
        }
        if ($table === 'service_account_audit') {
            if ($values['action'] === 'service.responsible_proposed') {
                unset($values['result'], $values['details']);
            } elseif (is_array($details = json_decode((string) $values['details'], true))) {
                $values['details'] = json_encode(array_diff_key($details, ['person' => true, 'previous' => true]), JSON_THROW_ON_ERROR);
            }
        }

        return (object) $values;
    }
}
