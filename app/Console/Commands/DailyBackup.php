<?php

namespace App\Console\Commands;

use App\Support\DatabaseDump;
use EduKSX\Core\Backup\BackupCipher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * Tägliche Sicherung (#197, #741): Alias für `eduksx:sicherung --ausloeser=scheduled` des Core – verschlüsselt mit dem
 * öffentlichen Schlüssel des Betriebs, nur in den Umgebungen aus `eduksx.backups.environments`, Ablage unter
 * storage/app/eduksx/sicherungen (Aufbewahrung 30 Tage). Der Dienst «backup» (docker/compose.backup.yaml) sichert sie
 * ausser Haus.
 *
 * Übergang: Ohne EDUKSX_BACKUP_PUBLIC_KEY entsteht wie bisher die lokale Kopie storage/app/backups/taeglich.sqlite,
 * auf PostgreSQL der Dump taeglich.zip (#357), mit Hinweis. Gelingt die Sicherung des Core, entfernt der Befehl diese
 * Kopie (P11 Auflage 61).
 */
class DailyBackup extends Command
{
    protected $signature = 'glossary:sicherung';

    protected $description = 'Tägliche Sicherung der Datenbank (über eduksx:sicherung des Core)';

    public function handle(): int
    {
        if (BackupCipher::configuredKeyValid()) {
            $result = $this->call('eduksx:sicherung', ['--ausloeser' => 'scheduled']);
            if ($result === self::SUCCESS) {
                $this->removeLegacy();
            }

            return $result;
        }
        $this->warn('EDUKSX_BACKUP_PUBLIC_KEY fehlt oder ist ungültig: Übergang mit der bisherigen Kopie (docs/SELBST-HOSTEN.md, «Datensicherung über den Core»).');

        return $this->legacy();
    }

    /**
     * Kopie des Übergangs entfernen, sobald die Sicherung des Core gelingt (P11 Auflage 61): Sie ist unverschlüsselt
     * bzw. nur mit dem Passwort des Dumps geschützt und fiele sonst aus den Fristen der Sicherungen.
     */
    private function removeLegacy(): void
    {
        $removed = 0;
        foreach (['taeglich.sqlite', 'taeglich.sqlite.tmp', 'taeglich.zip', 'taeglich.zip.tmp'] as $name) {
            $file = storage_path('app/backups/'.$name);
            if (is_file($file) && @unlink($file)) {
                $removed++;
            }
        }
        if ($removed > 0) {
            $this->line('Kopie des Übergangs entfernt (storage/app/backups/taeglich.*).');
        }
    }

    /** Bisherige Kopie (#197, #357), nur noch im Übergang ohne öffentlichen Schlüssel des Betriebs. */
    private function legacy(): int
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (DB::connection()->getDriverName() === 'pgsql') {
            return $this->dump($dir);
        }
        if (config('database.default') !== 'sqlite') {
            $this->line('Nur für SQLite und PostgreSQL.');

            return self::SUCCESS;
        }
        $source = (string) config('database.connections.sqlite.database');
        if ($source === '' || $source === ':memory:' || ! is_file($source)) {
            $this->error('Datenbankdatei nicht gefunden.');

            return self::FAILURE;
        }
        $target = $dir.'/taeglich.sqlite';
        $tmp = $dir.'/taeglich.sqlite.tmp';
        @unlink($tmp);
        try {
            // VACUUM INTO über eine eigene Verbindung: vollständige, in sich stimmige Kopie, auch während die App schreibt
            $pdo = new PDO('sqlite:'.$source);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec("VACUUM INTO '".str_replace("'", "''", $tmp)."'");
            rename($tmp, $target);
        } catch (Throwable $e) {
            @unlink($tmp);
            $this->error('Sicherung fehlgeschlagen: '.class_basename($e));

            return self::FAILURE;
        }
        $this->info('Kopie erstellt: storage/app/backups/taeglich.sqlite');

        return self::SUCCESS;
    }

    /**
     * PostgreSQL (#357): Dump im Format von glossary:dump nach taeglich.zip (mit GLOSSARY_DUMP_PASSWORD verschlüsselt);
     * einspielen mit glossary:wiederherstellen.
     */
    private function dump(string $dir): int
    {
        $target = $dir.'/taeglich.zip';
        $tmp = $dir.'/taeglich.zip.tmp';
        @unlink($tmp);
        try {
            $manifest = DatabaseDump::create($tmp, (string) config('glossary.dump_password', ''));
            rename($tmp, $target);
        } catch (Throwable $e) {
            @unlink($tmp);
            $this->error('Sicherung fehlgeschlagen: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info('Dump erstellt: storage/app/backups/taeglich.zip ('.array_sum($manifest['tables']).' Zeilen'.($manifest['encrypted'] ? ', verschlüsselt' : '').')');

        return self::SUCCESS;
    }
}
