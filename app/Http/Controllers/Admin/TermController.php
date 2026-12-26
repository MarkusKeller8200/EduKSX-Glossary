<?php

namespace App\Http\Controllers\Admin;

use App\Access\CoreAccess;
use App\Candidates\CandidateService;
use App\Enums\Locale;
use App\Enums\RelationType;
use App\Enums\ResearchBasis;
use App\Enums\TermStatus;
use App\Glossary\FourEyesRequired;
use App\Glossary\GlossaryService;
use App\Glossary\MasterTermLocked;
use App\Glossary\OfficialFieldLocked;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Source;
use App\Models\Term;
use App\Models\TermCandidate;
use App\Models\TermRevision;
use App\Models\User;
use App\Statistics\Usage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Redaktion (#14): Liste, Detail mit Verlauf, Formular, Veröffentlichen/Zurückziehen. Alle Änderungen laufen über
 * GlossaryService (Regeln, Revisionen). Bearbeiten direkt in der Tabelle (data-grid aus dem Intranet) folgt.
 */
class TermController extends Controller
{
    /** Formularfelder → Bezeichnung (wie Spalten im Excel/Intranet). */
    public const LABELS = [
        'official_abbreviation' => 'Abkürzung offiziell',
        'official_aliases' => 'Aliase offiziell',
        'alternative_aliases' => 'Alternative Schreibweisen',
        'official_name' => 'Bezeichnung offiziell',
        'short_description' => 'Kurzbeschreibung',
        'description' => 'Beschreibung',
        'url' => 'Hauptlink',
        'note' => 'Notiz',
        'categories' => 'Kategorien',
        'sources' => 'Herkunft',
        'status' => 'Status',
        'search_terms' => 'Suchbegriffe',
        'valid_from' => 'Gültig ab',
        'valid_until' => 'Gültig bis',
        'is_active' => 'Aktiv',
    ];

    public function __construct(private readonly GlossaryService $glossary) {}

    public function index(): Response
    {
        // Revisionen nur laden, wo sie für «Entwurf» nötig sind (#454): sonst hydriert die Liste jede Revision samt Abbild
        $terms = Term::query()->current()->with(['categories', 'sources', 'aliases', 'publishedRevision:id,term_id,revision'])->get();
        $differ = $terms->filter(fn (Term $t): bool => $t->publishedRevision !== null && $t->publishedRevision->revision !== $t->revision);
        if ($differ->isNotEmpty()) {
            $ids = $differ->pluck('id')->all();
            $latest = TermRevision::query()->whereIn('term_id', $ids)
                ->whereRaw('revision = (select max(r2.revision) from term_revisions r2 where r2.term_id = term_revisions.term_id)')
                ->get()->keyBy('term_id');
            $published = TermRevision::query()->whereIn('id', $differ->map(fn (Term $t) => $t->published_revision_id)->all())->get()->keyBy('id');
            foreach ($differ as $t) {
                $t->setRelation('latestRevision', $latest->get($t->id));
                $t->setRelation('publishedRevision', $published->get($t->published_revision_id));
            }
        }
        $terms = $terms
            ->sortBy(fn (Term $t): string => mb_strtolower($t->displayAbbreviation() ?: $t->displayName()))
            ->values()
            ->map(fn (Term $t): array => [
                'id' => $t->id,
                'abkuerzung' => $t->displayAbbreviation(),
                'bezeichnung' => $t->displayName(),
                'kurz' => (string) $t->short_description,
                // Kachel mit allen Werten (#205)
                'code' => (string) $t->code,
                'beschreibung' => (string) $t->description,
                'notiz' => (string) $t->note,
                'url' => (string) $t->url,
                'aliase' => $t->aliases->where('alias_type', 'official')->pluck('alias')->map(fn ($a): string => (string) $a)->values()->all(),
                'schreibweisen' => $t->aliases->where('alias_type', 'alternative')->pluck('alias')->map(fn ($a): string => (string) $a)->values()->all(),
                'suchbegriffe' => (string) $t->search_terms,
                'gueltigAb' => $t->valid_from?->toDateString(),
                'gueltigBis' => $t->valid_until?->toDateString(),
                'kategorien' => $t->categories->map(fn (Category $c): string => $c->displayLabel())->all(),
                'herkunft' => $t->sources->map(fn (Source $c): string => $c->displayLabel())->values()->all(),
                'status' => Term::STATUS[$t->status] ?? $t->status,
                'aktiv' => $t->is_active,
                // Recherche (#479): Filter «KI-unterstützt, noch nicht geprüft»
                'recherche' => $t->research_basis,
                'revision' => $t->revision,
                'veroeffentlicht' => $t->publishedRevision?->revision,
                'entwurf' => $t->hasUnpublishedChanges(),
                'angelegt' => $t->created_at?->toIso8601String(),
                'geaendert' => $t->updated_at?->toIso8601String(),
            ])
            ->all();

        return Inertia::render('admin/terms', ['begriffe' => $terms, 'offiziellErlaubt' => CoreAccess::shows('edit-official')]);
    }

    /** Weitere Felder im Journal, die nicht im Formular stehen. */
    public const JOURNAL_LABELS = ['slug' => 'Adresse (Slug)', 'search_aliases' => 'Suchbegriffe (Aliase)', 'translations' => 'Übersetzungen'];

    /** Übersetzbare Felder (X1, #282) mit Bezeichnung. */
    public const TRANSLATION_LABELS = [
        'abbreviation' => 'Abkürzung', 'name' => 'Bezeichnung', 'short_description' => 'Kurzbeschreibung', 'description' => 'Beschreibung',
    ];

    /** Detail: Arbeitsstand, veröffentlichter Stand, Verlauf (Journal) mit altem und neuem Wert je Feld. */
    public function show(Term $term): Response
    {
        $term->load(['revisions', 'publishedRevision', 'latestRevision']);
        $authors = User::query()->whereIn('id', $term->revisions->pluck('author_id')->filter()->unique()->all())->pluck('name', 'id');

        $previous = null;
        $history = [];
        foreach ($term->revisions as $revision) {
            $history[] = [
                'revision' => $revision->revision,
                'art' => $revision->change_type,
                'von' => $revision->author_label ?? ($revision->author_id !== null ? ($authors[$revision->author_id] ?? null) : null),
                'rolle' => $revision->actor_type,
                'quelle' => is_string($revision->context['via'] ?? null) ? $revision->context['via'] : null,
                'am' => $revision->created_at->toIso8601String(),
                'veroeffentlicht_am' => $revision->published_at?->toIso8601String(),
                'felder' => $this->changedFields($previous, $revision),
                'aenderungen' => $this->changes($revision),
            ];
            $previous = $revision;
        }

        return Inertia::render('admin/term-show', [
            'begriff' => $this->formData($term) + [
                'id' => $term->id,
                'slug' => $term->slug,
                'revision' => $term->revision,
                'veroeffentlicht' => $term->publishedRevision?->revision,
                'ungespeichert' => $term->hasUnpublishedChanges(),
                // Recherche (#479): Badge, Datum und prüfende Person (nur in der Redaktion)
                'recherche' => $term->research_basis,
                'geprueft_am' => $term->reviewed_at?->toIso8601String(),
                'naechste_pruefung' => $term->review_due_at?->toDateString(),   // Prüfintervall (#436)
                // Abgleich mit dem Master (#180): schreibgeschützt, ggf. ausgeblendet
                'aus_master' => $term->isFromMaster(),
                'ausgeblendet' => $term->isFromMaster() && $term->is_hidden,
                // Aufrufe und Rückmeldungen (#437, P5/P6), nur Zähler, nur für die Redaktion
                'nutzung' => $term->published_revision_id !== null ? Usage::forTerm($term->code) : null,
                'geprueft_von' => $term->reviewed_by_id !== null ? User::query()->whereKey($term->reviewed_by_id)->value('name') : null,
                'zusammengefuehrt_in' => ($target = $term->mergeTarget()) !== null
                    ? ['id' => $target->id, 'titel' => $target->title()]
                    : null,
                // Quellenprüfung (#69): redaktionell, ohne Revision
                'herkunft_pruefung' => $term->sources()->orderBy('sort_order')->get()->map(function (Source $src): array {
                    $pivot = $src->getRelationValue('pivot');
                    $get = fn (string $key): string => $pivot instanceof Pivot && is_scalar($pivot->getAttribute($key)) ? (string) $pivot->getAttribute($key) : '';

                    return [
                        'source_id' => $src->id,
                        'label' => $src->displayLabel(),
                        'name' => $src->name,
                        'retrieved_on' => substr($get('retrieved_on'), 0, 10),
                        'evidence' => $get('evidence'),
                        'note' => $get('note'),
                    ];
                })->all(),
            ],
            'verlauf' => array_reverse($history),
            // Prüfungen der Recherche (#479) aus der Historie: ohne neue Revision
            'pruefungen' => DB::table('data_changes')->where('subject_type', 'terms')->where('subject_id', $term->id)
                ->orderByDesc('occurred_at')->limit(50)->get(['occurred_at', 'actor_label', 'changes'])
                ->filter(fn (object $c): bool => str_contains((string) $c->changes, 'research_basis'))
                ->map(fn (object $c): array => ['am' => CarbonImmutable::parse((string) $c->occurred_at, 'UTC')->toIso8601String(), 'von' => $c->actor_label])
                ->values()->all(),
            'labels' => self::LABELS,
            'listen' => $this->lists(),
            'belegstatus' => SourceCheckController::EVIDENCE,
        ]);
    }

    public function create(Request $request): Response
    {
        // Vorausfüllen aus «Einsammeln» (Konzept Einsammeln, Prototyp): nur Abkürzung, Bezeichnung und Notiz
        $werte = $this->formData(null);
        foreach (['official_abbreviation' => 50, 'official_name' => 200, 'note' => 500] as $field => $max) {
            $value = $request->query($field);
            if (is_string($value) && trim($value) !== '') {
                $werte[$field] = mb_substr(trim($value), 0, $max);
            }
        }
        // aus einem Kandidaten (#480): nach dem Speichern als übernommen markieren
        $kandidat = $request->query('kandidat');
        if (is_string($kandidat) && TermCandidate::query()->whereKey($kandidat)->where('status', 'new')->exists()) {
            $werte['kandidat'] = $kandidat;
        }

        return Inertia::render('admin/term-form', [
            'begriff' => null,
            'werte' => $werte,
            'listen' => $this->lists(),
            'offiziellErlaubt' => true,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $term = $this->save($request, null);
        $kandidat = $request->input('kandidat');
        $user = $this->currentUserOrNull($request);
        if (is_string($kandidat) && $user !== null && ($candidate = TermCandidate::query()->whereKey($kandidat)->where('status', 'new')->first()) !== null) {
            app(CandidateService::class)->decide($candidate, 'accepted', null, $user, $term);
        }

        return redirect("/admin/begriffe/{$term->id}")->with('status', 'Begriff angelegt (Entwurf).');
    }

    public function edit(Term $term): Response|RedirectResponse
    {
        if ($term->isFromMaster()) {
            return redirect("/admin/begriffe/{$term->id}")->withErrors(['form' => (new MasterTermLocked)->getMessage()]);
        }

        return Inertia::render('admin/term-form', [
            'begriff' => ['id' => $term->id, 'titel' => $term->title()],
            'werte' => $this->formData($term),
            'listen' => $this->lists(),
            'offiziellErlaubt' => CoreAccess::shows('edit-official'),
        ]);
    }

    public function update(Request $request, Term $term): RedirectResponse
    {
        $before = $term->revision;
        $term = $this->save($request, $term);

        return redirect("/admin/begriffe/{$term->id}")->with('status', $term->revision === $before
            ? 'Keine Änderungen.'
            : 'Gespeichert als Revision '.$term->revision.' (Entwurf – zum Veröffentlichen freigeben).');
    }

    /** Bearbeiten in der Zelle (#67): ein Feld, gleiche Regeln wie das Formular (Revision, offizielle Felder). */
    public function updateField(Request $request, Term $term): RedirectResponse
    {
        $data = $request->validate([
            'feld' => ['required', 'string', 'in:short_description,official_abbreviation,official_name'],
            'wert' => ['nullable', 'string', 'max:255'],
        ]);
        $field = (string) $data['feld'];
        $before = $term->revision;
        try {
            $term = $this->glossary->save($term, [$field => $data['wert'] ?? ''], $this->currentUserOrNull($request), Gate::allows('edit-official'), null, 'updated', ['via' => 'tabelle']);
        } catch (OfficialFieldLocked $e) {
            throw ValidationException::withMessages(['wert' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['wert' => $e->getMessage()]);
        }

        return back()->with('status', $term->revision === $before
            ? 'Keine Änderung.'
            : self::LABELS[$field].' gespeichert (Revision '.$term->revision.', Entwurf).');
    }

    /** Frühere Revision wiederherstellen, optional gleich veröffentlichen; «Entwurf verwerfen» (DEC-022). */
    public function restore(Request $request, Term $term): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'veroeffentlichen' => ['boolean'],
        ]);
        $publish = $request->boolean('veroeffentlichen');
        if ($publish && ! Gate::allows('publish')) {
            throw ValidationException::withMessages(['form' => 'Veröffentlichen braucht das Recht «Veröffentlichen».']);
        }
        $before = $term->revision;
        $publishedBefore = $term->published_revision_id;
        try {
            $term = $this->glossary->restore($term, (int) $data['revision'], $this->currentUserOrNull($request), Gate::allows('edit-official'), $publish);
        } catch (OfficialFieldLocked $e) {
            throw ValidationException::withMessages(['form' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['form' => $e->getMessage()]);
        }

        if ($term->revision === $before) {
            return back()->with('status', "Revision {$data['revision']} entspricht schon dem Arbeitsstand"
                .($term->published_revision_id !== $publishedBefore ? " – Revision {$term->revision} veröffentlicht." : ' – nichts geändert.'));
        }

        return back()->with('status', "Revision {$data['revision']} als Revision {$term->revision} wiederhergestellt"
            .($publish ? ' und veröffentlicht.' : ($term->hasUnpublishedChanges() ? ' (Entwurf).' : ' – entspricht dem veröffentlichten Stand.')));
    }

    public function publishOne(Request $request, Term $term): RedirectResponse
    {
        $before = $term->published_revision_id;
        try {
            $term = $this->glossary->publish($term, $this->currentUserOrNull($request));
        } catch (FourEyesRequired|MasterTermLocked $e) {
            return back()->withErrors(['veroeffentlichen' => $e->getMessage()])->with('status', $e->getMessage());
        }

        return back()->with('status', $term->published_revision_id === $before ? 'War schon veröffentlicht.' : "Revision {$term->revision} veröffentlicht.");
    }

    /** Recherche als von einem Menschen geprüft bestätigen (#479): ersetzt das Badge «KI-unterstützt». */
    public function confirmReview(Request $request, Term $term): RedirectResponse
    {
        if ($term->merged_into_id !== null) {
            return back()->withErrors(['recherche' => 'Begriff wurde zusammengeführt.']);
        }
        $wasAi = $term->research_basis === ResearchBasis::AiAssisted->value;
        try {
            $term = $this->glossary->confirmReview($term, $this->currentUserOrNull($request));
        } catch (MasterTermLocked $e) {
            return back()->withErrors(['recherche' => $e->getMessage()]);
        }
        // Prüfintervall (#436): dieselbe Aktion ist «geprüft, unverändert»
        $next = $term->review_due_at?->format('d.m.Y');

        return back()->with('status', ($wasAi ? 'Als «Von Mensch geprüft» bestätigt.' : 'Geprüft, unverändert.').($next !== null ? " Nächste Prüfung am {$next}." : ''));
    }

    public function unpublish(Request $request, Term $term): RedirectResponse
    {
        try {
            $this->glossary->unpublish($term, $this->currentUserOrNull($request));
        } catch (MasterTermLocked $e) {
            return back()->withErrors(['veroeffentlichen' => $e->getMessage()]);
        }

        return back()->with('status', 'Veröffentlichung zurückgezogen – der Begriff ist nicht mehr öffentlich.');
    }

    /** Ausgewählte Begriffe veröffentlichen (#23); unveränderte werden übersprungen. */
    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:5000'], 'ids.*' => ['string']]);
        $terms = Term::query()->whereIn('id', $data['ids'])->get();
        $count = $this->glossary->publishMany($terms, $this->currentUserOrNull($request));
        $fourEyes = $this->glossary->lastFourEyesSkipped;
        $skipped = $terms->count() - $count - $fourEyes;

        return back()->with('status', "{$count} Begriffe veröffentlicht"
            .($skipped > 0 ? ", {$skipped} waren schon auf dem veröffentlichten Stand" : '')
            .($fourEyes > 0 ? ", {$fourEyes} mit eigener letzter Änderung übersprungen (Vier-Augen-Prinzip)" : '').'.');
    }

    // ---------- intern ----------

    private function save(Request $request, ?Term $term): Term
    {
        $data = $request->validate([
            'official_abbreviation' => ['nullable', 'string', 'max:60'],
            'official_aliases' => ['nullable', 'string', 'max:500'],
            'alternative_aliases' => ['nullable', 'string', 'max:1000'],
            'official_name' => ['nullable', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:20000'],
            'url' => ['nullable', 'string', 'max:500'],
            'links' => ['array', 'max:30'],
            'links.*.url' => ['nullable', 'string', 'max:500'],
            'links.*.title' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:20000'],
            'categories' => ['array'],
            'categories.*' => ['string'],
            'sources' => ['array'],
            'sources.*' => ['string'],
            'status' => ['required', 'string'],
            'search_terms' => ['nullable', 'string', 'max:2000'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['boolean'],
            'translations' => ['array'],
            'translations.*' => ['array'],
            'translations.*.abbreviation' => ['nullable', 'string', 'max:60'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.short_description' => ['nullable', 'string', 'max:160'],
            'translations.*.description' => ['nullable', 'string', 'max:20000'],
            'relations' => ['array', 'max:50'],
            'relations.*.type' => ['required', 'string'],
            'relations.*.term_id' => ['required', 'string'],
            'ki_unterstuetzt' => ['boolean'],
        ]);
        unset($data['ki_unterstuetzt']);
        $data['research_basis'] = $request->boolean('ki_unterstuetzt') ? ResearchBasis::AiAssisted->value : null;
        $data['relations'] ??= [];
        $data['links'] ??= [];
        $term?->assertLockVersion($request->input('lock_version'));   // optimistisches Sperren (#286)
        $data['categories'] ??= [];
        $data['sources'] ??= [];
        $data['is_active'] = $request->boolean('is_active');

        try {
            // Weitere Links (#536): das Formular sendet die Links vollständig, auch nach «Zum Hauptlink machen»
            return $this->glossary->save($term, $data, $this->currentUserOrNull($request), Gate::allows('edit-official'), null, 'updated', ['links_explicit' => true]);
        } catch (OfficialFieldLocked $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['form' => $e->getMessage()]);
        }
    }

    /**
     * Werte für das Formular (Listen als Text mit «;», wie im Excel).
     *
     * @return array<string, mixed>
     */
    private function formData(?Term $term): array
    {
        if ($term === null) {
            return [
                'official_abbreviation' => '', 'official_aliases' => '', 'alternative_aliases' => '', 'official_name' => '',
                'short_description' => '', 'description' => '', 'url' => '', 'links' => [], 'note' => '', 'categories' => [],
                'sources' => [], 'status' => TermStatus::Current->value,
                'search_terms' => '', 'valid_from' => '', 'valid_until' => '', 'is_active' => true,
                'translations' => $this->translationForm([]),
                'relations' => [],
                'ki_unterstuetzt' => false,
                'lock_version' => 0,
            ];
        }
        $s = $this->glossary->snapshot($term);

        return [
            'official_abbreviation' => (string) $s['official_abbreviation'],
            'official_aliases' => implode('; ', (array) $s['official_aliases']),
            'alternative_aliases' => implode('; ', (array) $s['alternative_aliases']),
            'official_name' => (string) $s['official_name'],
            'short_description' => (string) $s['short_description'],
            'description' => (string) $s['description'],
            'url' => (string) $s['url'],
            'links' => array_values(array_map(fn (mixed $l): array => ['url' => (string) (((array) $l)['url'] ?? ''), 'title' => (string) (((array) $l)['title'] ?? '')], (array) ($s['links'] ?? []))),
            'note' => (string) $s['note'],
            'categories' => (array) $s['categories'],
            'sources' => (array) $s['sources'],
            'status' => TermStatus::normalize($s['status'] ?? $s['lifecycle_status'] ?? null),
            'search_terms' => (string) $s['search_terms'],
            'valid_from' => (string) $s['valid_from'],
            'valid_until' => (string) $s['valid_until'],
            'is_active' => (bool) $s['is_active'],
            'translations' => $this->translationForm((array) $s['translations']),
            'relations' => array_values((array) $s['relations']),
            // Recherche (#479): abhaken setzt «KI-unterstützt»; entfernen nur über «Als geprüft bestätigen»
            'ki_unterstuetzt' => $term->research_basis === ResearchBasis::AiAssisted->value,
            'lock_version' => $term->lock_version,
        ];
    }

    /**
     * Übersetzungen fürs Formular: alle Sprachen und Felder, leer als ''.
     *
     * @param  array<mixed>  $translations
     * @return array<string, array<string, string>>
     */
    private function translationForm(array $translations): array
    {
        $out = [];
        foreach (Locale::translated() as $locale) {
            foreach (array_keys(self::TRANSLATION_LABELS) as $field) {
                $value = ((array) ($translations[$locale] ?? []))[$field] ?? null;
                $out[$locale][$field] = is_scalar($value) ? (string) $value : '';
            }
        }

        return $out;
    }

    /**
     * Journal einer Revision: Feld (Bezeichnung) → alter und neuer Wert als Text. Ältere Revisionen ohne
     * change_set liefern nichts (dann gilt «felder»).
     *
     * @return list<array{feld: string, alt: string, neu: string}>
     */
    private function changes(TermRevision $revision): array
    {
        $labels = self::LABELS + self::JOURNAL_LABELS;
        $text = fn (mixed $v): string => match (true) {
            $v === null => '',
            is_bool($v) => $v ? 'ja' : 'nein',
            is_array($v) => implode('; ', array_map(fn ($i): string => is_scalar($i) ? (string) $i : (string) json_encode($i), $v)),
            is_scalar($v) => (string) $v,
            default => (string) json_encode($v),
        };
        $out = [];
        foreach ($revision->change_set ?? [] as $field => $change) {
            if ($field === 'translations') {
                // je Sprache und Feld eine Zeile statt eines verschachtelten Werts (X1, #282)
                $old = (array) ($change['old'] ?? []);
                $new = (array) ($change['new'] ?? []);
                foreach (Locale::translated() as $locale) {
                    foreach (self::TRANSLATION_LABELS as $key => $label) {
                        $a = ((array) ($old[$locale] ?? []))[$key] ?? null;
                        $b = ((array) ($new[$locale] ?? []))[$key] ?? null;
                        if ($a !== $b) {
                            $out[] = ['feld' => $label.' ('.strtoupper($locale).')', 'alt' => $text($a), 'neu' => $text($b)];
                        }
                    }
                }

                continue;
            }
            if ($field === 'relations') {
                // Beziehungen (X2, #283) lesbar: «Nachfolger: SL – Schulleitung»
                $relText = fn (mixed $list): string => implode('; ', array_map(function (mixed $r): string {
                    $r = (array) $r;
                    $type = RelationType::tryFrom((string) ($r['type'] ?? ''));

                    return ($type?->label() ?? (string) ($r['type'] ?? '')).': '.(Term::query()->find((string) ($r['term_id'] ?? ''))?->title() ?? '?');
                }, (array) $list));
                $out[] = ['feld' => 'Beziehungen', 'alt' => $relText($change['old'] ?? []), 'neu' => $relText($change['new'] ?? [])];

                continue;
            }
            $out[] = ['feld' => $labels[$field === 'lifecycle_status' ? 'status' : $field] ?? $field,   // Revisionen bis 0.13 (#330)
                'alt' => $text($change['old'] ?? null), 'neu' => $text($change['new'] ?? null)];
        }

        return $out;
    }

    /**
     * Felder, die sich gegenüber der vorherigen Revision geändert haben (Bezeichnungen).
     *
     * @return list<string>
     */
    private function changedFields(?TermRevision $previous, TermRevision $current): array
    {
        if ($previous === null) {
            return [];
        }
        $fields = [];
        foreach (self::LABELS + ['translations' => 'Übersetzungen', 'relations' => 'Beziehungen'] as $key => $label) {
            if (($previous->snapshot[$key] ?? null) != ($current->snapshot[$key] ?? null)) {
                $fields[] = $label;
            }
        }

        return $fields;
    }

    /**
     * Auswahllisten für das Formular.
     *
     * @return array{kategorien: list<array{key: string, label: string}>, herkunft: list<array{key: string, label: string}>, status: array<string, string>, beziehungsarten: array<string, string>, begriffe: list<array{id: string, label: string}>}
     */
    private function lists(): array
    {
        return [
            'kategorien' => $this->options(Category::query()->orderBy('sort_order')->orderBy('name')->get()),
            'herkunft' => $this->options(Source::query()->orderBy('sort_order')->orderBy('name')->get()),
            'status' => Term::STATUS,
            // Beziehungen (X2, #283): Arten und mögliche Ziele (nicht zusammengeführt)
            'beziehungsarten' => RelationType::labels(),
            'begriffe' => array_values(Term::query()->current()->orderByRaw('coalesce(official_abbreviation, official_name)')->get()
                ->map(fn (Term $t): array => ['id' => $t->id, 'label' => $t->title()])->all()),
        ];
    }

    /**
     * @param  iterable<Category|Source>  $items
     * @return list<array{key: string, label: string}>
     */
    private function options(iterable $items): array
    {
        $options = [];
        foreach ($items as $item) {
            $label = $item->displayLabel();
            $options[] = ['key' => $item->key, 'label' => $label.($item->name !== $label ? ' – '.$item->name : '')];
        }

        return $options;
    }
}
