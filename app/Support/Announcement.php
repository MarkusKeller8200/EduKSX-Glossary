<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Banner zur Ankündigung einer geplanten Wartung (#907, KONZEPT-WARTUNGSSEITE E6): von Hand unter «Einstellungen»
 * eingeschaltet, mit Text, Beginn und Ende. Nach dem Ende verschwindet er von selbst.
 */
final class Announcement
{
    /** Wert eines Feldes `datetime-local`: Ortszeit ohne Zone */
    public const PATTERN = '#^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$#';

    /**
     * Banner, der jetzt gilt; null = keiner.
     *
     * @return array{text: string, bis: string}|null
     */
    public static function current(): ?array
    {
        if (! Settings::bool('announcement.enabled')) {
            return null;
        }
        $text = Settings::string('announcement.text');
        $from = self::time(Settings::string('announcement.from'));
        $until = self::time(Settings::string('announcement.until'));
        $now = CarbonImmutable::now();
        if ($text === '' || $until === null || $now >= $until || ($from !== null && $now < $from)) {
            return null;
        }

        return ['text' => $text, 'bis' => $until->toIso8601String()];
    }

    /**
     * Prüft die Angaben vor dem Speichern zusammen; fehlende Werte gelten wie gespeichert.
     *
     * @param  array<string, mixed>  $values
     */
    public static function check(array $values): void
    {
        if (array_filter(array_keys($values), fn (string $key): bool => str_starts_with($key, 'announcement.')) === []) {
            return;
        }
        $value = fn (string $key): string => trim((string) ($values[$key] ?? Settings::get($key)));
        $times = [];
        foreach (['announcement.from' => 'Beginn', 'announcement.until' => 'Ende'] as $key => $name) {
            $times[$key] = self::time($value($key));
            if ($value($key) !== '' && $times[$key] === null) {
                throw new InvalidArgumentException("Ankündigung: {$name} ist kein gültiges Datum mit Uhrzeit.");
            }
        }
        if ($times['announcement.from'] !== null && $times['announcement.until'] !== null && $times['announcement.until'] <= $times['announcement.from']) {
            throw new InvalidArgumentException('Ankündigung: Das Ende muss nach dem Beginn liegen.');
        }
        if (filter_var($value('announcement.enabled'), FILTER_VALIDATE_BOOL) && ($value('announcement.text') === '' || $times['announcement.until'] === null)) {
            throw new InvalidArgumentException('Ankündigung: Zum Einschalten braucht es einen Text und ein Ende.');
        }
    }

    private static function time(string $value): ?CarbonImmutable
    {
        if (preg_match(self::PATTERN, $value) !== 1) {
            return null;
        }
        $time = CarbonImmutable::parse($value);

        // 31.02. u. ä. rechnet PHP stillschweigend um; die Stunde darf sich bei der Umstellung auf Sommerzeit verschieben
        return $time->format('Y-m-d') === substr($value, 0, 10) ? $time : null;
    }
}
