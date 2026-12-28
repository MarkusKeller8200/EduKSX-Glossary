<?php

namespace App\Support;

use App\Access\Audit;
use App\Models\User;
use EduKSX\Core\System\UpdateCheck;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Aufträge an den Update-Dienst (#177, #178, DEC-027 U3/U4/U9): Die App schreibt nur einen Auftrag nach
 * storage/app/updates/auftrag.json; der Dienst «updater» (docker/compose.updater.yaml) führt ihn aus und meldet
 * Stand und Protokoll in denselben Ordner zurück. Die App selbst hat keinen Zugriff auf Docker.
 */
final class UpdateJobs
{
    /** Steht statt einer Person, wenn die Richtlinie den Auftrag auslöst. */
    private const AUTOMATIC = 'automatisch';

    /** Der Dienst gilt als aktiv, wenn er sich in dieser Zeit gemeldet hat (Sekunden). */
    private const HEARTBEAT = 300;

    /** So lange bleibt ein Eintrag im Protokoll, wie das Sicherheitsprotokoll (Auflage 249). */
    public const RETENTION_YEARS = 1;

    public static function dir(): string
    {
        return storage_path('app/updates');
    }

    /** @return array<string, mixed>|null */
    private static function read(string $file): ?array
    {
        $path = self::dir().'/'.$file;
        if (! is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    /** @return array<string, mixed>|null Stand des Dienstes (stand.json) */
    public static function state(): ?array
    {
        return self::read('stand.json');
    }

    public static function serviceActive(): bool
    {
        $seen = strtotime((string) (self::state()['gemeldet'] ?? ''));

        return $seen !== false && time() - $seen < self::HEARTBEAT;
    }

    /** @return array<string, mixed>|null offener Auftrag */
    public static function pending(): ?array
    {
        return self::read('auftrag.json');
    }

    /** @return list<array<string, mixed>> letzte Einträge des Protokolls, neueste zuerst */
    public static function history(int $limit = 20): array
    {
        $path = self::dir().'/protokoll.jsonl';
        if (! is_file($path)) {
            return [];
        }
        $lines = array_slice(array_filter(explode("\n", (string) file_get_contents($path))), -$limit);
        $entries = [];
        foreach (array_reverse($lines) as $line) {
            $e = json_decode($line, true);
            if (is_array($e)) {
                $entries[] = $e;
            }
        }

        return $entries;
    }

    /**
     * Eintrag ohne die Person, die ihn ausgelöst hat (#766); «automatisch» bleibt stehen.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    public static function withoutPerson(array $entry): array
    {
        return ($entry['angefordert_von'] ?? null) === self::AUTOMATIC ? $entry : ['angefordert_von' => null] + $entry;
    }

    /**
     * Eintrag mit dem Namen der Person statt ihrer Konto-ID (Auflage 249), nur für Personen mit dem Recht darauf.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    public static function withPerson(array $entry): array
    {
        $by = $entry['angefordert_von'] ?? null;
        if ($by === self::AUTOMATIC) {
            return $entry;
        }
        $user = is_string($by) && Str::isUuid($by) ? User::query()->find($by) : null;

        return ['angefordert_von' => $user !== null ? $user->email : 'nicht mehr bekannt'] + $entry;
    }

    /**
     * Einträge nach der Frist entfernen und E-Mail-Adressen aus früheren Versionen sowie IDs gelöschter Konten streichen (Auflage 249). Während eines Auftrags schreibt
     * der Update-Dienst selbst; dann folgt der nächste Lauf.
     *
     * @return int Zahl der entfernten Einträge
     */
    public static function prune(bool $dry = false): int
    {
        $path = self::dir().'/protokoll.jsonl';
        if (! is_file($path) || (self::serviceActive() && (self::pending() !== null || (self::state()['status'] ?? null) === 'laeuft'))) {
            return 0;
        }
        $before = (string) file_get_contents($path);
        $kept = '';
        $removed = 0;
        foreach (array_filter(explode("\n", $before)) as $line) {
            $entry = json_decode($line, true);
            $end = is_array($entry) ? strtotime((string) ($entry['ende'] ?? '')) : false;
            if (! is_array($entry) || $end === false || $end < now()->subYears(self::RETENTION_YEARS)->getTimestamp()) {
                $removed++;

                continue;
            }
            $by = $entry['angefordert_von'] ?? null;
            if ($by !== self::AUTOMATIC && ! (is_string($by) && Str::isUuid($by) && User::query()->whereKey($by)->exists())) {
                $entry['angefordert_von'] = null;
            }
            $kept .= json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
        }
        if ($dry || $kept === $before) {
            return $removed;
        }
        $tmp = $path.'.tmp';
        if (file_put_contents($tmp, $kept) !== strlen($kept)) {
            throw new RuntimeException('Protokoll der Updates nicht beschreibbar.');
        }
        chmod($tmp, 0644);
        clearstatcache(true, $path);
        if (filesize($path) !== strlen($before)) {   // inzwischen kam ein Eintrag dazu
            unlink($tmp);

            return 0;
        }
        rename($tmp, $path);

        return $removed;
    }

    /** Auftrag ablegen; $actor null = automatisch nach Richtlinie. */
    public static function request(?User $actor, string $target, string $reason): void
    {
        if (preg_match('/^\d+\.\d+\.\d+$/', $target) !== 1) {
            throw new InvalidArgumentException('Zielversion ungültig.');
        }
        if (self::pending() !== null) {
            throw new InvalidArgumentException('Es wartet bereits ein Auftrag.');
        }
        if (! is_dir(self::dir())) {
            mkdir(self::dir(), 0775, true);
        }
        $job = [
            'id' => bin2hex(random_bytes(8)),
            'ziel' => $target,
            'von' => (string) config('glossary.version'),
            'anlass' => $reason,
            'angefordert_von' => $actor !== null ? (string) $actor->id : self::AUTOMATIC,
            'am' => now()->toIso8601String(),
        ];
        $tmp = self::dir().'/auftrag.json.tmp';
        file_put_contents($tmp, json_encode($job, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        rename($tmp, self::dir().'/auftrag.json');
        Audit::log($actor, null, 'system.update.requested', ['ziel' => $target, 'von' => $job['von'], 'anlass' => $reason], 'ok', $actor === null ? 'automatisch' : null);
    }

    /**
     * Hinweis auf neue Versionen aus Core (#740): Opt-in je Instanz (EDUKSX_UPDATE_CHECK); die Einstellung
     * «Auf neue Versionen prüfen» schaltet ihn zusätzlich aus.
     *
     * @return array{enabled: bool, installed: string, latest: string|null, newer: bool, kind: string|null, url: string|null}
     */
    public static function status(): array
    {
        self::applySetting();

        return UpdateCheck::status();
    }

    /** Neueste veröffentlichte Version, null wenn aus oder unbekannt. */
    public static function latest(): ?string
    {
        self::applySetting();

        return UpdateCheck::latest();
    }

    private static function applySetting(): void
    {
        if (! Settings::bool('updates.check')) {
            config(['eduksx.system.update_check' => false]);
        }
    }

    /**
     * Zielversion nach der Richtlinie für automatische Updates (#178, Entscheid 12.11.2026: Vorgabe «nur
     * Korrekturen», abschaltbar; nie automatisch über eine Hauptversion). Null = nichts zu tun.
     */
    public static function automaticTarget(string $installed, ?string $latest, string $policy): ?string
    {
        if ($latest === null || $policy === 'aus' || ! version_compare($latest, $installed, '>')) {
            return null;
        }
        $kind = UpdateCheck::kind($installed, $latest);

        return match ($policy) {
            'korrektur' => $kind === 'patch' ? $latest : null,
            'funktion' => $kind !== 'major' ? $latest : null,
            default => null,
        };
    }
}
