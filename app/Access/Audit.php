<?php

namespace App\Access;

use App\Glossary\Journal;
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
    }
}
