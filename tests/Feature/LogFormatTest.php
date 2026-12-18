<?php

namespace Tests\Feature;

use App\Logging\ModuleProcessor;
use DateTimeImmutable;
use EduKSX\Core\Logging\UseEduksxFormat;
use Monolog\Level;
use Monolog\LogRecord;
use Tests\TestCase;

/** Logzeilen nennen Modul und Version (#192, #693): Version kommt aus dem Glossary, das Format aus eduksx/core. */
class LogFormatTest extends TestCase
{
    public function test_logzeile_enthaelt_modul_und_version(): void
    {
        $record = new LogRecord(new DateTimeImmutable, 'stderr', Level::Info, 'Test', [], ['request_id' => 'abc']);

        $text = (new ModuleProcessor)($record);
        $this->assertSame('glossary', $text->extra['module']);
        $this->assertSame((string) config('glossary.version'), $text->extra['version']);

        $json = UseEduksxFormat::shape($text, (string) config('eduksx.module'));
        $this->assertSame('glossary', $json->extra['module']);
        $this->assertSame((string) config('glossary.version'), $json->extra['version']);
        $this->assertSame('abc', $json->extra['request_id']);
    }
}
