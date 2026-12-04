<?php

namespace App\Console\Commands;

use App\Candidates\AiResearcher;
use Illuminate\Console\Command;
use RuntimeException;

/** KI-Recherche für Kandidaten (#605): wöchentlich, siehe AiResearcher. */
class AiResearch extends Command
{
    protected $signature = 'glossary:ki-recherche {--limit= : höchstens so viele Kandidaten} {--probelauf : nur anzeigen, nichts einreichen}';

    protected $description = 'Bestbewertete Kandidaten mit Fundstelle per KI recherchieren und als Vorschlag einreichen';

    public function handle(AiResearcher $researcher): int
    {
        try {
            $rows = $researcher->run($this->option('limit') !== null ? (int) $this->option('limit') : null, (bool) $this->option('probelauf'));
        } catch (RuntimeException $e) {
            $this->warn($e->getMessage());

            return self::SUCCESS;   // aus oder nicht eingerichtet: kein Fehler im Zeitplan
        }
        foreach ($rows as $r) {
            $this->line("{$r['wort']}: {$r['ergebnis']}".($r['vorschlag'] !== null ? " (Vorschlag Nr. {$r['vorschlag']})" : ''));
        }
        $this->info(count($rows).' Kandidaten bearbeitet.');

        return self::SUCCESS;
    }
}
