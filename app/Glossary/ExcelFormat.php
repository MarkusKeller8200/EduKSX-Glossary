<?php

namespace App\Glossary;

use App\Enums\Locale;
use App\Enums\ResearchBasis;
use App\Enums\TermStatus;
use App\Models\Category;
use App\Models\Source;
use App\Models\Term;
use App\Models\TermLink;
use Carbon\CarbonImmutable;

/**
 * Excel-Format des Glossary, Version 2 (DEC-020). Grundlage ist der Export des sek-intranet (#13, `Glossary::FIELDS`
 * dort): gleiche Spaltennamen, Mehrfachwerte mit «;», Kategorien/Herkunft als Label, Aktiv als ja/nein, Status als
 * Text. Neu «Alternative Schreibweisen» (gemeinsam freigegeben).
 *
 * Version 1 (Intranet mit «Abkürzung eigene», «Alias eigene», «Bezeichnung eigene», «Intern genutzt in») wird seit
 * 0.12.0 nicht mehr unterstützt (DEC-030): der Import erkennt sie an OLD_COLUMNS und lehnt die Datei ab – ausser beim Vollexport
 * des Intranets (INTRANET_FULL, #85), dort werden diese Spalten ignoriert.
 */
final class ExcelFormat
{
    /** Spaltenname → Feld im Glossary (Reihenfolge wie im Intranet). */
    public const COLUMNS = [
        'Kategorien' => 'categories',
        'Abkürzung offiziell' => 'official_abbreviation',
        'Aliase offiziell' => 'official_aliases',
        'Alternative Schreibweisen' => 'alternative_aliases',
        'Bezeichnung offiziell' => 'official_name',
        'Kurzbeschreibung' => 'short_description',
        'Beschreibung' => 'description',
        'URL' => 'url',
        // Weitere Links (#536): «Titel | URL; URL» – «URL» bleibt der Hauptlink
        'Weitere Links' => 'links',
        'Notiz' => 'note',
        'Herkunft' => 'sources',
        'Status' => 'status',
        'Suchbegriffe' => 'search_terms',
        'Gültig ab' => 'valid_from',
        'Gültig bis' => 'valid_until',
        'Aktiv' => 'is_active',
        // Recherche (#479): «KI-unterstützt», «geprüft» oder leer; der Import setzt höchstens «KI-unterstützt»
        'Recherche' => 'research_basis',
    ];

    /** Version des Formats (Version 1 = Intranet mit eigenen Feldern). */
    public const VERSION = 2;

    /** Spalten des alten Formats (Version 1), nur zum Erkennen. */
    public const OLD_COLUMNS = ['Abkürzung eigene', 'Alias eigene', 'Bezeichnung eigene', 'Intern genutzt in'];

    /**
     * Zusatzspalten des Vollexports des Intranets (#85, sek-intranet#157). Mit diesen Spalten wird die Datei trotz der
     * Spalten aus OLD_COLUMNS angenommen; diese und «Intern genutzt in (Schlüssel)» werden ignoriert (keine Altwerte,
     * DEC-030). «Doppelte geprüft» wird als Entscheid übernommen, «Erstellt»/«Geändert» kommen ins Journal.
     */
    public const INTRANET_FULL = ['Intern genutzt in (Schlüssel)', 'Doppelte geprüft', 'Erstellt', 'Geändert'];

    /** Spalten mit Mehrfachwerten («;»). */
    public const MULTI = ['Kategorien', 'Aliase offiziell', 'Alternative Schreibweisen', 'Herkunft'];

    /** Offizielle Spalten (Recht «edit-official»). */
    public const OFFICIAL = ['Abkürzung offiziell', 'Aliase offiziell', 'Bezeichnung offiziell'];

    /**
     * Spalten des Exports veröffentlichter Daten (#111): Positivliste ohne redaktionelle Notiz, nur Felder aus
     * ApiPresenter::PUBLIC_TERM_FIELDS.
     */
    public const PUBLIC_COLUMNS = [
        'ID', 'Kategorien', 'Abkürzung offiziell', 'Aliase offiziell', 'Alternative Schreibweisen', 'Bezeichnung offiziell',
        'Kurzbeschreibung', 'Beschreibung', 'URL', 'Herkunft', 'Status', 'Suchbegriffe', 'Gültig ab', 'Gültig bis',
        'Aktiv', 'Revision', 'Veröffentlicht',
        // Übersetzungen (#291), Reihenfolge wie translationColumns()
        'Abkürzung (FR)', 'Bezeichnung (FR)', 'Kurzbeschreibung (FR)', 'Beschreibung (FR)',
        'Abkürzung (IT)', 'Bezeichnung (IT)', 'Kurzbeschreibung (IT)', 'Beschreibung (IT)',
        'Abkürzung (EN)', 'Bezeichnung (EN)', 'Kurzbeschreibung (EN)', 'Beschreibung (EN)',
        // Recherche (#479), angehängt: bestehende Auswertungen der Spalten bleiben gültig
        'Recherche',
        // Weitere Links (#536), ebenfalls angehängt
        'Weitere Links',
    ];

    /** Übersetzbare Felder (#282, #291) mit Spaltenname ohne Sprache. */
    public const TRANSLATION_FIELDS = [
        'abbreviation' => 'Abkürzung', 'name' => 'Bezeichnung', 'short_description' => 'Kurzbeschreibung', 'description' => 'Beschreibung',
    ];

    /**
     * Spalten der Übersetzungen (#291), z. B. «Bezeichnung (FR)»: Spaltenname → [Sprache, Feld].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function translationColumns(): array
    {
        $columns = [];
        foreach (Locale::translated() as $locale) {
            foreach (self::TRANSLATION_FIELDS as $field => $label) {
                $columns[$label.' ('.strtoupper($locale).')'] = [$locale, $field];
            }
        }

        return $columns;
    }

    /** @return list<string> */
    public static function header(): array
    {
        return ['ID', ...array_keys(self::COLUMNS), ...array_keys(self::translationColumns())];
    }

    /**
     * Begriff (Arbeitsstand) als Zeile: Spaltenname → Text.
     *
     * @return array<string, string>
     */
    public static function row(Term $term): array
    {
        $term->loadMissing(['categories', 'sources', 'aliases', 'translations', 'links']);
        $list = fn (iterable $items): string => implode('; ', array_map(
            fn (Category|Source $i): string => $i->displayLabel(),
            [...$items],
        ));

        return [
            'ID' => $term->id,
            'Kategorien' => $list($term->categories->sortBy('sort_order')),
            'Abkürzung offiziell' => (string) $term->official_abbreviation,
            'Aliase offiziell' => implode('; ', $term->aliases->where('alias_type', 'official')->pluck('alias')->all()),
            'Alternative Schreibweisen' => implode('; ', $term->aliases->where('alias_type', 'alternative')->pluck('alias')->all()),
            'Bezeichnung offiziell' => (string) $term->official_name,
            'Kurzbeschreibung' => (string) $term->short_description,
            'Beschreibung' => (string) $term->description,
            'URL' => (string) $term->url,
            'Weitere Links' => self::linksText($term->links->map(fn (TermLink $l): array => ['url' => (string) $l->url, 'title' => $l->title])->all()),
            'Notiz' => (string) $term->note,
            'Herkunft' => $list($term->sources->sortBy('sort_order')),
            'Status' => Term::STATUS[$term->status] ?? $term->status,
            'Suchbegriffe' => (string) $term->search_terms,
            'Gültig ab' => (string) $term->valid_from?->toDateString(),
            'Gültig bis' => (string) $term->valid_until?->toDateString(),
            'Aktiv' => $term->is_active ? 'ja' : 'nein',
            'Recherche' => (string) ResearchBasis::tryFrom((string) $term->research_basis)?->label(),
            ...self::translationValues(fn (string $locale, string $field): string => (string) $term->translations->firstWhere('locale', $locale)?->{$field}),
        ];
    }

    /**
     * Werte der Übersetzungsspalten.
     *
     * @param  callable(string, string): string  $value  Sprache, Feld → Text
     * @return array<string, string>
     */
    private static function translationValues(callable $value): array
    {
        $out = [];
        foreach (self::translationColumns() as $column => [$locale, $field]) {
            $out[$column] = $value($locale, $field);
        }

        return $out;
    }

    /**
     * Veröffentlichter Begriff (aus ApiPresenter::terms) als Zeile in der Reihenfolge von PUBLIC_COLUMNS (#111).
     *
     * @param  array<string, mixed>  $term
     * @return list<string>
     */
    public static function publicRow(array $term): array
    {
        $join = fn (mixed $items): string => implode('; ', array_map('strval', (array) $items));
        $labels = fn (mixed $refs): string => implode('; ', array_map(
            fn (mixed $r): string => is_array($r) ? (string) ($r['label'] ?? $r['key'] ?? '') : (string) $r,
            (array) $refs,
        ));
        $status = (string) ($term['status'] ?? '');

        return [
            (string) ($term['id'] ?? ''),
            $labels($term['categories'] ?? []),
            (string) ($term['official_abbreviation'] ?? ''),
            $join($term['official_aliases'] ?? []),
            $join($term['alternative_aliases'] ?? []),
            (string) ($term['official_name'] ?? ''),
            (string) ($term['short_description'] ?? ''),
            (string) ($term['description'] ?? ''),
            (string) ($term['url'] ?? ''),
            $labels($term['sources'] ?? []),
            Term::STATUS[$status] ?? $status,
            $join($term['search_terms'] ?? []),
            (string) ($term['valid_from'] ?? ''),
            (string) ($term['valid_until'] ?? ''),
            ($term['is_active'] ?? true) ? 'ja' : 'nein',
            (string) ($term['revision'] ?? ''),
            substr((string) ($term['published_at'] ?? ''), 0, 10),
            ...array_values(self::translationValues(
                fn (string $locale, string $field): string => (string) (((array) (((array) ($term['translations'] ?? []))[$locale] ?? []))[$field] ?? ''),
            )),
            (string) ResearchBasis::tryFrom((string) ($term['research_basis'] ?? ''))?->label(),
            self::linksText(array_map(fn (mixed $l): array => ['url' => (string) (((array) $l)['url'] ?? ''), 'title' => ((array) $l)['title'] ?? null], (array) ($term['links'] ?? []))),
        ];
    }

    /**
     * Zeile aus Excel → Daten für GlossaryService::save. Nur Spalten, die in der Datei vorkommen.
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    public static function data(array $row): array
    {
        $data = [];
        foreach (self::COLUMNS as $column => $field) {
            if (! array_key_exists($column, $row)) {
                continue;
            }
            $value = trim($row[$column]);
            $data[$field] = match (true) {
                in_array($column, self::MULTI, true) => self::list($value),
                $column === 'Weitere Links' => self::links($value),
                $column === 'Aktiv' => ! in_array(mb_strtolower($value), ['nein', 'n', 'no', '0', 'false', 'falsch'], true),
                $column === 'Status' => $value === '' ? TermStatus::Current->value : (TermStatus::fromAny($value) !== null ? TermStatus::normalize($value) : $value),
                in_array($column, ['Gültig ab', 'Gültig bis'], true) => self::date($value),
                default => $value,
            };
        }
        // Übersetzungen (#291): nur vorhandene Spalten; der Import ergänzt die übrigen aus dem Bestand
        foreach (self::translationColumns() as $column => [$locale, $field]) {
            if (array_key_exists($column, $row)) {
                $data['translation_columns'][$locale][$field] = trim($row[$column]);
            }
        }

        return $data;
    }

    /**
     * Zeile für den Vergleich normalisieren (Leerzeichen, Reihenfolge der Mehrfachwerte, ja/nein, Datum).
     *
     * @param  array<string, string>  $row
     * @return array<string, string>
     */
    public static function normalize(array $row): array
    {
        $out = [];
        foreach (self::COLUMNS as $column => $field) {
            if (! array_key_exists($column, $row)) {
                continue;
            }
            $value = trim($row[$column]);
            if (in_array($column, self::MULTI, true)) {
                $items = self::list($value);
                sort($items);
                $value = implode('; ', $items);
            } elseif ($column === 'Aktiv') {
                $value = self::data([$column => $value])['is_active'] ? 'ja' : 'nein';
            } elseif (in_array($column, ['Gültig ab', 'Gültig bis'], true)) {
                $value = self::date($value);
            } elseif ($column === 'Status') {
                $case = $value === '' ? TermStatus::Current : TermStatus::fromAny($value);
                $value = $case !== null ? $case->label() : $value;
            } elseif ($column === 'Weitere Links') {
                $value = self::linksText(self::links($value));
            } elseif ($column === 'Recherche') {
                $value = ResearchBasis::fromAny($value)?->label() ?? $value;
            }
            $out[$column] = $value;
        }
        foreach (array_keys(self::translationColumns()) as $column) {
            if (array_key_exists($column, $row)) {
                $out[$column] = trim($row[$column]);
            }
        }

        return $out;
    }

    /**
     * Weitere Links aus «Titel | URL; URL; …» (#536). Getrennt wird nur an «;» vor einem Link, damit «;» im Titel
     * bleibt; der Titel ist optional.
     *
     * @return list<array{url: string, title: string|null}>
     */
    public static function links(string $value): array
    {
        $out = [];
        foreach (preg_split('/;\s*(?=(?:[^;|]*\|\s*)?https?:\/\/)/i', trim($value)) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(.*?)\s*\|\s*(\S+)$/u', $part, $m) === 1) {
                $out[] = ['url' => $m[2], 'title' => trim($m[1]) === '' ? null : trim($m[1])];
            } else {
                $out[] = ['url' => $part, 'title' => null];
            }
        }

        return $out;
    }

    /** @param  array<array{url: string, title: mixed}>  $links */
    public static function linksText(array $links): string
    {
        return implode('; ', array_map(fn (array $l): string => (string) ($l['title'] ?? '') !== '' ? $l['title'].' | '.$l['url'] : $l['url'], $links));
    }

    /** @return list<string> */
    public static function list(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(';', $value)), fn (string $v): bool => $v !== '')));
    }

    /** JJJJ-MM-TT, TT.MM.JJJJ oder Excel-Datumszahl → JJJJ-MM-TT; leer bleibt leer, Unbekanntes unverändert. */
    public static function date(string $value): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m) === 1) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('/^\d{4,6}(\.0+)?$/', $value) === 1) {
            return CarbonImmutable::create(1899, 12, 30)?->addDays((int) $value)->toDateString() ?? $value;
        }

        return $value;
    }
}
