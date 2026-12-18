<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserIdentity;
use Carbon\CarbonImmutable;
use EduKSX\Core\Backup\BackupRestore;
use EduKSX\Core\Backup\BackupStore;
use EduKSX\Core\Erasure\ErasureRegister;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Datensicherung über den Core (#741, Etappe 8 aus EduKSX-Core #94): Sicherungen und Wiederherstellen laufen über
 * `eduksx:sicherung` bzw. `eduksx:wiederherstellen`; das Glossary trägt nur seine Teile bei.
 *
 * - Löschregister: jede endgültige Kontolöschung steht mit ID und Grund im Löschregister des Core
 *   ({@see recordAccount()}, nur ID, keine Personendaten).
 * - Nach einer Wiederherstellung löscht {@see eraseAccounts()} die registrierten Konten erneut, über das Modell, damit
 *   dieselben Schritte laufen wie bei jeder Kontolöschung (Journal, Historie, Vorschläge, Organisation, Protokoll).
 *   Deshalb stehen die Tabellen des Glossary nicht in `eduksx.erasure.targets`: Dort löschte der Core nur Zeilen.
 * - {@see afterRestore()} gleicht danach den Sperrstand der Konten mit dem Sicherheitsprotokoll ab (bleibt beim
 *   Zurückspielen im laufenden System) und wendet die Löschfristen an (LOESCHKONZEPT «Nach einer Wiederherstellung»).
 *
 * Alte Sicherungen aus `glossary:dump` (ZIP) bleiben über DumpRestore einspielbar ({@see format()}).
 */
final class CoreBackup
{
    public const FORMAT_CORE = 'core';

    public const FORMAT_LEGACY = 'legacy';

    /** Sperren aus dem Sicherheitsprotokoll, die nach einer Wiederherstellung wieder gelten (jeweils die neueste je Gruppe). */
    public const STATE_ACTIONS = [
        'block' => ['account.blocked' => true, 'account.unblocked' => false],
        'deletion' => ['account.deletion_scheduled' => true, 'account.deletion_restored' => false],
        'restriction' => ['account.processing_restricted' => true, 'account.processing_unrestricted' => false],
    ];

    private const CHUNK = 500;

    public static function register(): void
    {
        ErasureRegister::onApply('account', fn (array $ids): int => self::eraseAccounts($ids));
        BackupRestore::after('glossary', fn (CarbonImmutable $createdAt) => self::afterRestore($createdAt));
    }

    /**
     * Endgültige Löschung eines Kontos festhalten (DB-Standard B3), vor der Löschung. Ohne eingerichtetes Register
     * (EDUKSX_ERASURE_KEY) nichts; ist es eingerichtet, aber nicht beschreibbar, wirft der Aufruf und die Löschung
     * unterbleibt (sie läuft beim nächsten Versuch bzw. Löschlauf erneut).
     *
     * @param  'request'|'retention'|'source'|'withdrawal'  $reason
     */
    public static function recordAccount(string $id, string $reason): void
    {
        if (ErasureRegister::enabled()) {
            ErasureRegister::record('account', $id, $reason);
        }
    }

    /**
     * Rückruf des Löschregisters für die Art `account`: registrierte Konten erneut löschen. Die Kennungen sind IDs des
     * Glossary oder – für Löschungen, die Ident gemeldet hat – das `subject` der Anmeldung mit Ident.
     *
     * @param  list<string>  $ids
     */
    public static function eraseAccounts(array $ids): int
    {
        $userIds = array_values(array_filter($ids, fn (string $id): bool => Str::isUuid($id)));
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $userIds = [...$userIds, ...UserIdentity::query()->where('provider', 'ident')->whereIn('subject', $chunk)
                ->pluck('user_id')->map(fn ($id): string => (string) $id)->all()];
        }

        $count = 0;
        $sessions = (string) config('session.table', 'sessions');
        foreach (array_chunk(array_values(array_unique($userIds)), self::CHUNK) as $chunk) {
            foreach (User::query()->whereIn('id', $chunk)->get() as $user) {
                DB::table($sessions)->where('user_id', $user->id)->delete();
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                $user->delete();   // Hooks wie bei jeder Kontolöschung (User::booted)
                $count++;
            }
        }

        return $count;
    }

    /**
     * Schritt nach dem Zurückspielen (nach dem Löschregister, vor der ersten Anfrage): Sperrstand abgleichen, dann
     * Löschfristen anwenden.
     */
    public static function afterRestore(CarbonImmutable $createdAt): void
    {
        $state = self::reapplyAccountState($createdAt);
        Artisan::call('glossary:loeschfristen');
        Log::warning('glossary.restore.after', ['konten_abgeglichen' => $state, 'sicherung_vom' => $createdAt->toIso8601ZuluString()]);
    }

    /**
     * Sperren, Löschvormerkungen und Einschränkungen der Bearbeitung, die nach der Sicherung gesetzt wurden, wieder
     * herstellen. Massgebend ist je Konto und Gruppe der neueste erfolgreiche Eintrag im Sicherheitsprotokoll seit dem
     * Zeitpunkt der Sicherung. Aufhebungen werden nicht nachgespielt: Das Konto bleibt im strengeren Stand der
     * Sicherung, bis die Verwaltung es wieder freigibt.
     *
     * @return int Anzahl angepasster Konten
     */
    public static function reapplyAccountState(CarbonImmutable $since): int
    {
        if (! Schema::hasTable('security_events') || ! Schema::hasColumn('security_events', 'target_id')) {
            return 0;
        }
        $actions = array_merge(...array_values(array_map('array_keys', self::STATE_ACTIONS)));
        $rows = DB::table('security_events')
            ->where('occurred_at', '>=', $since->utc()->toDateTimeString())
            ->where('target_type', 'account')->whereNotNull('target_id')
            ->whereIn('action', $actions)
            ->where(fn ($q) => $q->whereNull('result')->orWhere('result', 'ok'))
            ->orderBy('occurred_at')->orderBy('id')
            ->get(['action', 'target_id', 'occurred_at', 'actor_id']);

        /** @var array<string, array<string, object>> $latest */
        $latest = [];
        foreach ($rows as $row) {
            foreach (self::STATE_ACTIONS as $group => $map) {
                if (array_key_exists((string) $row->action, $map)) {
                    $latest[(string) $row->target_id][$group] = $row;
                }
            }
        }

        $changed = 0;
        foreach ($latest as $id => $groups) {
            if (! Str::isUuid($id)) {
                continue;
            }
            $user = User::query()->find($id);
            if ($user === null) {
                continue;
            }
            $values = [];
            foreach ($groups as $group => $row) {
                if (self::STATE_ACTIONS[$group][(string) $row->action] !== true) {
                    continue;
                }
                $at = CarbonImmutable::parse((string) $row->occurred_at, 'UTC');
                if ($group !== 'restriction' && $user->status !== 'blocked') {
                    $values['status'] = 'blocked';
                    $values['blocked_at'] = $user->blocked_at ?? $at;
                }
                if ($group === 'deletion' && $user->deletion_scheduled_at === null) {
                    $values['deletion_scheduled_at'] = $at;
                    $values['deletion_scheduled_by_id'] = is_string($row->actor_id) && Str::isUuid($row->actor_id) ? $row->actor_id : null;
                }
                if ($group === 'restriction' && ! $user->is_processing_restricted) {
                    $values['is_processing_restricted'] = true;
                }
            }
            if ($values !== []) {
                $user->forceFill($values)->save();
                DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * Format einer Angabe für `glossary:wiederherstellen`: Kennung bzw. Datei einer Sicherung des Core oder ZIP aus
     * `glossary:dump`. null = unbekannt.
     *
     * @return array{format: string, id: string|null}|null
     */
    public static function format(string $argument): ?array
    {
        if (Str::isUuid($argument)) {
            return ['format' => self::FORMAT_CORE, 'id' => strtolower($argument)];
        }
        $base = basename($argument);
        foreach ([BackupStore::EXTENSION, BackupStore::MANIFEST] as $suffix) {
            if (str_ends_with($base, $suffix) && Str::isUuid(substr($base, 0, -strlen($suffix)))) {
                return ['format' => self::FORMAT_CORE, 'id' => strtolower(substr($base, 0, -strlen($suffix)))];
            }
        }
        if (is_file($argument) && is_readable($argument)) {
            $head = (string) file_get_contents($argument, false, null, 0, 4);
            if ($head === "PK\x03\x04") {
                return ['format' => self::FORMAT_LEGACY, 'id' => null];
            }
        }

        return null;
    }
}
