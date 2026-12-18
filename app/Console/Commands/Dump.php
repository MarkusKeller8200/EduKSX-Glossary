<?php

namespace App\Console\Commands;

use App\Access\Audit;
use App\Support\DatabaseDump;
use Illuminate\Console\Command;
use Throwable;

/**
 * Vollständiger Dump der Datenbank (#268) als ZIP mit SQLite-Kopie, allen Tabellen als JSON und Manifest. Passwort über
 * --passwort (Eingabe) oder GLOSSARY_DUMP_PASSWORD; ohne Passwort nur, solange es nicht vorgeschrieben ist.
 */
class Dump extends Command
{
    protected $signature = 'glossary:dump
        {ziel? : ZIP-Datei (Vorgabe: storage/app/backups/dump-<Zeitpunkt>.zip)}
        {--passwort : Passwort abfragen und den Dump verschlüsseln (AES-256)}
        {--anonymisiert : Personendaten nach Datenklasse ersetzen – nur so für dev und test (#313)}';

    protected $description = 'Vollständigen Dump der Datenbank als ZIP schreiben (mit oder ohne Passwort)';

    public function handle(): int
    {
        $target = (string) ($this->argument('ziel') ?: storage_path('app/backups/dump-'.now()->utc()->format('Ymd\THis\Z').'.zip'));
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }

        $password = (string) config('glossary.dump_password', '');
        if ($password === '' && $this->option('passwort')) {
            $password = (string) $this->secret('Passwort für den Dump');
            if ($password !== (string) $this->secret('Passwort wiederholen')) {
                $this->error('Die Passwörter stimmen nicht überein.');

                return self::FAILURE;
            }
        }

        // ausserhalb der Entwicklung nie ein unverschlüsselter Vollabzug (#734, Datenschutzprüfung)
        if ($password === '' && ! $this->option('anonymisiert') && ! DatabaseDump::isDevelopment()) {
            Audit::log(null, null, 'system.dump', ['via' => 'befehl', 'reason' => 'password_required'], 'denied');
            $this->error('Ausserhalb der Entwicklung nur verschlüsselt: --passwort angeben oder GLOSSARY_DUMP_PASSWORD setzen (oder --anonymisiert).');

            return self::FAILURE;
        }

        try {
            $manifest = DatabaseDump::create($target, $password, null, (bool) $this->option('anonymisiert'));
        } catch (Throwable $e) {
            // Protokoll mit festem Grund (#733, #734); die Meldung nur in der Konsole
            Audit::log(null, null, 'system.dump', ['via' => 'befehl', 'reason' => 'dump_failed'], 'failed');
            $this->error('Dump fehlgeschlagen: '.$e->getMessage());

            return self::FAILURE;
        }
        // auch der Befehl auf dem Server wird protokolliert (#734); ohne Pfad der Datei
        Audit::log(null, null, 'system.dump', [
            'via' => 'befehl',
            'verschluesselt' => $manifest['encrypted'],
            'anonymisiert' => $manifest['anonymized'],
            'tabellen' => count($manifest['tables']),
            'zeilen' => array_sum($manifest['tables']),
        ]);

        $this->info('Dump geschrieben: '.$target.($manifest['encrypted'] ? ' (verschlüsselt)' : ' (ohne Passwort)').($manifest['anonymized'] ? ', anonymisiert' : ''));
        $this->table(['Tabelle', 'Zeilen'], array_map(
            fn (string $t, int $n): array => [$t, $n],
            array_keys($manifest['tables']),
            $manifest['tables'],
        ));

        return self::SUCCESS;
    }
}
