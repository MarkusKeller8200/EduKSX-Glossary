<?php

namespace Tests\Unit;

use App\Access\SecurityEvents;
use PHPUnit\Framework\TestCase;

/**
 * Schritt 5 aus docs/PLAN-SICHERHEITSPROTOKOLL-2026-12.md (#736): Jeder Protokollschlüssel ist genau einer Zeile
 * zugeordnet; die Core-Migration zu `role_requests` liegt nie im Glossary (Abschnitt 9).
 */
class SicherheitsprotokollZuordnungTest extends TestCase
{
    private const PREFIXES = 'account|password|role|mfa|identity|organization|system|sync|news|privacy|settings|abgleich|audit';

    public function test_jeder_schluessel_genau_einmal_und_mit_nachweis(): void
    {
        $this->assertSame([], array_values(array_intersect(array_keys(SecurityEvents::IN), array_keys(SecurityEvents::OUT))));
        foreach (SecurityEvents::IN as $action => $target) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $action);
            $this->assertLessThanOrEqual(60, strlen($action));
            $this->assertContains($target, ['account', 'role', 'organization', null], $action);
        }
        foreach (SecurityEvents::OUT as $action => $proof) {
            $this->assertNotSame('', trim($proof), "«{$action}»: Nachweis fehlt");
        }
    }

    public function test_alle_schluessel_im_code_sind_zugeordnet(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app'));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            foreach (file((string) $file->getRealPath()) ?: [] as $line) {
                if (preg_match('/Audit::log\(|->guard\(|guard\(\$|->authorize\(|authorize\(\$|\? \'/', $line) !== 1) {
                    continue;
                }
                preg_match_all("/'((?:".self::PREFIXES.")\.[a-z_.]+)'/", $line, $matches);
                foreach ($matches[1] as $action) {
                    $found[$action] = true;
                }
            }
        }
        $this->assertGreaterThan(40, count($found));
        $missing = array_values(array_filter(array_keys($found), fn (string $a): bool => ! SecurityEvents::known($a)));
        $this->assertSame([], $missing);
    }

    public function test_keine_core_migration_zu_role_requests(): void
    {
        // Die eigene Tabelle (Bewerbung Moderation) entsteht in 2026_11_16_000300; die des Core heisst create_role_requests_table
        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $migration) {
            $this->assertStringNotContainsString('create_role_requests_table', basename($migration));
        }
        // Stufe des Core bleibt aus: keine Rollen für die Vier-Augen-Vergabe konfiguriert (Vorgabe des Core: leer)
        $this->assertStringNotContainsString("'role_requests'", (string) file_get_contents(dirname(__DIR__, 2).'/config/eduksx.php'));
    }
}
