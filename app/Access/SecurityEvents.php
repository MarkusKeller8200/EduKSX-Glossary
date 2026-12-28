<?php

namespace App\Access;

use App\Models\User;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use LogicException;

/**
 * Zuordnung jedes Protokollschlüssels zum Sicherheitsprotokoll des Core (#736, docs/PLAN-SICHERHEITSPROTOKOLL-2026-12.md
 * Abschnitt 4, Schritt 5).
 *
 * `IN`: geht ins Sicherheitsprotokoll, mit Art des Ziels (`account`, `role`, `organization` oder null).
 * `OUT`: geht nicht ins Sicherheitsprotokoll (sonst Verhaltensprotokoll, E33); der Wert nennt, wo der Nachweis bleibt.
 *
 * Freigegeben am 18.12.2026 (Kachel zu #736): Schlüssel aus `IN` schreibt {@see self::record()} ins
 * Sicherheitsprotokoll des Core; `user_audit` wird nicht mehr beschrieben, nur noch gelesen (Altbestand, Variante A).
 * Ein Schlüssel ohne Zuordnung bricht in Tests ab ({@see self::assertKnown()}).
 */
final class SecurityEvents
{
    /** @var array<string, string|null> Schlüssel → Art des Ziels */
    public const IN = [
        // Konto: Sicherheit
        'account.created' => 'account',
        'account.blocked' => 'account',
        'account.unblocked' => 'account',
        'account.deleted' => 'account',
        'account.deletion_scheduled' => 'account',
        'account.deletion_restored' => 'account',
        'account.delete_requested' => 'account',
        'account.processing_restricted' => 'account',
        'account.processing_unrestricted' => 'account',
        'account.processing_reviewed' => 'account',
        'account.processing_review_confirmed' => 'account',
        'account.processing_review_due' => 'account',
        'account.processing_review_overdue' => 'account',
        'account.processing_review_reported' => 'account',
        'account.password' => 'account',
        'account.password_set_on_server' => 'account',
        'account.password_link_requested' => 'account',
        'account.password_reset' => 'account',
        'password.reset_sent' => 'account',
        'account.email_change_requested' => 'account',
        'account.email_changed' => 'account',
        'account.data_exported' => 'account',
        // Zweiter Faktor, Anmeldedienste
        'mfa.enabled' => 'account',
        'mfa.recovery_codes' => 'account',
        'mfa.recovery_used' => 'account',
        'mfa.reset_requested' => 'account',
        'mfa.reset' => 'account',
        'identity.linked' => 'account',
        'identity.unlinked' => 'account',
        // Ident (#185): Abschluss der Anmeldung mit dem eigenen zweiten Faktor (Core schreibt `login.succeeded` schon nach
        // der Antwort von Ident); von Ident gemeldete Sperre oder Löschung, die eine Schutzregel zurückhält
        'login.second_factor' => 'account',
        'account.ident_held' => 'account',
        // Konto aus der ersten Anmeldung (GR9) und sein Ende (GR8)
        'account.ident_created' => 'account',
        'account.ident_ended' => 'account',
        'account.ident_resumed' => 'account',
        'account.ident_restarted' => 'account',
        'account.ident_blocked' => 'account',
        'account.ident_unblocked' => 'account',
        'account.ident_adopted' => 'account',
        // Rollen
        'role.assigned' => 'account',
        'role.revoked' => 'account',
        'role.permissions' => 'role',
        'role.created' => 'role',
        'role.requested' => 'account',
        'role.request_withdrawn' => 'account',
        'role.request_accepted' => 'account',
        'role.request_rejected' => 'account',
        // Grundrechte (RO12 GK8, GK9)
        'rights.refused' => 'account',
        'rights.limit_exceeded' => 'account',
        // Organisation: Rechte und Zugang
        'organization.admin_granted' => 'account',
        'organization.admin_revoked' => 'account',
        'organization.admin_dormant' => 'account',
        'organization.member_blocked' => 'account',
        'organization.member_unblocked' => 'account',
        'organization.member_removed' => 'account',
        'organization.domain' => 'organization',
        'organization.domain_cleared' => 'organization',
        'organization.domain_auto_join' => 'organization',   // nur Altbestand; ersetzt durch domain_suggestion (SG5)
        'organization.domain_suggestion' => 'organization',
        'organization.join_confirmed' => 'account',
        'organization.join_rejected' => 'account',
        // Gründung und Plattform (RO14 SG3, SG6)
        'organization.created' => 'organization',
        'organization.reported' => 'organization',
        'organization.renamed_by_platform' => 'organization',
        'organization.locked' => 'organization',
        'organization.unlocked' => 'organization',
        'organization.verified' => 'organization',
        'organization.tenant' => 'organization',
        'organization.deleted' => 'organization',
        'organization.restored' => 'organization',
        // Zuordnung zu EduKSX-Ident von Hand, mit Anzahl betroffener Konten (#186, MX19)
        'organization.ident_assigned' => 'organization',
        'organization.ident_released' => 'organization',
        // System
        'system.dump' => null,
        'system.restore' => null,
        'system.backup' => null,
        'system.backup.deleted' => null,
        'system.update.requested' => null,
        'system.sessions_ended' => null,   // Notfall: glossary:sitzungen-beenden (#774)
        'audit.cleaned' => null,
        // Umschalten der Rechte auf das Rollenmodell des Core (#682, Auflage 70): System als Akteur
        'access.core_enabled' => null,
        'access.core_switch_changed' => null,
        // Rückweg per Befehl glossary:rechte-zurueck (Auflage 69): je Konto die neu gesetzten Rollen, dann ausgeschaltet
        'access.roles_restored' => null,
        'access.core_disabled' => null,
        // Abgleich: Gegenstellen und Abzüge
        'sync.peer.created' => null,
        'sync.peer.deleted' => null,
        'sync.pulled' => null,
        'sync.synchronized' => null,
    ];

    /** @var array<string, string> Schlüssel → wo der Nachweis bleibt */
    public const OUT = [
        'account.registered' => 'Konto: Zeitpunkt der Registrierung',
        'account.verified' => 'Konto: Zeitpunkt der Bestätigung der Adresse',
        'account.notices_reset' => 'Konto: Hinweise (nur Anzeige)',
        'news.answered' => 'Konto: Einwilligung Neuigkeiten',
        'privacy.acknowledged' => 'Konto: Version und Zeitpunkt der Kenntnisnahme',
        'organization.renamed' => 'Änderungsverlauf (data_changes)',
        'organization.display' => 'Änderungsverlauf (data_changes)',
        'organization.join_requested' => 'Beitrittsanfrage (organization_join_requests)',
        'organization.invited' => 'Einladung (organization_invitations)',
        'organization.invitations' => 'Einladung (organization_invitations)',
        'organization.invitation_revoked' => 'Einladung (organization_invitations)',
        'organization.invited_by_tenant' => 'Einladung (organization_invitations)',
        'organization.joined' => 'Mitgliedschaft (organization_members)',
        'organization.declined' => 'Einladung (organization_invitations)',
        'organization.left' => 'Änderungsverlauf (data_changes)',
        'organization.proposal_confirmed' => 'Vorschlag (proposal_events)',
        'organization.proposal_rejected' => 'Vorschlag (proposal_events)',
        'organization.personal_approved' => 'Änderungsverlauf (data_changes)',
        'organization.personal_rejected' => 'Änderungsverlauf (data_changes)',
        'settings.changed' => 'Änderungsverlauf (data_changes)',
        'system.testmail' => 'Mail-Protokoll (mail_log)',
        'system.mail_retry' => 'Mail-Protokoll (mail_log)',
        'system.mail_forget' => 'Mail-Protokoll (mail_log)',
        'abgleich.run' => 'Ablaufprotokoll des Abgleichs',
    ];

    /**
     * Angaben, die ins Sicherheitsprotokoll dürfen: Schlüssel, Kennzahlen, feste Werte. Namen von Organisationen,
     * Domains, Dateinamen, Gegenstellen und Freitexte fallen weg (Plan Abschnitt 5, P1–P3, P7).
     */
    public const DETAILS = [
        'role', 'right', 'grund', 'an', 'requested', 'permissions', 'permissions_old', 'provider', 'via', 'rolle', 'remaining', 'count', 'self',
        'durch', 'proposal', 'mailer', 'ziel', 'von', 'anlass', 'verschluesselt', 'tabellen', 'zeilen',
        'anonymisiert', 'entfallen', 'konten_behalten', 'version', 'schluessel_neu', 'rows', 'pushed', 'pulled',
        'conflicts', 'errors', 'adressen', 'ziele', 'akteure', 'servicekonten',
        'geschaeft', 'ueberpruefung', 'nachfrist_bis', 'nachfrist_rest',   // eingeschränkte Bearbeitung (#872): Geschäftsnummer ohne Namen, Daten
    ];

    /** Bezeichnung eines Serverbefehls → Auslöser (K7); Namen von Personen stehen nie hier. */
    public const TRIGGERS = [
        RoleManager::SERVER => 'console',
        'Löschfrist' => 'retention',
        'Abgleich' => 'sync',
        'automatisch' => 'automatic',
    ];

    /**
     * Schritt ins Sicherheitsprotokoll schreiben (#736, Schritt 6). Schlüssel aus `OUT` schreiben nichts: Ihr Nachweis
     * bleibt dort, wo `OUT` es nennt.
     *
     * @param  array<mixed>|null  $new  bisherige Angaben; nur {@see DETAILS} und `organization_id` werden übernommen
     * @param  array<mixed>|null  $old
     */
    public static function record(?User $actor, ?User $target, string $action, ?array $new = null, string $result = 'ok', ?string $label = null, ?string $roleId = null, ?array $old = null): void
    {
        self::assertKnown($action);
        if (! self::secured($action)) {
            return;
        }
        $new ??= [];
        $organizationId = isset($new['organization_id']) && is_string($new['organization_id']) ? $new['organization_id'] : null;
        // nur Skalare und Listen von Skalaren, Texte gekürzt (Auflage 40): keine verschachtelten Angaben
        $details = array_filter(array_intersect_key($new, array_flip(self::DETAILS)), self::scalarish(...));
        $details = array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 100) : $v, $details);
        if (isset($old['permissions'])) {
            $details['permissions_old'] = $old['permissions'];
        }
        $labelReason = null;
        if ($actor === null) {
            // «Serverbefehl: <Grund>»: der Teil vor dem Doppelpunkt ist der Auslöser, der Grund geht als Begründung
            // ins Protokoll (der Core maskiert Adressen darin)
            $parts = explode(':', $label ?? RoleManager::SERVER, 2);
            $details['trigger'] = self::TRIGGERS[trim($parts[0])] ?? 'system';
            $labelReason = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : null;
        }
        $reason = isset($new['reason']) && is_string($new['reason']) ? $new['reason'] : $labelReason;
        $targetId = match (self::IN[$action]) {
            'account' => $target?->id,
            'role' => $roleId,
            'organization' => $organizationId,
            default => null,
        };
        SecurityLog::step(
            $action,
            $targetId !== null ? ['type' => (string) self::IN[$action], 'id' => (string) $targetId] : null,
            in_array($result, SecurityLog::RESULTS, true) ? $result : 'failed',
            $organizationId,
            $details,
            $reason,
            $actor !== null ? new Actor('person', (string) $actor->id) : Actor::system(),
        );
    }

    /** Skalar oder Liste von Skalaren (Auflage 40). */
    private static function scalarish(mixed $value): bool
    {
        if (is_array($value)) {
            return array_is_list($value) && array_filter($value, fn ($v) => ! is_scalar($v) && $v !== null) === [];
        }

        return is_scalar($value) || $value === null;
    }

    public static function known(string $action): bool
    {
        return array_key_exists($action, self::IN) || array_key_exists($action, self::OUT);
    }

    public static function secured(string $action): bool
    {
        return array_key_exists($action, self::IN);
    }

    /** In Tests: jeder geschriebene Schlüssel ist zugeordnet (Schritt 5). */
    public static function assertKnown(string $action): void
    {
        if (app()->runningUnitTests() && ! self::known($action)) {
            throw new LogicException("Protokollschlüssel «{$action}» ist in App\\Access\\SecurityEvents nicht zugeordnet (#736).");
        }
    }
}
