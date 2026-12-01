<?php

namespace App\Curation;

use Illuminate\Http\UploadedFile;
use ZipArchive;

/**
 * Text aus einer hochgeladenen Datei für «Text prüfen» (Einsammeln E1, #434). Die Datei wird nur gelesen, nicht
 * gespeichert: Text (.txt, .md, .csv), Webseite (.html, .htm) und Word (.docx). PDF bewusst nicht – dafür bräuchte es
 * eine zusätzliche Bibliothek; Text aus dem PDF kopieren und einfügen geht immer.
 */
final class FileText
{
    /** @var list<string> */
    public const EXTENSIONS = ['txt', 'md', 'csv', 'html', 'htm', 'docx'];

    /** Höchstgrösse in Kilobyte (Validierung). */
    public const MAX_KB = 5120;

    /** Text der Datei; null, wenn das Format nicht unterstützt wird oder nicht lesbar ist. */
    public static function extract(UploadedFile $file): ?string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if ($path === false || ! in_array($extension, self::EXTENSIONS, true)) {
            return null;
        }

        $text = match ($extension) {
            'docx' => self::docx($path),
            'html', 'htm' => self::html((string) file_get_contents($path)),
            default => (string) file_get_contents($path),
        };
        if ($text === null) {
            return null;
        }
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return trim((string) preg_replace("/[ \t]+/u", ' ', (string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $text))));
    }

    /** Webseite: Skripte und Styles weg, Blöcke als Zeilen, Entitäten aufgelöst. */
    public static function html(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|noscript|template)\b[^>]*>.*?</\1>#is', ' ', $html);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr|/td|/th|/section|/article)\b[^>]*>#i', "$0\n", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Word: Text aus word/document.xml, Absätze als Zeilen. */
    private static function docx(string $path): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return null;
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (! is_string($xml)) {
            return null;
        }
        $xml = (string) preg_replace('#</w:p>#', "\n", $xml);
        $xml = (string) preg_replace('#<w:tab\s*/>#', "\t", $xml);
        $xml = (string) preg_replace('#<w:br\s*/>#', "\n", $xml);

        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
