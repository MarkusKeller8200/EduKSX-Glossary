<?php

namespace App\Access;

use App\Glossary\Journal;
use App\Models\ServiceAccount;
use App\Models\ServiceAccountAudit;
use App\Models\User;
use App\Models\UserAudit;
use EduKSX\Core\Security\SecurityLog;

/** Kurzform für Einträge im Sicherheitsprotokoll des Core (#736); `user_audit` wird nur noch gelesen (Altbestand). */
final class Audit
{
    /**
     * @param  array<mixed>|null  $new
     */
    public static function log(?User $actor, ?User $target, string $action, ?array $new = null, string $result = 'ok', ?string $label = null): void
    {
        SecurityEvents::record($actor, $target, $action, $new, $result, $label);
    }

    /**
     * Kontolöschung (#733, DATENSCHUTZ-VERZEICHNIS): Bezug auf das Konto als Akteur und als Ziel leeren, auch im
     * Protokoll der Servicekonten. Aktion, Zeit und Ergebnis bleiben; als Akteur steht «Gelöschtes Konto».
     *
     * Ausnahme in `user_audit` (Altbestand): Der Eintrag «account.deleted» behält die ID als Ziel (nur die ID, LOESCHKONZEPT): Nach einer
     * Wiederherstellung aus einer Sicherung werden damit die seither gelöschten Konten erneut gelöscht (Löschkette).
     */
    public const KEEP_TARGET = ['account.deleted'];

    public static function forget(User $user): void
    {
        SecurityLog::forget((string) $user->id);   // Sicherheitsprotokoll des Core: als Akteur und als Ziel (K5)
        UserAudit::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
        UserAudit::query()->where('target_user_id', $user->id)->whereNotIn('action', self::KEEP_TARGET)->toBase()->update(['target_user_id' => null]);
        ServiceAccountAudit::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
        // Übergabe von Servicekonten (#821): offener Vorschlag und Kennung als vorgeschlagene oder bisherige Person
        ServiceAccount::query()->where('responsible_proposed_id', $user->id)->toBase()->update(['responsible_proposed_id' => null, 'responsible_proposed_at' => null, 'responsible_proposed_as_deputy' => false]);
        foreach (['person', 'previous'] as $key) {
            foreach (ServiceAccountAudit::query()->where('details->'.$key, $user->id)->get(['id', 'details']) as $entry) {
                ServiceAccountAudit::query()->whereKey($entry->id)->toBase()->update(['details' => json_encode([$key => null] + ($entry->details ?? []), JSON_THROW_ON_ERROR)]);
            }
        }
    }
}
