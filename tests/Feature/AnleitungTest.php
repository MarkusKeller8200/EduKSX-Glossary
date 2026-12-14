<?php

namespace Tests\Feature;

use App\Support\Manual;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Anleitung und Neuigkeiten aus hilfe/ (#671, docs/KONZEPT-DOKU.md). */
class AnleitungTest extends TestCase
{
    /** Seiten ohne eigene Erklärung (Weiterleitungen, Bestätigungen, Fehlerseiten u. ä.). */
    private const OHNE_KAPITEL = ['robots', 'sitemap', 'metrics', 'api.*', 'candidates.*'];

    public function test_kapitel_haben_titel_gruppe_und_eindeutige_kennung(): void
    {
        $chapters = (new Manual)->chapters();
        $this->assertNotEmpty($chapters);
        $ids = array_column($chapters, 'id');
        $this->assertSame(array_unique($ids), $ids, 'Kennung doppelt');
        foreach ($chapters as $c) {
            $this->assertNotSame($c['id'], $c['titel'], "Kapitel {$c['id']}: Titel fehlt");
            $this->assertArrayHasKey($c['gruppe'], Manual::GRUPPEN);
            $this->assertStringNotContainsString('DEC-', $c['html'], "Kapitel {$c['id']}: keine Entscheid-Nummern");
            $this->assertDoesNotMatchRegularExpression('/\bgratis\b/i', $c['html'], "Kapitel {$c['id']}: «kostenlos» statt «gratis»");
            $this->assertStringNotContainsString('ß', $c['html'], "Kapitel {$c['id']}: «ss» statt «ß»");
        }
    }

    public function test_routenmuster_treffen_bestehende_routen(): void
    {
        $names = $this->routeNames();
        foreach ((new Manual)->routeMap() as $id => $patterns) {
            foreach ($patterns as $pattern) {
                $this->assertNotEmpty(
                    array_filter($names, fn (string $n): bool => fnmatch($pattern, $n)),
                    "Kapitel {$id}: Route «{$pattern}» gibt es nicht",
                );
            }
        }
    }

    /** Jede eigene Seite (GET mit Namen, Controller der Anwendung) führt die Hilfe-Schaltfläche zu einem Kapitel. */
    public function test_jede_seite_hat_ein_kapitel(): void
    {
        $manual = new Manual;
        $missing = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $name = $route->getName();
            $own = str_starts_with($route->getActionName(), 'App\\Http\\Controllers\\');
            if ($name === null || ! $own || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            foreach (self::OHNE_KAPITEL as $pattern) {
                if (fnmatch($pattern, $name)) {
                    continue 2;
                }
            }
            if ($manual->chapterFor($name) === null) {
                $missing[] = $name;
            }
        }
        $this->assertSame([], $missing, 'Seiten ohne Kapitel der Anleitung (Kopf «routen:» ergänzen)');
    }

    /** Links in Kapiteln und Neuigkeiten: Sprungmarken auf vorhandene Kapitel, eigene Seiten erreichbar, sonst https. */
    public function test_keine_toten_links(): void
    {
        $manual = new Manual;
        $chapters = $manual->chapters();
        $ids = array_column($chapters, 'id');
        $texts = [...array_column($chapters, 'html', 'id'), ...$manual->news()];
        foreach ($texts as $where => $html) {
            preg_match_all('/href="([^"]*)"/', $html, $m);
            foreach ($m[1] as $href) {
                $href = html_entity_decode($href);
                if (str_starts_with($href, '#')) {
                    $this->assertContains(substr($href, 1), $ids, "{$where}: Sprungmarke {$href} gibt es nicht");
                } elseif (str_starts_with($href, '/')) {
                    $this->assertNotSame(404, $this->get($href)->getStatusCode(), "{$where}: Seite {$href} gibt es nicht");
                } else {
                    $this->assertStringStartsWith('https://', $href, "{$where}: Link {$href} nur mit https");
                }
            }
        }
    }

    public function test_bilder_der_anleitung_sind_vorhanden(): void
    {
        $manual = new Manual;
        foreach ($manual->referencedImages() as $name) {
            foreach (['desktop', 'mobil'] as $variant) {
                $this->assertNotNull($manual->imagePath("{$name}-{$variant}.png"), "Bild {$name}-{$variant}.png fehlt (scripts/doku-bilder.mjs)");
            }
        }
    }

    public function test_neuigkeiten_nur_fuer_versionen(): void
    {
        foreach (glob(base_path('hilfe/neuigkeiten/*')) ?: [] as $file) {
            $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+\.md$/', basename($file));
        }
        $news = (new Manual)->news();
        $versions = array_keys($news);
        $sorted = $versions;
        usort($sorted, fn (string $a, string $b): int => version_compare($b, $a));
        $this->assertSame($sorted, $versions, 'neueste zuerst');
    }

    public function test_seiten_zeigen_anleitung_und_neuigkeiten(): void
    {
        $this->get('/hilfe/anleitung')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('help')->where('start', 'anleitung')->has('anleitung.kapitel')->has('anleitung.gruppen', count(Manual::GRUPPEN)));
        $this->get('/versionen')->assertOk()->assertInertia(fn (Assert $p) => $p->has('neuigkeiten'));
        $this->get('/hilfe')->assertInertia(fn (Assert $p) => $p->where('hilfeKapitel', 'versionen-hilfe'));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('hilfeKapitel', 'ueberblick'));
    }

    public function test_bilder_nur_aus_dem_bilderordner(): void
    {
        $name = (new Manual)->referencedImages()[0] ?? null;
        if ($name !== null) {
            $this->get("/hilfe/bilder/{$name}-desktop.png")->assertOk()->assertHeader('Content-Type', 'image/png');
        }
        $this->get('/hilfe/bilder/gibt-es-nicht.png')->assertNotFound();
        $this->get('/hilfe/bilder/..%2F..%2F.env')->assertNotFound();
        $this->assertNull((new Manual)->imagePath('../anleitung/01-ueberblick.md'));
    }

    /** @return list<string> */
    private function routeNames(): array
    {
        return array_values(array_filter(array_map(
            fn (Route $r): ?string => $r->getName(),
            RouteFacade::getRoutes()->getRoutes(),
        )));
    }
}
