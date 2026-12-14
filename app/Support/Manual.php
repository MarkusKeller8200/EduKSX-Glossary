<?php

namespace App\Support;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Anleitung und Neuigkeiten für Benutzer:innen aus dem Ordner hilfe/ (#671, docs/KONZEPT-DOKU.md).
 *
 * Kapitel: hilfe/anleitung/NN-<id>.md mit Kopf (titel, gruppe, routen); die Kennung ist die Sprungmarke.
 * Neuigkeiten: hilfe/neuigkeiten/X.Y.Z.md je Version, in einfacher Sprache.
 * Bilder: im Markdown als bilder/<name>.png; daraus wird ein Bild mit Desktop- und Mobil-Fassung
 * (hilfe/bilder/<name>-desktop.png, <name>-mobil.png aus scripts/doku-bilder.mjs).
 *
 * Bewusst ohne Laravel-Hilfen, damit scripts/anleitung-export.php die Webseite für GitHub Pages mit demselben Code
 * erzeugen kann, ohne die Anwendung zu starten.
 */
final class Manual
{
    /** Gruppen der Kapitel in der Reihenfolge des Inhaltsverzeichnisses. */
    public const GRUPPEN = [
        'alle' => 'Für alle',
        'konto' => 'Mit Konto',
        'redaktion' => 'Redaktion',
        'verwaltung' => 'Verwaltung',
    ];

    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? dirname(__DIR__, 2).'/hilfe', '/');
    }

    /**
     * Alle Kapitel, sortiert nach Dateiname.
     *
     * @param  string  $bilder  Adresse des Bilderordners (App: /hilfe/bilder/, Pages: bilder/)
     * @return list<array{id: string, titel: string, gruppe: string, routen: list<string>, html: string}>
     */
    public function chapters(string $bilder = '/hilfe/bilder/'): array
    {
        $chapters = [];
        foreach ($this->files('anleitung') as $file) {
            if (preg_match('/^\d+-([a-z0-9-]+)\.md$/', basename($file), $m) !== 1) {
                continue;
            }
            [$head, $body] = self::frontMatter((string) file_get_contents($file));
            $chapters[] = [
                'id' => $m[1],
                'titel' => $head['titel'] ?? $m[1],
                'gruppe' => array_key_exists($head['gruppe'] ?? '', self::GRUPPEN) ? $head['gruppe'] : 'alle',
                'routen' => array_values(array_filter(array_map('trim', explode(',', $head['routen'] ?? '')))),
                'html' => $this->html($body, $bilder),
            ];
        }

        return $chapters;
    }

    /** Kennung des Kapitels, das die Seite mit diesem Routennamen erklärt (Sprungmarke der Hilfe-Schaltfläche). */
    public function chapterFor(?string $route): ?string
    {
        if ($route === null || $route === '') {
            return null;
        }
        foreach ($this->routeMap() as $id => $patterns) {
            foreach ($patterns as $pattern) {
                if (fnmatch($pattern, $route)) {
                    return $id;
                }
            }
        }

        return null;
    }

    /**
     * Routenmuster je Kapitel, ohne den Text umzuwandeln (wird bei jeder Seite gebraucht).
     *
     * @return array<string, list<string>>
     */
    public function routeMap(): array
    {
        static $cache = [];
        if (isset($cache[$this->root])) {
            return $cache[$this->root];
        }
        $map = [];
        foreach ($this->files('anleitung') as $file) {
            if (preg_match('/^\d+-([a-z0-9-]+)\.md$/', basename($file), $m) === 1) {
                $head = self::frontMatter((string) file_get_contents($file))[0];
                $map[$m[1]] = array_values(array_filter(array_map('trim', explode(',', $head['routen'] ?? ''))));
            }
        }

        return $cache[$this->root] = $map;
    }

    /**
     * Neuigkeiten je Version (Schlüssel: Version), neueste zuerst.
     *
     * @return array<string, string>
     */
    public function news(string $bilder = '/hilfe/bilder/'): array
    {
        $news = [];
        foreach ($this->files('neuigkeiten') as $file) {
            if (preg_match('/^(\d+\.\d+\.\d+)\.md$/', basename($file), $m) === 1) {
                $news[$m[1]] = $this->html(self::frontMatter((string) file_get_contents($file))[1], $bilder);
            }
        }
        uksort($news, fn (string $a, string $b): int => version_compare($b, $a));

        return $news;
    }

    /** Pfad eines Bildes, nur Dateien aus hilfe/bilder mit einfachem Namen; sonst null. */
    public function imagePath(string $name): ?string
    {
        if (preg_match('/^[a-z0-9-]+\.png$/', $name) !== 1) {
            return null;
        }
        $path = $this->root.'/bilder/'.$name;

        return is_file($path) ? $path : null;
    }

    /**
     * Bilder, auf die Kapitel und Neuigkeiten verweisen (Name ohne -desktop/-mobil), für den Test auf fehlende Dateien.
     *
     * @return list<string>
     */
    public function referencedImages(): array
    {
        $names = [];
        foreach ([...$this->files('anleitung'), ...$this->files('neuigkeiten')] as $file) {
            preg_match_all('/\]\(bilder\/([a-z0-9-]+)\.png\)/', (string) file_get_contents($file), $m);
            $names = [...$names, ...$m[1]];
        }

        return array_values(array_unique($names));
    }

    /** @return list<string> */
    private function files(string $folder): array
    {
        $files = glob($this->root.'/'.$folder.'/*.md') ?: [];
        sort($files);

        return $files;
    }

    /**
     * Kopf zwischen zwei Zeilen «---» (nur «schlüssel: wert») und Text danach.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private static function frontMatter(string $text): array
    {
        if (preg_match('/\A---\R(.*?)\R---\R?(.*)\z/s', $text, $m) !== 1) {
            return [[], $text];
        }
        $head = [];
        foreach (preg_split('/\R/', $m[1]) ?: [] as $line) {
            if (preg_match('/^([a-z]+):\s*(.*)$/', $line, $kv) === 1) {
                $head[$kv[1]] = trim($kv[2]);
            }
        }

        return [$head, $m[2]];
    }

    /** Eigener Inhalt aus dem Repository; HTML darin wird trotzdem entfernt, unsichere Links nicht zugelassen. */
    private function html(string $markdown, string $bilder): string
    {
        $html = (string) (new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]))->convert($markdown);

        // bilder/<name>.png → Mobil-Fassung für schmale Bildschirme, Desktop-Fassung sonst
        return (string) preg_replace_callback(
            '/<img src="bilder\/([a-z0-9-]+)\.png" alt="([^"]*)" \/>/',
            fn (array $m): string => '<picture>'
                .'<source media="(max-width: 640px)" srcset="'.$bilder.$m[1].'-mobil.png" />'
                .'<img src="'.$bilder.$m[1].'-desktop.png" alt="'.$m[2].'" loading="lazy" />'
                .'</picture>',
            $html,
        );
    }
}
