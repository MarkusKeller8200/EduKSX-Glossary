<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Sitemap für Menschen (#771, EduKSX-Architektur KONZEPT-MODULVORLAGE §4.5). Vollständigkeit (S7): jede GET-Route mit
 * Seite steht in resources/js/lib/sitemap.ts bzw. in den Menüdaten oder unten in der Ausnahmeliste. Welche Seiten eine
 * Person sieht (S3), prüft resources/js/lib/sitemap.test.ts.
 */
final class SitemapTest extends TestCase
{
    /** Menüdaten und Liste der Seiten ohne Menüpunkt */
    private const SOURCES = [
        'resources/js/lib/sitemap.ts',
        'resources/js/lib/website-nav.ts',
        'resources/js/lib/admin-nav.ts',
    ];

    /** GET-Routen ohne eigene Seite. Neue Einträge nur mit Grund. */
    private const NOT_PAGES = [
        // Suchmaschinen (S5/S6)
        '/robots.txt', '/sitemap.xml',
        // Bilder und Downloads
        '/hilfe/bilder/{datei}', '/mit-ki-recherchieren.md', '/mit-ki-recherchieren/vorlage.xlsx', '/entwickler/datenmodell.sql',
        '/export', '/konto/meine-daten', '/admin/export', '/admin/listen/{list}/export', '/admin/benutzer/{user}/daten',
        // Weiterleitungen: Permalink, Anmeldung mit Microsoft, Bestätigungen aus Mails
        '/g/{code}', '/anmelden/microsoft', '/anmelden/microsoft/rueckkehr', '/anmelden/ident/abbrechen', '/anmelden/ident/abgemeldet',
        '/registrieren/bestaetigen/{user}/{hash}',
        '/konto/email/bestaetigen/{user}/{hash}',
        // Schritte rund um EduKSX-Ident ohne eigenen Einstieg: Hinweis vor dem Anlegen, Link aus der Mitteilung (#185, #186)
        '/konto/anmeldedienste/ident/pruefen',   // Zwischenschritt beim Verknüpfen (#808)
        '/anmelden/ident/konto', '/konto-ruht/{user}/{hash}', '/konto-ruht/{user}/{hash}/uebernehmen',
        // JSON für die Erweiterung und eine Seite
        '/erweiterung/ich', '/admin/system/sync/gegenstellen/{peer}/eintrag',
    ];

    public function test_seite_ist_fuer_alle_offen(): void
    {
        $this->get('/sitemap')->assertOk()->assertInertia(fn (Assert $p) => $p->component('sitemap')->where('auth.user', null));
        $this->actingAs($this->userWithRoles([Role::MODERATOR], 'moderation@example.org'))
            ->get('/sitemap')->assertOk()->assertInertia(fn (Assert $p) => $p->component('sitemap')->has('auth.can'));
    }

    public function test_jede_seite_steht_in_der_sitemap(): void
    {
        $source = $this->source();
        $missing = array_values(array_filter(
            array_diff($this->pages(), self::NOT_PAGES),
            fn (string $uri): bool => ! str_contains($source, "'{$uri}'"),
        ));

        $this->assertSame([], $missing, 'Seiten fehlen in resources/js/lib/sitemap.ts (oder mit Grund als Ausnahme in diesem Test)');
    }

    public function test_jeder_eintrag_hat_eine_route(): void
    {
        preg_match_all("#(?:path|href): '(/[^']*)'#", $this->source(), $found);
        $this->assertNotEmpty($found[1]);

        $this->assertSame([], array_values(array_diff(array_unique($found[1]), $this->pages())), 'Sitemap bzw. Menü nennt Seiten ohne Route');
        $this->assertSame([], array_values(array_diff(self::NOT_PAGES, $this->pages())), 'Ausnahme ohne Route: aus der Liste streichen');
    }

    private function source(): string
    {
        return implode("\n", array_map(fn (string $file): string => (string) file_get_contents(base_path($file)), self::SOURCES));
    }

    /**
     * Adressen aller GET-Routen der Weboberfläche. Seiten aus eduksx/core («Rechte», Bestätigung des zweiten Faktors)
     * haben eine eigene Navigation im Core und gehören nicht zur Oberfläche des Glossary.
     *
     * @return list<string>
     */
    private function pages(): array
    {
        $routes = array_filter(
            RouteFacade::getRoutes()->getRoutes(),
            fn (Route $r): bool => in_array('GET', $r->methods(), true)
                && in_array('web', $r->gatherMiddleware(), true)
                && ! str_starts_with((string) $r->getName(), 'eduksx.')
                && ! str_starts_with($r->uri(), '_'),
        );

        return array_values(array_unique(array_map(fn (Route $r): string => '/'.ltrim($r->uri(), '/'), $routes)));
    }
}
