<?php

namespace App\Http\Controllers;

use App\Console\Commands\AiGuide;
use App\Glossary\ExcelFormat;
use App\Glossary\FieldGuide;
use App\Glossary\Permalink;
use App\Glossary\PublicGlossary;
use App\Models\Role;
use App\Models\Term;
use App\Models\User;
use App\Statistics\Usage;
use App\Support\AppVersion;
use App\Support\DataModel;
use App\Support\Manual;
use App\Support\Settings;
use EduKSX\Core\Spreadsheet\Download;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Öffentliche Seiten ohne Anmeldung (PUB-01). */
class PageController extends Controller
{
    /** Startseite: veröffentlichte Begriffe mit Suche, A–Z und Kategorien (#24). */
    public function home(Request $request, PublicGlossary $glossary): SymfonyResponse
    {
        $user = $this->currentUserOrNull($request);

        return $this->personal(Inertia::render('home', ['begriffe' => $glossary->list($user)])->toResponse($request), $user);
    }

    /**
     * Detailseite eines veröffentlichten Begriffs (Direktlink, PUB-03, PUB-07). Adressen zusammengeführter Begriffe
     * leiten dauerhaft auf den verbleibenden Begriff weiter (#16).
     */
    public function term(Request $request, string $slug, PublicGlossary $glossary): SymfonyResponse
    {
        $user = $this->currentUserOrNull($request);
        $term = $glossary->find($slug, $user);
        if ($term === null) {
            $target = Term::query()->where('slug', $slug)->whereNotNull('merged_into_id')->first()?->mergeTarget();
            abort_if($target === null || $glossary->find($target->slug) === null, 404);

            return redirect("/begriffe/{$target->slug}", 301);
        }
        // Statistik ohne Cookies (#495): Website bzw. aus Erweiterung/Einbindung geöffnet (?via=)
        $channel = Usage::viaChannel($request);
        Usage::hit($channel, $channel === 'web' ? 'term_view' : 'term_open', (string) ($term['code'] ?? $slug), $request);

        return $this->personal(Inertia::render('term', ['begriff' => $term])->toResponse($request), $user);
    }

    /**
     * Permalink /g/{code} (#154, DEC-026): leitet auf die Seite des Begriffs; zusammengeführte Begriffe auf den
     * verbleibenden. Nur veröffentlichte, öffentlich sichtbare Begriffe; sonst 404.
     */
    public function permalink(Request $request, string $code, PublicGlossary $glossary): RedirectResponse
    {
        $normalized = Permalink::normalize($code);
        $term = $normalized === null ? null : Term::query()->where('code', $normalized)->first();
        if ($term !== null && $term->merged_into_id !== null) {
            $term = $term->mergeTarget();
        }
        abort_if($term === null || $glossary->find($term->slug) === null, 404);

        // Kanal für die Statistik weitergeben (#495)
        $via = in_array($request->query('via'), ['erweiterung', 'einbindung'], true) ? '?via='.$request->query('via') : '';

        return redirect("/begriffe/{$term->slug}{$via}", 302);
    }

    /** Angemeldet enthält die Antwort die persönliche Darstellung (DEC-020): nie zwischenspeichern. */
    private function personal(SymfonyResponse $response, ?User $user): SymfonyResponse
    {
        if ($user !== null) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }

    /** Für Entwickler (#155): Einbindung per Script oder <glossary-term>, Daten per API. */
    /** Mit KI recherchieren (#481): Anleitung aus docs/KI-ANLEITUNG.md, Prompt zum Kopieren, Vorlage. */
    public function aiGuide(): Response
    {
        $markdown = AiGuide::forOrigin((string) @file_get_contents(base_path(AiGuide::PATH)), url('/'));

        return Inertia::render('ki-anleitung', [
            // eigene Datei; HTML darin wird entfernt, unsichere Links nicht zugelassen
            'html' => (string) Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
            'prompt' => AiGuide::prompt($markdown),
        ]);
    }

    /** Leere Vorlage mit allen Spalten des Excel-Formats (#481). */
    public function aiTemplate(): SymfonyResponse
    {
        return Download::table('xlsx', ExcelFormat::header(), [], 'glossary-vorlage');
    }

    /** Anleitung als Markdown zum Weitergeben an einen KI-Assistenten (#481). */
    public function aiGuideMarkdown(): SymfonyResponse
    {
        $markdown = AiGuide::forOrigin((string) @file_get_contents(base_path(AiGuide::PATH)), url('/'));

        return response($markdown, 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    public function developers(DataModel $model): Response
    {
        $manifest = json_decode((string) @file_get_contents(public_path('embed/manifest.json')), true);

        return Inertia::render('developers', [
            'origin' => rtrim(url('/'), '/'),
            // MCP-Server (#261): nur anzeigen, wenn eingeschaltet
            'mcp' => Settings::bool('mcp.enabled') ? url('/mcp') : null,
            'einbindung' => is_array($manifest) ? [
                'version' => (string) ($manifest['version'] ?? ''),
                'datei' => (string) ($manifest['file'] ?? ''),
                'neueste' => (string) ($manifest['latest'] ?? ''),
                'integrity' => (string) ($manifest['integrity'] ?? ''),
            ] : null,
            // Datenmodell (#170): Tabellen, ER-Diagramm, SQL-Script zum Herunterladen
            'datenmodell' => $model->tables(),
            'diagramm' => $model->mermaid(),
            // Browsererweiterung (#385): ZIP am neuesten Release, gebaut von .github/workflows/extension.yml
            'erweiterung' => self::extensionLinks(),
        ]);
    }

    /**
     * Download der Browsererweiterung (#385) am neuesten Release des Quellcodes; leer, wenn keine Adresse eingestellt
     * ist oder sie nicht auf GitHub zeigt.
     *
     * @return array{download: string, releases: string}|null
     */
    private static function extensionLinks(): ?array
    {
        $base = rtrim(Settings::string('links.source_url'), '/');
        if (preg_match('#^https://github\.com/[^/]+/[^/]+$#', $base) !== 1) {
            return null;
        }

        return [
            'download' => $base.'/releases/latest/download/eduksx-glossary-extension.zip',
            'releases' => $base.'/releases/latest',
        ];
    }

    /** Datenmodell als SQL-Script (#170), nur Struktur. */
    public function schemaSql(DataModel $model): SymfonyResponse
    {
        return response($model->sql(), 200, [
            'Content-Type' => 'application/sql; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="eduksx-glossary-datenmodell.sql"',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /** Hilfe: Felder eines Begriffs (#135). */
    public function help(Request $request, ?string $start = null): Response
    {
        // Reiter je Rolle (#166): Admin und Developer nur mit dieser Rolle
        $roles = $this->currentUserOrNull($request)?->roleKeys() ?? [];
        $developer = in_array(Role::DEVELOPER, $roles, true);
        $tabs = array_filter(FieldGuide::TABS, fn (string $label, string $key): bool => match ($key) {
            'admin' => $developer || in_array(Role::ADMIN, $roles, true),
            'developer' => $developer,
            default => true,
        }, ARRAY_FILTER_USE_BOTH);

        $fields = array_map(fn (array $f): array => $f + ['tab' => FieldGuide::GROUP_TABS[$f['gruppe']] ?? 'benutzer'], FieldGuide::FIELDS);

        // Anleitung (#671) als erster Reiter, für alle sichtbar
        $tabs = ['anleitung' => 'Anleitung'] + $tabs;
        $manual = new Manual;

        return Inertia::render('help', [
            'reiter' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($tabs), array_values($tabs)),
            'start' => $start,
            'anleitung' => [
                'gruppen' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys(Manual::GRUPPEN), array_values(Manual::GRUPPEN)),
                'kapitel' => array_map(fn (array $c): array => array_diff_key($c, ['routen' => true]), $manual->chapters()),
            ],
            // Felder gehören zu den Reitern Gast/Benutzer, Organisations-Admin und Moderator (immer sichtbar)
            'felder' => array_values($fields),
            'weiteres' => array_values(array_filter(FieldGuide::EXTRAS, fn (array $e): bool => isset($tabs[$e['tab']]))),
        ]);
    }

    /** Anleitung (#671): Hilfe mit geöffnetem Reiter «Anleitung»; das Kapitel wählt die Sprungmarke im Browser. */
    public function manual(Request $request): Response
    {
        return $this->help($request, 'anleitung');
    }

    /** Bild der Anleitung aus hilfe/bilder (nur einfache Dateinamen, siehe Manual::imagePath). */
    public function manualImage(string $datei): SymfonyResponse
    {
        $path = (new Manual)->imagePath($datei);
        abort_if($path === null, 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }

    /** Rechtliches, verwendete Quellprojekte und Drittlizenzen (Prüfstand). */
    public function legals(): Response
    {
        return Inertia::render('legals');
    }

    /** Sitemap für Menschen (#771): alle Seiten nach Rechten, Daten in resources/js/lib/sitemap.ts. */
    public function siteMap(): Response
    {
        return Inertia::render('sitemap');
    }

    /** Impressum (#411): Angaben je Instanz aus den Einstellungen (Administration › Einstellungen › Impressum). */
    public function imprint(): Response
    {
        $email = Settings::string('imprint.email');

        return Inertia::render('imprint', [
            'impressum' => [
                'betreiber' => Settings::string('imprint.operator'),
                'adresse' => Settings::string('imprint.address'),
                'email' => $email,
                'datenschutz' => Settings::string('imprint.privacy_email') ?: $email,
                'register' => Settings::string('imprint.register'),
                'inhalt' => Settings::string('imprint.content'),
            ],
        ]);
    }

    /** Versionshistorie aus CHANGELOG.md (docs/KONZEPT-VERSIONIERUNG.md, #6). */
    public function versions(): Response
    {
        return Inertia::render('versions', [
            'releases' => AppVersion::changelog(),
            // Neuigkeiten in einfacher Sprache je Version (#671), Schlüssel: Version
            'neuigkeiten' => (new Manual)->news(),
        ]);
    }
}
