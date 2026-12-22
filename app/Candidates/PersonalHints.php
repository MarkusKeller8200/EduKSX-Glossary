<?php

namespace App\Candidates;

/**
 * Anzeichen für Personendaten in einem Text (#776, KW11 g): E-Mail-Adresse, Telefonnummer, AHV-Nummer, Anrede, Titel oder
 * Funktion mit Name.
 * Grob und lieber zu streng: Eine Fundstelle mit Treffer geht nicht an das Sprachmodell. Namen ohne Anrede erkennt die
 * Prüfung nicht.
 */
final class PersonalHints
{
    private const PATTERNS = [
        // E-Mail-Adresse, auch umschrieben
        '/[\p{L}\p{N}._%+-]+\s?(?:@|[(\[]\s?(?:at|ät)\s?[)\]])\s?[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+/iu',
        // Telefon: Schweiz, danach international
        '/(?<![\d.])\(?(?:\+41|0041|0)[\s\x{A0}]?(?:\(0\))?[\s\x{A0}]?\d{2}\)?[\s\x{A0}.\/-]?\d{3}[\s\x{A0}.-]?\d{2}[\s\x{A0}.-]?\d{2}(?!\d)/u',
        '/(?<![\d.])(?:\+|00)[1-9]\d{0,2}(?:[\s\x{A0}.\/()-]{0,3}\d){7,12}(?!\d)/u',
        // AHV-Nummer
        '/(?<!\d)756[.\s\x{A0}-]?\d{4}[.\s\x{A0}-]?\d{4}[.\s\x{A0}-]?\d{2}(?!\d)/u',
        // Anrede oder Titel mit Name, auch mit Abkürzungen («Dr. phil.») und Namenszusatz («von») dazwischen
        '/(?<!\p{L})(?:Frau|FRAU|Herrn?|HERRN?|Fr\.|Hr\.|Familie|Fam\.|Dr\.|Prof\.)[\s\x{A0}]+(?:\p{L}+\.[\s\x{A0}]*)*(?:(?:von|vom|van|de|di|da|zu|zur)[\s\x{A0}]+)*\p{Lu}[\p{L}\'’-]+/u',
        // Funktion mit Vor- und Nachname
        '/(?<!\p{L})(?:Schulleit|Lehr|Präsident|Rektor|Leit|Sekretär|Beauftragt)(?:er|erin|in|e|en)?[\s\x{A0}]+\p{Lu}\p{Ll}+[\s\x{A0}]+\p{Lu}\p{Ll}+/u',
    ];

    public static function in(string $text): bool
    {
        foreach (self::PATTERNS as $pattern) {
            if (preg_match($pattern, $text) !== 0) {   // auch false (ungültiges UTF-8) gilt als Treffer
                return true;
            }
        }

        return false;
    }

    /**
     * Fundstellen ohne Anzeichen für Personendaten. In der Adresse zählt nur «@», denn Ziffern in Pfaden sehen sonst wie
     * Telefonnummern aus; ein Name im Pfad bleibt unerkannt.
     *
     * @param  array<array-key, array{url: string, text: string}>|null  $evidence
     * @return list<array{url: string, text: string}>
     */
    public static function clean(?array $evidence): array
    {
        $out = [];
        foreach ($evidence ?? [] as $e) {
            if (! self::in($e['text']) && ! str_contains(rawurldecode($e['url']), '@')) {
                $out[] = ['url' => $e['url'], 'text' => $e['text']];
            }
        }

        return $out;
    }
}
