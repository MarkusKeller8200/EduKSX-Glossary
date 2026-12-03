<?php

namespace App\Glossary;

use App\Models\Category;
use App\Models\Source;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Excel-Import (#13, #15) wie im Intranet: Zeile ohne ID → neu, mit bekannter ID → ändern, mit unbekannter ID →
 * neu mit dieser ID (ID aus dem Intranet bleibt erhalten). Nie löschen. Importierte Begriffe sind Entwürfe.
 *
 * Vorschau und Übernahme laufen durch denselben Code: Die Vorschau führt den Import in einer Transaktion aus und
 * nimmt sie zurück – so meldet sie genau die Fehler und Änderungen, die beim Übernehmen entstehen.
 */
final class GlossaryImporter
{
    public function __construct(private readonly GlossaryService $glossary, private readonly Duplicates $duplicates) {}

    /**
     * Je Zeile der Vorschau zusätzlich `werte` (alle Spalten der Datei nach dem Import bzw. bei Fehlern wie in der
     * Datei) und `vorher` (bisheriger Stand), für «alle Felder anzeigen» und «Werte überschreiben» (#505).
     *
     * @param  array<int, array<string, string>>  $rows  Zeilen mit Spaltennamen (SpreadsheetReader); Schlüssel = Zeilennummer − 2
     * Vollexport des Intranets (#85): «Doppelte geprüft» wird nach allen Zeilen als Entscheid übernommen (`doppelte`),
     * «Erstellt»/«Geändert» kommen in den Kontext der Revision. `geschuetzt` nennt die Spalten, die seit dem letzten
     * Import im Glossary geändert wurden und die Datei jetzt ändern würde.
     *
     * @return array{plan: list<array{zeile: int, art: string, id: string, titel: string, meldungen: list<string>, aenderungen: array<string, string>, werte: array<string, string>, vorher: array<string, string>, geschuetzt: list<string>}>, neu: int, geaendert: int, fehler: int, vorhanden: int, listen: array{Kategorien: list<string>, Herkunft: list<string>}, doppelte: array{uebernommen: list<string>, abweichend: list<string>}}
     */
    public function run(array $rows, bool $createLists, ?User $user, bool $canEditOfficial, bool $dryRun): array
    {
        $plan = [];
        $created = ['Kategorien' => [], 'Herkunft' => []];
        $marks = [];
        $duplicates = ['uebernommen' => [], 'abweichend' => []];

        DB::beginTransaction();
        try {
            foreach ($rows as $n => $row) {
                $line = $n + 2;   // Zeile 1 = Überschrift
                $id = trim($row['ID'] ?? '');
                $data = ExcelFormat::data($row);
                $abk = (string) ($data['official_abbreviation'] ?? '');
                $bez = (string) ($data['official_name'] ?? '');
                $titel = trim($abk.' – '.$bez, ' –');

                try {
                    $missing = $this->missingLists($data);
                    if ($missing !== [] && ! $createLists) {
                        throw new InvalidArgumentException('Unbekannt: '.implode(', ', $missing).' (beim Import neu anlegen lassen oder zuerst die Liste ergänzen).');
                    }

                    $result = DB::transaction(function () use ($data, $id, $row, $user, $canEditOfficial, &$created): array {
                        foreach ($this->createMissingLists($data) as $list => $names) {
                            $created[$list] = [...$created[$list], ...$names];
                        }
                        // ohne ID (#510): gleicher Begriff über Abkürzung und Bezeichnung, sonst neu
                        $term = $id !== '' ? Term::query()->find($id) : self::matchExisting($data);
                        $matched = $id === '' && $term !== null;
                        if ($term?->merged_into_id !== null) {
                            $target = $term->mergeTarget();
                            throw new InvalidArgumentException('Begriff wurde zusammengeführt in «'.($target?->title() ?? '').'» (ID '.($target->id ?? $term->merged_into_id).') – Zeile mit dieser ID anpassen.');
                        }
                        $before = $term !== null ? ExcelFormat::normalize(ExcelFormat::row($term)) : [];
                        $edited = $term !== null ? self::editedSinceImport($term) : [];
                        if ($term === null && $id !== '') {
                            $data['id'] = $id;
                        }
                        // Übersetzungen (#291): Spalten der Datei über den Bestand legen, fehlende Spalten bleiben
                        if (isset($data['translation_columns'])) {
                            $translations = $term !== null ? (array) ($this->glossary->snapshot($term)['translations'] ?? []) : [];
                            foreach ((array) $data['translation_columns'] as $locale => $fields) {
                                $translations[$locale] = (array) ($fields) + (array) ($translations[$locale] ?? []);
                            }
                            $data['translations'] = $translations;
                            unset($data['translation_columns']);
                        }
                        $context = ['via' => 'excel'];
                        $origin = array_filter(['erstellt' => trim($row['Erstellt'] ?? ''), 'geaendert' => trim($row['Geändert'] ?? '')], fn (string $v): bool => $v !== '');
                        if ($origin !== []) {
                            $context['intranet'] = $origin;   // Herkunft (#85), eigene Zeitstempel bleiben
                        }
                        $saved = $this->glossary->save($term, $data, $user, $canEditOfficial || $term === null, null, 'updated', $context);
                        $after = ExcelFormat::normalize(ExcelFormat::row($saved->refresh()));

                        $changes = array_diff_assoc($after, $before);
                        if ($term === null) {
                            $changes = array_filter($changes, fn (string $v): bool => $v !== '');
                        }

                        $protected = array_values(array_intersect($edited, array_keys($changes)));

                        return [$term === null ? 'neu' : 'geaendert', $changes, $saved->id, array_intersect_key($after, ExcelFormat::normalize($row)), $before, $matched, $protected];
                    });
                    [$art, $changes, $savedId, $values, $previous, $matched, $protected] = $result;
                    $messages = $matched ? ['Bestehendem Begriff zugeordnet (gleiche Abkürzung und Bezeichnung).'] : [];
                    if ($protected !== []) {
                        $messages[] = 'Seit dem letzten Import im Glossary geändert: '.implode(', ', $protected).' – prüfen oder abwählen.';
                    }
                    foreach (ExcelFormat::list(trim($row['Doppelte geprüft'] ?? '')) as $key) {
                        $marks[$key][] = $savedId;
                    }
                    if ($art === 'geaendert' && $changes === []) {
                        $art = 'vorhanden';   // unverändert (#514): anzeigen als «existiert bereits», nicht gewählt
                    }
                    $plan[] = ['zeile' => $line, 'art' => $art, 'id' => $savedId, 'titel' => $titel, 'meldungen' => $messages, 'aenderungen' => $changes, 'werte' => $values, 'vorher' => $previous, 'geschuetzt' => $protected];
                } catch (OfficialFieldLocked|InvalidArgumentException $e) {
                    $plan[] = ['zeile' => $line, 'art' => 'fehler', 'id' => $id, 'titel' => $titel, 'meldungen' => [$e->getMessage()], 'aenderungen' => [], 'werte' => ExcelFormat::normalize($row), 'vorher' => [], 'geschuetzt' => []];
                }
            }
            if ($marks !== []) {
                $duplicates = $this->duplicates->adoptChecked($marks, $user);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $count = fn (string $art): int => count(array_filter($plan, fn (array $p): bool => $p['art'] === $art));

        return [
            'plan' => $plan,
            'neu' => $count('neu'),
            'geaendert' => $count('geaendert'),
            'fehler' => $count('fehler'),
            'vorhanden' => $count('vorhanden'),
            'listen' => ['Kategorien' => array_values(array_unique($created['Kategorien'])), 'Herkunft' => array_values(array_unique($created['Herkunft']))],
            'doppelte' => $duplicates,
        ];
    }

    /**
     * Spalten, die seit der letzten Änderung per Import im Glossary geändert wurden (#85). Ohne früheren Import leer.
     *
     * @return list<string>
     */
    public static function editedSinceImport(Term $term): array
    {
        $columns = array_flip(ExcelFormat::COLUMNS);
        $fields = [];
        foreach ($term->revisions()->reorder('revision', 'desc')->get(['revision', 'context', 'change_set']) as $revision) {
            if (($revision->context['via'] ?? null) === 'excel') {
                $out = [];
                foreach (array_keys($fields) as $field) {
                    if (array_key_exists($field, $columns)) {
                        $out[] = $columns[$field];
                    }
                }

                return $out;
            }
            foreach (array_keys($revision->change_set ?? []) as $field) {
                $fields[(string) $field] = true;
            }
        }

        return [];
    }

    /**
     * Bestehender Begriff mit gleicher offizieller Abkürzung und Bezeichnung (#510; Gross/Klein und Leerzeichen egal).
     * Null, wenn keiner passt oder die Datei beide Spalten nicht hat; mehrere Treffer sind ein Fehler.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException
     */
    public static function matchExisting(array $data): ?Term
    {
        if (! array_key_exists('official_name', $data) || ! array_key_exists('official_abbreviation', $data)) {
            return null;
        }
        $norm = fn (mixed $v): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $v)));
        $name = $norm($data['official_name']);
        $abbr = $norm($data['official_abbreviation']);
        if ($name === '' && $abbr === '') {
            return null;
        }
        // Vergleich in PHP (mb_strtolower), da lower() in SQLite nur ASCII kennt; nur die zwei Spalten laden
        $hits = Term::query()->current()
            ->get(['id', 'official_name', 'official_abbreviation'])
            ->filter(fn (Term $t): bool => $norm($t->official_name) === $name && $norm($t->official_abbreviation) === $abbr)
            ->values();
        if ($hits->count() > 1) {
            throw new InvalidArgumentException('Mehrere bestehende Begriffe mit dieser Abkürzung und Bezeichnung – in der Spalte «ID» angeben, welcher gemeint ist.');
        }

        return $hits->isEmpty() ? null : Term::query()->find($hits->first()->id);
    }

    /**
     * Unbekannte Einträge der Listen in dieser Zeile.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function missingLists(array $data): array
    {
        $missing = [];
        foreach ([['categories', Category::class, 'Kategorie'], ['sources', Source::class, 'Herkunft']] as [$field, $model, $what]) {
            foreach ((array) ($data[$field] ?? []) as $ref) {
                if (! $this->exists($model, (string) $ref)) {
                    $missing[] = "{$what} «{$ref}»";
                }
            }
        }

        return $missing;
    }

    /**
     * Fehlende Kategorien/Herkünfte anlegen (Kürzel = Label = Bezeichnung = Wert aus der Datei).
     *
     * @param  array<string, mixed>  $data
     * @return array{Kategorien: list<string>, Herkunft: list<string>}
     */
    private function createMissingLists(array $data): array
    {
        $created = ['Kategorien' => [], 'Herkunft' => []];
        foreach ([['categories', Category::class, 'Kategorien'], ['sources', Source::class, 'Herkunft']] as [$field, $model, $list]) {
            foreach ((array) ($data[$field] ?? []) as $ref) {
                $ref = (string) $ref;
                if ($this->exists($model, $ref)) {
                    continue;
                }
                $key = Str::slug($ref, '-', 'de') ?: Str::lower(Str::random(6));
                for ($i = 2; $model::query()->where('key', $key)->exists(); $i++) {
                    $key = Str::slug($ref, '-', 'de').'-'.$i;
                }
                $model::query()->create([
                    'key' => $key,
                    'abbreviation' => mb_strlen($ref) <= 30 ? $ref : null,
                    'name' => $ref,
                    'label' => mb_strlen($ref) <= 60 ? $ref : null,
                    'sort_order' => (int) $model::query()->max('sort_order') + 1,
                ]);
                $created[$list][] = $ref;
            }
        }

        return $created;
    }

    /** @param  class-string<Category|Source>  $model */
    private function exists(string $model, string $ref): bool
    {
        return $model::query()
            ->where('key', $ref)->orWhere('abbreviation', $ref)->orWhere('label', $ref)->orWhere('name', $ref)
            ->exists();
    }
}
