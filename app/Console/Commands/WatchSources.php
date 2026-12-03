<?php

namespace App\Console\Commands;

use App\Curation\SourceWatcher;
use Illuminate\Console\Command;

/** Quellen beobachten (#438): täglich, siehe SourceWatcher. */
class WatchSources extends Command
{
    protected $signature = 'glossary:quellen-beobachten';

    protected $description = 'Beobachtete Quellen laden: Änderungen setzen Begriffe fällig, neue Kürzel werden Kandidaten';

    public function handle(SourceWatcher $watcher): int
    {
        $s = $watcher->run();
        $this->info("Geprüft {$s['geprueft']}, geändert {$s['geaendert']}, nicht erreichbar {$s['nicht_erreichbar']}; fällig gesetzt {$s['faellig']}, Kandidaten {$s['kandidaten']}.");

        return self::SUCCESS;
    }
}
