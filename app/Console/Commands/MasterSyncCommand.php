<?php

namespace App\Console\Commands;

use App\Sync\MasterSync;
use Illuminate\Console\Command;

/** Abgleich mit dem öffentlichen Glossary (Master, #180, A10): stündlich über den Dienst «scheduler». */
class MasterSyncCommand extends Command
{
    protected $signature = 'glossary:abgleich {--neu : Beim Vollstand neu beginnen (z. B. nach einem Wechsel des Masters)}';

    protected $description = 'Begriffe, Kategorien und Herkunft vom öffentlichen Glossary (Master) abgleichen';

    public function handle(MasterSync $sync): int
    {
        if (! MasterSync::available()) {
            $this->info('Kein Abgleich: diese Instanz hat nicht die Rolle «Instanz».');

            return self::SUCCESS;
        }
        if (! MasterSync::enabled()) {
            $this->info('Abgleich ist ausgeschaltet (Administration › Einstellungen › Abgleich mit dem Master).');

            return self::SUCCESS;
        }
        if ($this->option('neu')) {
            MasterSync::reset();
        }
        $result = $sync->run(null);
        $result['ok'] ? $this->info($result['message']) : $this->error($result['message']);

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
