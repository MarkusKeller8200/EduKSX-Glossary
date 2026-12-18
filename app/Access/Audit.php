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
     */
    public static function forget(User $user): void
    {
        UserAudit::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
        UserAudit::query()->where('target_user_id', $user->id)->toBase()->update(['target_user_id' => null]);
        ServiceAccountAudit::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
    }
}
