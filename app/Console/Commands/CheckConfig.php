<?php

namespace App\Console\Commands;

use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\System\SystemChecks;
use Illuminate\Console\Command;

/**
 * Konfiguration prüfen (#196): fehlende, unsichere oder widersprüchliche Einstellungen, ohne Werte von Geheimnissen.
 * Exit-Code 1 bei Fehlern, damit Installationsskript und Deployment abbrechen können.
 */
class CheckConfig extends Command
{
    protected $signature = 'glossary:pruefen';

    protected $description = 'Konfiguration der Installation prüfen';

    public function handle(): int
    {
        // Prüfungen aus Core und des Glossary (#740, GlossarySystemChecks)
        $checks = SystemChecks::run();
        $symbol = [SystemCheck::OK => 'ok', SystemCheck::WARNING => 'Warnung', SystemCheck::ERROR => 'FEHLER'];
        $this->table(
            ['Bereich', 'Prüfung', 'Ergebnis', 'Hinweis'],
            array_map(fn (SystemCheck $c): array => [$c->area, $c->name, $symbol[$c->status], $c->hint], $checks),
        );

        if (SystemChecks::hasErrors($checks)) {
            $this->error('Die Konfiguration hat Fehler.');

            return self::FAILURE;
        }
        $this->info('Konfiguration in Ordnung.');

        return self::SUCCESS;
    }
}
