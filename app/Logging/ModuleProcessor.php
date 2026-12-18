<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Jeder Protokolleintrag nennt Modul und Version (#192); request_id kommt aus eduksx/core (RequestId).
 *
 * Bleibt nach Prüfung in #693: Das JSON-Format von eduksx/core (`UseEduksxFormat`) setzt `module`, aber keine
 * Version, und im Textformat (ohne LOG_FORMAT=json) setzt Core gar nichts. Entfällt, sobald Core die Version liefert.
 */
final class ModuleProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(extra: $record->extra + [
            'module' => 'glossary',
            'version' => (string) config('glossary.version'),
        ]);
    }
}
