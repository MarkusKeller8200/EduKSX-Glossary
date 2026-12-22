<?php

namespace App\Candidates;

/**
 * Antwort des Sprachmodells prüfen (#776, KW11 c und d): festes Format, Längen, Quelle nur aus den Fundstellen, Zitat
 * wörtlich in der genannten Fundstelle. Was nicht besteht, wird verworfen, nie gekürzt oder repariert.
 */
final class AiAnswer
{
    public const MAX_NAME = 200;

    public const MAX_SHORT = 160;

    public const MAX_TEXT = 400;

    private const MAX_CONTENT = 6000;

    /**
     * @param  list<array{url: string, text: string}>  $evidence  genau die Fundstellen, die das Modell erhalten hat
     * @return array{name: string, short: string, url: string, quote: string, reason: string}|null
     */
    public static function parse(string $content, string $word, array $evidence): ?array
    {
        $content = trim($content);
        if (strlen($content) > self::MAX_CONTENT) {
            return null;
        }
        // einzige Nachsicht: das ganze Objekt in einem Codeblock
        if (preg_match('/\A```(?:json)?\s*(\{.*\})\s*```\z/s', $content, $m) === 1) {
            $content = $m[1];
        }
        $data = json_decode($content, true, 4);
        if (! is_array($data) || ($data['belegt'] ?? null) !== true) {
            return null;
        }
        $name = self::text($data['bezeichnung'] ?? null, self::MAX_NAME);
        $short = self::text($data['kurzbeschreibung'] ?? null, self::MAX_SHORT);
        $quote = self::text($data['zitat'] ?? null, self::MAX_TEXT, true);
        $reason = ($data['begruendung'] ?? '') === '' ? '' : self::text($data['begruendung'], self::MAX_TEXT);
        $url = $data['quelle'] ?? null;
        if ($name === null || $short === null || $quote === null || $reason === null || ! is_string($url)) {
            return null;
        }
        if (! self::quoted($quote, $word, $url, $evidence)) {
            return null;
        }

        return ['name' => $name, 'short' => $short, 'url' => $url, 'quote' => $quote, 'reason' => $reason];
    }

    /** Einzeiliger Text ohne Steuerzeichen; ausser im Zitat auch ohne HTML, Adressen und Personenangaben. */
    private static function text(mixed $value, int $max, bool $quote = false): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            return null;
        }
        if ($quote) {
            // muss wörtlich in der Fundstelle stehen, siehe quoted(); Zeilenumbrüche ja, unsichtbare Zeichen nein
            return preg_match('/[\p{Cc}\p{Cf}]/u', (string) preg_replace('/\s+/u', ' ', $value)) === 0 ? $value : null;
        }

        // \p{Cf}: unsichtbare Zeichen, mit denen sich Text verstecken lässt
        $clean = preg_match('/[\p{Cc}\p{Cf}<>]|https?:|www\.|[\p{L}\p{N}-]{2,}\.(?-i:[a-z]{2,})(?!\p{L})/iu', $value) === 0;

        return $clean && ! PersonalHints::in($value) ? $value : null;
    }

    /** @param  list<array{url: string, text: string}>  $evidence */
    private static function quoted(string $quote, string $word, string $url, array $evidence): bool
    {
        $flat = fn (string $s): string => trim((string) preg_replace('/\s+/u', ' ', $s));
        $quote = $flat($quote);
        if ($quote === '' || mb_stripos($quote, $word) === false) {
            return false;   // ein Zitat ohne das Kürzel belegt nichts
        }
        foreach ($evidence as $e) {
            if ($e['url'] === $url && str_contains($flat($e['text']), $quote)) {
                return true;
            }
        }

        return false;
    }
}
