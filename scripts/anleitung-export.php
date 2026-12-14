<?php

/**
 * Anleitung und Neuigkeiten als statische Seiten für GitHub Pages (#671, docs/KONZEPT-DOKU.md).
 *
 * Gleicher Inhalt wie in der App (App\Support\Manual), ohne die Anwendung zu starten. Schreibt
 *   site/anleitung/index.html   alle Kapitel, Sprungmarke je Kapitel (#<kapitel>, gleich wie /hilfe/anleitung)
 *   site/anleitung/bilder/      Bildschirmfotos aus hilfe/bilder
 *   site/neuigkeiten/index.html Neuigkeiten je Version in einfacher Sprache
 * Die Suche baut danach Pagefind über site/ (pages.yml); indexiert wird nur der Bereich mit data-pagefind-body.
 *
 * Aufruf: php scripts/anleitung-export.php [Zielordner, Standard site]
 */

use App\Support\Manual;

require __DIR__.'/../vendor/autoload.php';

$root = dirname(__DIR__);
$site = rtrim($argv[1] ?? $root.'/site', '/');
$version = trim((string) @file_get_contents($root.'/VERSION')) ?: 'unbekannt';
$manual = new Manual($root.'/hilfe');

$e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

$page = function (string $title, string $nav, string $body) use ($e, $version): string {
    return <<<HTML
    <!doctype html>
    <html lang="de-CH">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>{$e($title)} – EduKSX-Glossary</title>
      <!-- Erzeugt mit scripts/anleitung-export.php aus hilfe/ – nicht von Hand ändern -->
      <link href="../pagefind/pagefind-ui.css" rel="stylesheet">
      <style>
        body{max-width:52rem;margin:2rem auto;padding:0 1rem;font:16px/1.6 system-ui,sans-serif;color:#1f2933}
        a{color:#0272ad}h1{line-height:1.25}h2{margin-top:2.5rem;padding-top:1rem;border-top:1px solid #d5dbe3}
        nav ul{padding-left:1.25rem}.toc{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(12rem,1fr))}
        .toc h3{margin:.25rem 0;font-size:1rem}.toc ul{margin:0}
        img{max-width:100%;height:auto;border:1px solid #d5dbe3;border-radius:.5rem}
        table{border-collapse:collapse;width:100%;font-size:14px}th,td{border:1px solid #d5dbe3;padding:.3rem .5rem;text-align:left;vertical-align:top}
        .news{border:1px solid #d5dbe3;border-radius:.5rem;padding:0 1rem;margin:1rem 0}
        #suche{margin:1.5rem 0}
        @media (prefers-color-scheme:dark){body{background:#111827;color:#e5e7eb}a{color:#7cc4ef}}
      </style>
    </head>
    <body>
    <p><a href="../index.html">← EduKSX-Glossary</a> · {$nav} · Version {$e($version)}</p>
    <div id="suche"></div>
    <main data-pagefind-body>
    {$body}
    </main>
    <script src="../pagefind/pagefind-ui.js"></script>
    <script>
      // Suche (Pagefind), nur wenn der Index gebaut wurde
      if (window.PagefindUI) new PagefindUI({ element: '#suche', showSubResults: true, showImages: false,
        translations: { placeholder: 'In der Anleitung suchen', zero_results: 'Nichts gefunden zu [SEARCH_TERM]' } });
    </script>
    </body>
    </html>

    HTML;
};

// Anleitung: Inhaltsverzeichnis nach Gruppe, dann alle Kapitel
$chapters = $manual->chapters('bilder/');
$toc = '';
foreach (Manual::GRUPPEN as $key => $label) {
    $items = array_filter($chapters, fn (array $c): bool => $c['gruppe'] === $key);
    if ($items === []) {
        continue;
    }
    $toc .= '<div><h3>'.$e($label).'</h3><ul>';
    foreach ($items as $c) {
        $toc .= '<li><a href="#'.$e($c['id']).'">'.$e($c['titel']).'</a></li>';
    }
    $toc .= '</ul></div>';
}
$body = '<h1>Anleitung</h1><p>So funktioniert das EduKSX-Glossary, Schritt für Schritt. Die gleiche Anleitung steht in '
    .'der App unter «Hilfe».</p><nav aria-label="Inhalt" class="toc" data-pagefind-ignore>'.$toc.'</nav>';
foreach ($chapters as $c) {
    $body .= "\n<section>\n<h2 id=\"".$e($c['id']).'">'.$e($c['titel'])."</h2>\n".$c['html']."</section>\n";
}
@mkdir($site.'/anleitung/bilder', 0777, true);
file_put_contents($site.'/anleitung/index.html', $page('Anleitung', '<a href="../neuigkeiten/">Neuigkeiten</a>', $body));

// Bilder: nur die verwendeten, je Desktop- und Mobil-Fassung
$copied = 0;
foreach ($manual->referencedImages() as $name) {
    foreach (['desktop', 'mobil'] as $variant) {
        $path = $manual->imagePath("{$name}-{$variant}.png");
        if ($path !== null && copy($path, $site."/anleitung/bilder/{$name}-{$variant}.png")) {
            $copied++;
        }
    }
}

// Neuigkeiten je Version
$news = $manual->news('../anleitung/bilder/');
$body = '<h1>Neuigkeiten</h1><p>Was sich mit jeder Version ändert, kurz erklärt.</p>';
foreach ($news as $v => $html) {
    $body .= "\n<section class=\"news\">\n<h2 id=\"v".$e($v).'">Version '.$e($v)."</h2>\n".$html."</section>\n";
}
@mkdir($site.'/neuigkeiten', 0777, true);
file_put_contents($site.'/neuigkeiten/index.html', $page('Neuigkeiten', '<a href="../anleitung/">Anleitung</a>', $body));

printf("%d Kapitel, %d Bilder, %d Versionen mit Neuigkeiten nach %s geschrieben.\n", count($chapters), $copied, count($news), $site);
