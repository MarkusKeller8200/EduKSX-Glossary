<?php

namespace App\Access;

use App\Glossary\Journal;
use App\Models\ServiceAccountAudit;
use App\Models\User;
use App\Models\UserAudit;

/** Kurzform für Einträge im Audit-Protokoll (Konten, Anmeldung, zweiter Faktor). */
final class Audit
{
    /**
     * @param  array<mixed>|null  $new
     */
    public static function log(?User $actor, ?User $target, string $action, ?array $new = null, string $result = 'ok', ?string $label = null): void
    {
        SecurityEvents::assertKnown($action);
        UserAudit::query()->create([
            'actor_id' => $actor?->id,
            'actor_label' => $actor === null ? ($label ?? RoleManager::SERVER) : $label,
            'target_user_id' => $target?->id,
            'action' => $action,
            'new_values' => $new,
            'result' => $result,
        ]);
    }

    /**
     * Kontolöschung (#733, DATENSCHUTZ-VERZEICHNIS): Bezug auf das Konto als Akteur und als Ziel leeren, auch im
     * Protokoll der Servicekonten. Aktion, Zeit und Ergebnis bleiben; als Akteur steht «Gelöschtes Konto».
     *
     * Ausnahme: Der Eintrag «account.deleted» behält die ID als Ziel (nur die ID, LOESCHKONZEPT): Nach einer
     * Wiederherstellung aus einer Sicherung werden damit die seither gelöschten Konten erneut gelöscht (Löschkette).
     */
    public const KEEP_TARGET = ['account.deleted'];

    public static function forget(User $user): void
    {
        UserAudit::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
        UserAudit::query()->where('target_user_id', $user->id)->whereNotIn('action', self::KEEP_TARGET)->toBase()->update(['target_user_id' => null]);
        ServiceAccountAudit::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
    }
}
