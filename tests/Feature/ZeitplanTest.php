<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\StringInput;
use Tests\TestCase;

/** Zeitplan (#760): Jeder geplante Befehl nimmt seine Angaben an, auch die Befehle aus eduksx/core. */
final class ZeitplanTest extends TestCase
{
    public function test_geplante_befehle_nehmen_ihre_angaben_an(): void
    {
        $commands = $this->commands();
        $this->assertContains('eduksx:debug --expire', $commands);
        $this->assertContains('eduksx:mailprotokoll --prune', $commands);

        foreach ($commands as $line) {
            $name = explode(' ', $line)[0];
            $this->assertArrayHasKey($name, Artisan::all(), "Befehl «{$name}» gibt es nicht");
            $command = Artisan::all()[$name];
            $command->mergeApplicationDefinition();
            $input = new StringInput($line);
            $input->bind($command->getDefinition());   // wirft bei unbekannten Optionen und bei Werten für Schalter
            $input->validate();
        }
    }

    public function test_befristetes_debug_laeuft_ueber_den_zeitplan_ab(): void
    {
        $line = array_values(array_filter($this->commands(), fn (string $c): bool => str_starts_with($c, 'eduksx:debug')))[0];

        $this->assertSame(0, Artisan::call($line));
        $this->assertStringContainsString('beendet', Artisan::output());
    }

    /** @return list<string> Befehle des Zeitplans ohne PHP und artisan */
    private function commands(): array
    {
        $lines = array_filter(array_map(fn (Event $e): ?string => $e->command, app(Schedule::class)->events()));

        return array_values(array_map(fn (string $c): string => (string) preg_replace('/^.*?artisan["\']?\s+/', '', $c), $lines));
    }
}
