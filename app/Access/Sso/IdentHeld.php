<?php

namespace App\Access\Sso;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Audit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Von Ident gemeldete Sperren und Löschungen, die eine Schutzregel zurückhält (#185): letztes Konto der Verwaltung oder
 * eingeschränkte Bearbeitung. Der Betrieb sieht sie im Protokoll und auf der Systemseite und entscheidet.
 */
final class IdentHeld
{
    public const ACTION = 'account.ident_held';

    public const LOCK = 'sperre';

    public const DELETE = 'loeschung';

    /** Zurückgehaltene Meldung festhalten, höchstens einmal je Konto, Art und Tag (Ident wiederholt die Zustellung). */
    public static function report(string $accountId, string $kind): void
    {
        $user = User::query()->find($accountId);
        if ($user === null) {
            return;
        }
        // Eine zurückgehaltene Löschung sperrt das Konto trotzdem, ausser es ist das letzte der Verwaltung
        if ($kind === self::DELETE) {
            try {
                app(AccountManager::class)->blockByIdent($user);
            } catch (AccessDenied) {
                // bleibt aktiv, damit die Verwaltung zugänglich bleibt
            }
        }
        Log::error('glossary.ident.held', ['anlass' => $kind]);
        $known = DB::table('security_events')->where('action', self::ACTION)->where('target_id', $accountId)
            ->where('occurred_at', '>=', now()->subDay()->utc()->toDateTimeString())->pluck('details')
            ->contains(fn ($details): bool => self::kind($details) === $kind);
        if (! $known) {
            Audit::log(null, $user, self::ACTION, ['anlass' => $kind, 'grund' => $user->is_processing_restricted ? 'eingeschraenkt' : 'letztes_konto'], 'denied');
        }
    }

    /**
     * Konten, bei denen eine Meldung noch offen ist: Löschung bei bestehendem Konto, Sperre bei aktivem Konto.
     *
     * @return array<string, string> Konto-ID → Art (Löschung vor Sperre)
     */
    public static function open(): array
    {
        $rows = DB::table('security_events')->where('action', self::ACTION)->whereNotNull('target_id')->get(['target_id', 'details']);
        $status = User::query()->toBase()->whereIn('id', $rows->pluck('target_id')->unique()->all())->pluck('status', 'id');

        $open = [];
        foreach ($rows as $row) {
            $id = (string) $row->target_id;
            $kind = self::kind($row->details);
            $state = $status[$id] ?? null;
            if ($state !== null && $kind === self::DELETE) {
                $open[$id] = self::DELETE;
            } elseif ($state === 'active' && $kind === self::LOCK) {
                $open[$id] ??= self::LOCK;
            }
        }

        return $open;
    }

    private static function kind(mixed $details): ?string
    {
        $decoded = is_string($details) ? json_decode($details, true) : null;

        return is_array($decoded) && is_string($decoded['anlass'] ?? null) ? $decoded['anlass'] : null;
    }
}
