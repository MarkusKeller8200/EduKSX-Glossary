<?php

namespace App\Access;

use LogicException;

/**
 * Zuordnung jedes Protokollschlüssels zum Sicherheitsprotokoll des Core (#736, docs/PLAN-SICHERHEITSPROTOKOLL-2026-12.md
 * Abschnitt 4, Schritt 5).
 *
 * `IN`: geht ins Sicherheitsprotokoll, mit Art des Ziels (`account`, `role`, `organization` oder null).
 * `OUT`: geht nicht ins Sicherheitsprotokoll (sonst Verhaltensprotokoll, E33); der Wert nennt, wo der Nachweis bleibt.
 *
 * Solange #736 nicht umgeschaltet ist, schreibt `Audit::log()` weiter nach `user_audit`; diese Liste wird vorher
 * vorgelegt. Ein Schlüssel ohne Zuordnung bricht in Tests ab ({@see self::assertKnown()}).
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
        'account.password' => 'account',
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
        // Rollen
        'role.assigned' => 'account',
        'role.revoked' => 'account',
        'role.permissions' => 'role',
        'role.created' => 'role',
        'role.requested' => 'account',
        'role.request_withdrawn' => 'account',
        'role.request_accepted' => 'account',
        'role.request_rejected' => 'account',
        // Organisation: Rechte und Zugang
        'organization.admin_granted' => 'account',
        'organization.admin_revoked' => 'account',
        'organization.member_blocked' => 'account',
        'organization.member_unblocked' => 'account',
        'organization.member_removed' => 'account',
        'organization.domain' => 'organization',
        'organization.domain_cleared' => 'organization',
        'organization.domain_auto_join' => 'organization',
        'organization.tenant' => 'organization',
        'organization.deleted' => 'organization',
        'organization.restored' => 'organization',
        // System
        'system.dump' => null,
        'system.restore' => null,
        'system.backup' => null,
        'system.backup.deleted' => null,
        'system.update.requested' => null,
        'audit.cleaned' => null,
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
        'organization.created' => 'Änderungsverlauf (data_changes)',
        'organization.renamed' => 'Änderungsverlauf (data_changes)',
        'organization.display' => 'Änderungsverlauf (data_changes)',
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
