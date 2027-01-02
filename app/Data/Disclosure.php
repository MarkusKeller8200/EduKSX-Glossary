<?php

namespace App\Data;

use App\Access\AccountManager;
use App\Models\User;
use EduKSX\Core\Disclosure\DisclosureSection;
use EduKSX\Core\Disclosure\DisclosureSubject;
use EduKSX\Core\Disclosure\PersonalData as CorePersonalData;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * «Meine Daten» über die Auskunft des Core (#961, Core #658): Der Core liefert Passkeys, Verknüpfungen, Rollen, Servicekonten und das
 * Sicherheitsprotokoll, hier stehen das Konto und die Tabellen des Glossary. Nur genannte Felder erscheinen; zu jeder anderen Spalte steht
 * ein Grund. Ein Test hält die Liste vollständig (`assertPersonalDataComplete()`).
 *
 * Die Auskunft durch die Benutzerverwaltung ({@see PersonalData}) bleibt beim Glossary: Die Fassung des Core gilt für eine Organisation und
 * lässt Einträge ohne Organisation weg, Konten des Glossary gehören aber der Plattform.
 */
final class Disclosure
{
    private const TECHNICAL = 'nur technisch';

    private const SELF = 'steht oben in der Auskunft';

    private const CONTENT = 'Inhalt des Glossary, kein Personenbezug';

    public static function register(): void
    {
        foreach (self::sections() as $section) {
            CorePersonalData::register($section);
        }
    }

    public static function download(User $user): JsonResponse
    {
        $data = CorePersonalData::forPerson($user);
        if (AccountManager::isReplaced($user)) {
            $data['hints'][] = 'Das Konto wurde durch ein neues ersetzt; seine E-Mail-Adresse ist darum gelöscht und durch einen Platzhalter ersetzt. Einladungen an die frühere Adresse fehlen hier.';
        }

        return CorePersonalData::response($data, 'glossary-meine-daten');
    }

    /** @return list<DisclosureSection> */
    private static function sections(): array
    {
        $at = ['created_at' => 'Angelegt am', 'updated_at' => 'Geändert am'];

        return [
            self::make('accounts', 'Konto', 'users', ['id'], [
                'name' => 'Name', 'first_name' => 'Vorname', 'last_name' => 'Nachname', 'email' => 'E-Mail-Adresse', 'email_verified_at' => 'E-Mail-Adresse bestätigt am',
                'community_name' => 'Name in der Community', 'function' => 'Funktion', 'institution_type' => 'Art der Einrichtung (bisher)', 'institution_kind' => 'Art der Einrichtung',
                'institution_name' => 'Einrichtung', 'is_unified_municipality' => 'Einheitsgemeinde', 'has_password' => 'Eigenes Passwort gesetzt', 'two_factor_confirmed_at' => 'Zweiter Faktor seit',
                'status' => 'Status', 'blocked_at' => 'Gesperrt am', 'blocked_reason' => 'Grund der Sperre', 'last_login_on' => 'Letzte Anmeldung',
                'privacy_notice_version' => 'Datenschutzerklärung, Version', 'privacy_notice_acknowledged_at' => 'Datenschutzerklärung zur Kenntnis genommen am',
                'has_news_opt_in' => 'Neuigkeiten per E-Mail gewünscht', 'news_answered_at' => 'Frage zu Neuigkeiten beantwortet am', 'inactivity_notice_sent_at' => 'Hinweis vor Löschung wegen Inaktivität am',
                'moderator_notice_seen_at' => 'Hinweis zur Moderation gesehen am', 'deletion_scheduled_at' => 'Löschung vorgemerkt am', 'deletion_scheduled_by_id' => 'Löschung vorgemerkt durch',
                'organization_founding_blocked_until' => 'Keine neue Organisation bis', 'is_from_ident' => 'Konto aus EduKSX-Ident entstanden', 'ident_ended_at' => 'Zugang über EduKSX-Ident beendet am',
                'ident_last_ended_at' => 'Zugang über EduKSX-Ident zuletzt beendet am', 'ident_blocked_at' => 'Durch EduKSX-Ident gesperrt am',
                'is_processing_restricted' => 'Bearbeitung eingeschränkt', 'restriction_case_ref' => 'Einschränkung, Geschäftsnummer', 'restriction_started_at' => 'Einschränkung seit',
                'restriction_review_on' => 'Einschränkung, Überprüfung am', 'restriction_grace_until' => 'Löschung nach der Einschränkung frühestens am', 'restriction_grace_left_days' => 'Verbleibende Tage bis zur Löschung',
                ...$at,
            ], ['platform_id' => self::TECHNICAL, 'two_factor_last_step' => self::TECHNICAL, 'emergency_number' => 'nur bei Notfallkonten, die keiner Person gehören'],
                checked: ['name', 'first_name', 'last_name', 'community_name', 'institution_name'], accountWide: true),
            self::make('account_roles', 'Rollen', 'user_roles', ['user_id'], ['role_id' => 'Rolle'],
                map: fn (array $row): array => ['role_id' => DB::table('roles')->where('id', $row['role_id'])->value('name')] + $row, accountWide: true),
            self::make('sign_in_services', 'Anmeldedienste', 'user_identities', ['user_id'], [
                'provider' => 'Anmeldedienst', 'issuer' => 'Aussteller', 'subject' => 'Kennung beim Anmeldedienst', 'entra_tenant_id' => 'Organisation bei Microsoft', 'last_used_at' => 'Zuletzt verwendet am', ...$at,
            ], checked: ['entra_tenant_id'], accountWide: true),
            self::make('role_requests', 'Bewerbungen für eine Rolle', 'role_requests', ['user_id'], [
                'role' => 'Rolle', 'reason' => 'Begründung', 'status' => 'Status', 'decided_by_id' => 'Entschieden durch', 'decided_at' => 'Entschieden am', 'decision_note' => 'Bemerkung zum Entscheid', ...$at,
            ], accountWide: true),
            self::make('account_log', 'Protokoll zu Konto, Rollen und Organisationen (bis 2026)', 'user_audit', ['actor_id', 'target_user_id'], [
                'actor_id' => 'Handelnde Person', 'actor_label' => 'Anzeigename der handelnden Person', 'target_user_id' => 'Betroffenes Konto', 'action' => 'Aktion', 'old_values' => 'Vorher', 'new_values' => 'Nachher',
                'result' => 'Ergebnis', 'created_at' => 'Zeitpunkt',
            ], ['target_role_id' => self::TECHNICAL, 'event_id' => self::TECHNICAL], others: ['target_user_id'], names: ['actor_label' => 'actor_id'],
                // bei einem anderen oder gelöschten Konto als Ziel können die Werte eine andere Person nennen
                map: fn (array $row, DisclosureSubject $who): array => $row['target_user_id'] !== null && $who->is($row['target_user_id']) ? $row : array_diff_key($row, ['old_values' => true, 'new_values' => true]), platform: true),
            self::make('memberships', 'Mitgliedschaft in einer Organisation', 'organization_members', ['user_id'], [
                'organization_id' => 'Organisation', 'role' => 'Rolle', 'status' => 'Status', 'joined_via' => 'Beigetreten über', 'notice_shown_at' => 'Hinweis gezeigt am', 'admin_dormant_at' => 'Verwaltung ruht seit', ...$at,
            ], ['is_role_granted' => self::TECHNICAL]),
            self::make('join_requests', 'Beitrittsanfragen', 'organization_join_requests', ['user_id'], ['organization_id' => 'Organisation', 'created_at' => 'Angefragt am']),
            self::make('invitations', 'Einladungen an die eigene E-Mail-Adresse', 'organization_invitations', [], [
                'organization_id' => 'Organisation', 'email' => 'E-Mail-Adresse', 'invited_by_id' => 'Eingeladen durch', 'expires_at' => 'Gültig bis', 'created_at' => 'Eingeladen am',
            ], select: fn (Builder $q, DisclosureSubject $who): mixed => $q->whereRaw('lower(email) = (select lower(email) from users where id = ?)', [$who->account])),
            self::make('invitations_sent', 'Versendete Einladungen', 'organization_invitations', ['invited_by_id'], [
                'organization_id' => 'Organisation', 'expires_at' => 'Gültig bis', 'created_at' => 'Eingeladen am',
            ], ['email' => 'Adresse einer anderen Person']),
            self::make('organizations', 'Angelegte oder gelöschte Organisationen', 'organizations', ['created_by_id', 'deleted_by_id'], [
                'name' => 'Name', 'created_by_id' => 'Angelegt durch', 'deleted_by_id' => 'Gelöscht durch', 'deleted_at' => 'Gelöscht am', ...$at,
            ], array_fill_keys(['entra_tenant_id', 'platform_id', 'email_domain', 'is_domain_auto_join', 'is_domain_suggestion', 'verified_at', 'locked_at'], 'Angabe zur Organisation, kein Personenbezug'), checked: ['name'], platform: true),
            self::make('proposals', 'Eigene Vorschläge', 'proposals', ['author_id'], [
                'number' => 'Nummer', 'proposal_type' => 'Art', 'changes' => 'Vorgeschlagene Änderung', 'reason' => 'Begründung', 'status' => 'Status', 'organization_id' => 'Organisation', 'author_label' => 'Anzeigename',
                'resolved_at' => 'Erledigt am', ...$at,
            ], ['term_id' => self::TECHNICAL, 'base_revision' => self::TECHNICAL, 'service_account_id' => self::TECHNICAL, 'result_term_id' => self::TECHNICAL, 'result_revision' => self::TECHNICAL],
                names: ['author_label' => 'author_id'], checked: ['changes']),
            self::make('proposal_steps', 'Eigene Schritte an Vorschlägen', 'proposal_events', ['actor_id'], [
                'event_type' => 'Schritt', 'actor_label' => 'Anzeigename', 'is_by_author' => 'Als Autor/in', 'message' => 'Nachricht', 'created_at' => 'Zeitpunkt',
            ], ['proposal_id' => self::TECHNICAL, 'event_id' => self::TECHNICAL, 'details' => 'kann andere Personen nennen'], names: ['actor_label' => 'actor_id'], platform: true),
            self::make('own_display', 'Meine Darstellung von Begriffen', 'term_user_overrides', ['user_id', 'approved_by_id'], [
                'user_id' => 'Konto', 'abbreviation_override' => 'Abkürzung', 'name_override' => 'Bezeichnung', 'short_description_override' => 'Kurzbeschreibung', 'description_override' => 'Beschreibung', 'aliases_override' => 'Weitere Schreibweisen',
                'approved_by_id' => 'Für die Organisation freigegeben durch', 'approved_at' => 'Freigegeben am', ...$at,
            ], ['term_id' => self::TECHNICAL, 'approved_organization_id' => self::TECHNICAL],
                // die Darstellung einer anderen Person, die dieses Konto freigegeben hat, erscheint ohne ihren Inhalt
                map: fn (array $row, DisclosureSubject $who): array => $who->is($row['user_id']) ? $row : array_diff_key($row, array_flip(['abbreviation_override', 'name_override', 'short_description_override', 'description_override', 'aliases_override'])), accountWide: true),
            self::make('organization_display', 'Darstellung der Organisation, zuletzt geändert', 'term_organization_overrides', ['updated_by_id'], ['organization_id' => 'Organisation', ...$at],
                ['term_id' => self::TECHNICAL, ...array_fill_keys(['abbreviation_override', 'name_override', 'short_description_override', 'description_override', 'aliases_override'], 'Inhalt der Organisation, kein Personenbezug')]),
            self::make('term_changes', 'Verfasste oder freigegebene Fassungen von Begriffen', 'term_revisions', ['author_id', 'approved_by_id'], [
                'revision' => 'Revision', 'change_type' => 'Art der Änderung', 'author_id' => 'Verfasst durch', 'author_label' => 'Anzeigename', 'approved_by_id' => 'Freigegeben durch', 'published_at' => 'Veröffentlicht am', 'created_at' => 'Zeitpunkt',
            ], ['term_id' => self::TECHNICAL, 'snapshot' => self::CONTENT, 'change_set' => self::CONTENT, 'actor_type' => self::TECHNICAL, 'context' => self::TECHNICAL], names: ['author_label' => 'author_id'], platform: true),
            self::make('term_publications', 'Eigene Veröffentlichungen von Begriffen', 'term_publication_events', ['actor_id'], [
                'action' => 'Aktion', 'revision' => 'Revision', 'actor_label' => 'Anzeigename', 'created_at' => 'Zeitpunkt',
            ], array_fill_keys(['term_id', 'publication_release_id', 'merged_into_id', 'actor_type', 'event_id'], self::TECHNICAL), names: ['actor_label' => 'actor_id'], platform: true),
            self::make('releases', 'Veröffentlichte Datenstände', 'publication_releases', ['published_by_id'], ['action' => 'Aktion', 'created_at' => 'Zeitpunkt'],
                ['term_id' => self::TECHNICAL, 'checksum' => self::TECHNICAL, 'term_count' => self::CONTENT], platform: true),
            self::make('term_reviews', 'Geprüfte Begriffe', 'terms', ['reviewed_by_id'], ['code' => 'Code', 'official_name' => 'Bezeichnung', 'reviewed_at' => 'Geprüft am'],
                array_fill_keys(['slug', 'official_abbreviation', 'short_description', 'description', 'note', 'url', 'status', 'is_active', 'valid_from', 'valid_until', 'revision', 'published_revision_id', 'merged_into_id', 'merged_at',
                    'created_at', 'updated_at', 'research_basis', 'review_due_at', 'origin', 'master_revision', 'synced_at', 'is_hidden'], self::CONTENT), checked: ['official_name'], platform: true),
            self::make('candidates', 'Gemeldete oder entschiedene Kandidaten', 'term_candidates', ['reported_by_id', 'decided_by_id'], [
                'word' => 'Wort', 'long_form' => 'Ausgeschrieben', 'status' => 'Status', 'reason' => 'Grund', 'reported_by_id' => 'Gemeldet durch', 'decided_by_id' => 'Entschieden durch', 'decided_at' => 'Entschieden am', ...$at,
            ], ['comments' => 'Bemerkungen können von anderen Personen stammen', ...array_fill_keys(['first_url', 'last_url'], 'Adresse kann von einer anderen Person gemeldet sein'),
                ...array_fill_keys(['normalized', 'kind', 'channel', 'channels', 'term_id', 'count', 'result_term_id', 'last_seen_at', 'evidence', 'researched_at'], self::CONTENT)], platform: true),
            self::make('imports', 'Eigene Importe', 'import_batches', ['imported_by_id'], [
                'user_label' => 'Anzeigename', 'file_name' => 'Dateiname', 'rows' => 'Zeilen', 'created_count' => 'Angelegt', 'updated_count' => 'Geändert', 'error_count' => 'Fehler', 'created_at' => 'Zeitpunkt',
            ], ['format_version' => self::TECHNICAL, 'errors' => self::CONTENT], names: ['user_label' => 'imported_by_id'], checked: ['file_name'], platform: true),
            self::make('duplicates', 'Entscheide zu Doppelten', 'duplicate_decisions', ['decided_by_id'], ['match_type' => 'Art', 'value' => 'Wert', 'created_at' => 'Zeitpunkt'],
                ['signature' => self::TECHNICAL, 'term_ids' => self::TECHNICAL], platform: true),
            ...array_map(fn (array $list): DisclosureSection => self::make('deleted_'.$list[0], 'Gelöschte Einträge der Liste '.$list[1], $list[0], ['deleted_by_id'], ['name' => 'Bezeichnung', 'deleted_at' => 'Gelöscht am'],
                array_fill_keys(['key', 'abbreviation', 'label', 'description', 'url', 'note', 'color', 'sort_order', 'created_at', 'updated_at', 'origin', ...$list[2]], self::CONTENT), checked: ['name'], platform: true), [
                    ['categories', 'Kategorien', ['review_interval_months', 'sponsor_id']],
                    ['sources', 'Herkunft', ['is_watched', 'watch_hash', 'watch_checked_at', 'watch_changed_at', 'watch_status']],
                ]),
            self::make('sync_peers', 'Angelegte Gegenstellen für den Sync', 'sync_peers', ['created_by_id'], ['name' => 'Name', 'url' => 'Adresse', ...$at],
                array_fill_keys(['remote_role', 'base', 'last_pulled_at', 'last_pushed_at', 'last_result'], self::TECHNICAL), checked: ['name'], platform: true),
        ];
    }

    /**
     * @param  list<string>  $person
     * @param  array<string, string>  $fields  Feld → deutsche Bezeichnung
     * @param  array<string, string>  $omitted
     * @param  list<string>  $others
     * @param  array<string, string>  $names
     * @param  list<string>  $checked
     * @param  (\Closure(array<string, mixed>, DisclosureSubject): array<string, mixed>)|null  $map
     * @param  (\Closure(Builder, DisclosureSubject): mixed)|null  $select
     */
    private static function make(string $key, string $label, string $table, array $person, array $fields, array $omitted = [], array $others = [], array $names = [], array $checked = [],
        ?\Closure $map = null, ?\Closure $select = null, bool $platform = false, bool $accountWide = false): DisclosureSection
    {
        // jede Spalte mit dem eigenen Konto: entweder ein Feld oder mit Grund weggelassen
        $omitted += array_fill_keys(array_values(array_diff($person, array_keys($fields))), self::SELF);
        $omitted += array_fill_keys(array_values(array_diff(array_values($names), array_keys($fields), array_keys($omitted))), self::SELF);
        $purpose = Purposes::of($table);

        return new DisclosureSection($key, $label, $table, $person, array_keys($fields), omitted: $omitted, others: $others, names: $names, checked: $checked, terms: $fields,
            purpose: $purpose !== null ? Purposes::MAP[$purpose]['purpose'] : null, platform: $platform, accountWide: $accountWide, select: $select, map: $map);
    }
}
