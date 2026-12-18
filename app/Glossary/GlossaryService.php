<?php

namespace App\Glossary;

use App\Curation\ReviewSchedule;
use App\Enums\Locale;
use App\Enums\RelationType;
use App\Enums\ResearchBasis;
use App\Enums\TermStatus;
use App\Models\Category;
use App\Models\PublicationRelease;
use App\Models\Source;
use App\Models\Term;
use App\Models\TermLink;
use App\Models\TermPublicationEvent;
use App\Models\TermRevision;
use App\Models\TermTranslation;
use App\Models\TermUserOverride;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use EduKSX\Core\Data\DataChanges;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Service-Schicht des Glossary (#12, docs/KONZEPT-DATENMODELL.md): einzige Stelle, die Begriffe ändert. Website,
 * Redaktion, Excel-Import, API und später MCP rufen diese Methoden auf – gleiche Regeln, gleicher Verlauf.
 *
 * - Jede inhaltliche Änderung erzeugt eine unveränderliche Revision (Verlauf).
 * - Öffentlich ist nur die veröffentlichte Revision; Änderungen danach bleiben Entwurf bis zur nächsten Freigabe.
 * - Offizielle Felder nur mit Recht «edit-official» (leer → Wert setzen ist erlaubt, wie im Intranet).
 * - Jede Veröffentlichung bzw. jeder Rückzug erzeugt einen neuen Datenstand (PublicationRelease).
 * - Nur gemeinsame Fachdaten (DEC-020): keine eigenen Bezeichnungen und kein «Intern genutzt in»; persönliche
 *   Darstellung in TermUserOverride. Jede Revision mit feldgenauem Journal.
 */
final class GlossaryService
{
    /** Felder, deren Wert beim Zusammenführen aus einem der Begriffe gewählt wird (#16). */
    public const MERGE_CHOICE = [
        'official_abbreviation', 'official_name', 'short_description', 'description', 'url', 'note', 'status',
        'valid_from', 'valid_until',
    ];

    /** Einfache Textfelder des Begriffs. */
    private const TEXT = [
        'official_abbreviation', 'official_name', 'short_description', 'description', 'note', 'url', 'search_terms',
    ];

    /** Persönliche Darstellungen beim letzten merge(), die wegen Widerspruch am alten Begriff geblieben sind. */
    public int $lastMergeConflicts = 0;

    /** Begriffe, die publishMany() wegen des Vier-Augen-Prinzips übersprungen hat (#106). */
    public int $lastFourEyesSkipped = 0;

    /** Läuft gerade der Abgleich mit dem Master (#180)? Nur dann dürfen Master-Begriffe geändert werden. */
    private bool $masterSync = false;

    /**
     * Im Rahmen des Abgleichs mit dem Master ausführen (#180): Master-Begriffe sind sonst schreibgeschützt (A3).
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    public function asMasterSync(callable $fn): mixed
    {
        $before = $this->masterSync;
        $this->masterSync = true;
        try {
            return $fn();
        } finally {
            $this->masterSync = $before;
        }
    }

    /** @throws MasterTermLocked bei einem Begriff aus dem Master ausserhalb des Abgleichs */
    public function guardMaster(Term $term): void
    {
        if ($term->isFromMaster() && ! $this->masterSync) {
            throw new MasterTermLocked;
        }
    }

    /**
     * Begriff anlegen (ohne $term) oder ändern. Ergebnis ist immer ein Entwurf; veröffentlicht wird mit publish().
     *
     * Felder in $data (alle optional beim Ändern): die Textfelder, status, is_active, valid_from,
     * valid_until, official_aliases und alternative_aliases (Listen), categories und sources (Listen von
     * Schlüsseln). Beim Anlegen optional «id» (z. B. aus dem Intranet, #13). $context kommt ins Journal (z. B.
     * ['via' => 'excel']).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $context
     *
     * @throws InvalidArgumentException bei ungültigen Werten
     * @throws OfficialFieldLocked ohne Recht für offizielle Felder
     */
    public function save(?Term $term, array $data, ?User $author, bool $canEditOfficial, ?string $authorLabel = null, string $changeType = 'updated', array $context = []): Term
    {
        if ($term?->merged_into_id !== null) {
            throw new InvalidArgumentException('Begriff wurde zusammengeführt und kann nicht mehr geändert werden.');
        }
        $creating = $term === null;
        if ($term !== null) {
            $this->guardMaster($term);
        }
        $term ??= new Term;
        $values = $this->normalize($data, $creating);
        if (array_key_exists('relations', $data)) {
            $values['relations'] = $this->normalizeRelations($data['relations'], $term->id);
        }

        if (! $creating && ! $canEditOfficial) {
            $this->guardOfficial($term, $values);
        }

        return DB::transaction(function () use ($term, $values, $creating, $data, $author, $authorLabel, $changeType, $context): Term {
            if ($creating && isset($data['id'])) {
                $id = (string) $data['id'];
                if (! Str::isUuid($id)) {
                    throw new InvalidArgumentException("ID «{$id}» ist keine UUID.");
                }
                if (Term::query()->whereKey($id)->exists()) {
                    throw new InvalidArgumentException("Begriff mit ID {$id} gibt es schon.");
                }
                $term->id = $id;
            }
            // Permalink-Code aus dem Entwicklungs-Sync (#478, A18): übernehmen, wenn gültig und frei
            if ($creating && isset($data['code']) && is_string($data['code'])) {
                $code = Permalink::normalize($data['code']);
                if ($code !== null && ! Term::query()->where('code', $code)->exists()) {
                    $term->code = $code;
                }
            }

            $before = $creating ? null : $this->snapshot($term);
            // Hauptlink ersetzt (#536): der bisherige bleibt als weiterer Link; nicht beim Sync (gleicher Stand wie Quelle)
            if (! $creating && array_key_exists('url', $values) && ($context['via'] ?? null) !== 'sync' && ! isset($context['links_explicit'])) {
                $values = $this->keepPreviousUrl($term, $values);
            } elseif (array_key_exists('links', $values) && isset($values['url'])) {
                $values['links'] = array_values(array_filter($values['links'], fn (array $l): bool => $l['url'] !== $values['url']));
            }

            $term->fill(array_intersect_key($values, array_flip($term->getFillable())));
            // Recherche (#479): «KI-unterstützt» setzt Formular bzw. Import; die Prüfung nur confirmReview()
            if (($values['research_basis'] ?? null) === ResearchBasis::AiAssisted->value) {
                $term->research_basis = ResearchBasis::AiAssisted->value;
            }
            if ($creating) {
                $term->slug = $this->uniqueSlug($term);
            }
            $term->save();

            if ($creating || array_intersect_key($values, array_flip(['official_aliases', 'alternative_aliases', 'search_terms'])) !== []) {
                $this->syncAliases($term, $values);
            }
            if (array_key_exists('categories', $values)) {
                $term->categories()->sync($values['categories']);
            }
            if (array_key_exists('sources', $values)) {
                $term->sources()->sync($values['sources']);
            }
            if (array_key_exists('translations', $values)) {
                $this->syncTranslations($term, $values['translations']);
            }
            if (array_key_exists('relations', $values)) {
                $this->syncRelations($term, $values['relations']);
            }
            if (array_key_exists('links', $values)) {
                $this->syncLinks($term, $values['links']);
            }

            $term->unsetRelations();
            $after = $this->snapshot($term);
            if (! $creating && $after === $before) {
                return $term;   // nichts geändert → keine Revision
            }

            $term->revision++;
            $term->save();
            $term->revisions()->create([
                'revision' => $term->revision,
                'change_type' => $creating ? 'created' : $changeType,
                'snapshot' => $after,
                'change_set' => Journal::diff($before, $after),
                'author_id' => $author?->id,
                'author_label' => $authorLabel ?? Journal::actorLabel($author),
                'actor_type' => Journal::actorType($author),
                'context' => ($journal = array_diff_key($context, ['links_explicit' => true])) === [] ? null : $journal,
            ]);
            // Prüfintervall (#436): eine neue Revision gilt als Prüfung, die nächste ist nach dem Intervall fällig
            ReviewSchedule::schedule($term);

            return $term->refresh();
        });
    }

    /**
     * Recherche als von einem Menschen geprüft bestätigen (#479): ersetzt das Badge «KI-unterstützt», setzt Datum und
     * prüfende Person, ohne neue Revision; Eintrag in der Historie (data_changes). Zugleich «geprüft, unverändert»
     * des Prüfintervalls (#436): die nächste Prüfung ist nach dem Intervall fällig.
     */
    public function confirmReview(Term $term, ?User $reviewer): Term
    {
        $this->guardMaster($term);

        return DB::transaction(function () use ($term, $reviewer): Term {
            $before = ['research_basis' => $term->research_basis, 'reviewed_at' => $term->reviewed_at?->toIso8601String(), 'review_due_at' => $term->review_due_at?->toDateString()];
            $term->research_basis = ResearchBasis::HumanReviewed->value;
            $term->reviewed_at = CarbonImmutable::now();
            $term->reviewed_by_id = $reviewer?->id;
            $term->review_due_at = $due = ReviewSchedule::nextDue($term);
            $term->save();
            DataChanges::write('terms', $term->id, 'updated', [
                'research_basis' => ['old' => $before['research_basis'], 'new' => $term->research_basis],
                'reviewed_at' => ['old' => $before['reviewed_at'], 'new' => $term->reviewed_at->toIso8601String()],
                'review_due_at' => ['old' => $before['review_due_at'], 'new' => $due->toDateString()],
            ]);

            return $term;
        });
    }

    /**
     * Aktuellen Arbeitsstand veröffentlichen (Freigabe). Ohne Änderung seit der letzten Freigabe: nichts tun.
     *
     * @throws FourEyesRequired mit Vier-Augen-Prinzip, wenn $approver die letzte Änderung gemacht hat
     */
    public function publish(Term $term, ?User $approver): Term
    {
        $this->guardMaster($term);
        $this->guardFourEyes($term, $approver);

        return DB::transaction(function () use ($term, $approver): Term {
            $event = $this->markPublished($term, $approver);
            if ($event !== null) {
                $this->newRelease($term->id, 'published', $approver, [$event]);
            }

            return $term->refresh();
        });
    }

    /**
     * Mehrere Begriffe in einem Schritt veröffentlichen (#23): ein gemeinsamer Datenstand statt einer pro Begriff.
     *
     * @param  iterable<Term>  $terms
     * @return int Anzahl tatsächlich veröffentlichter Begriffe (unveränderte werden übersprungen)
     */
    public function publishMany(iterable $terms, ?User $approver): int
    {
        $this->lastFourEyesSkipped = 0;

        return DB::transaction(function () use ($terms, $approver): int {
            $events = [];
            foreach ($terms as $term) {
                // Begriffe aus dem Master zeigt bzw. verbirgt der Abgleich (#180)
                if ($term->isFromMaster() && ! $this->masterSync) {
                    continue;
                }
                try {
                    $this->guardFourEyes($term, $approver);
                } catch (FourEyesRequired) {
                    $this->lastFourEyesSkipped++;

                    continue;
                }
                $event = $this->markPublished($term, $approver);
                if ($event !== null) {
                    $events[] = $event;
                }
            }
            if ($events !== []) {
                $this->newRelease(null, 'published', $approver, $events);
            }

            return count($events);
        });
    }

    /**
     * Vier-Augen-Prinzip (DEC-022, Einstellung «publish.four_eyes», #106): freigeben nicht durch die Person der letzten
     * Änderung. Gilt nicht für den Serverprozess ($approver null), Zusammenführen und Wiederherstellen.
     */
    private function guardFourEyes(Term $term, ?User $approver): void
    {
        if ($approver === null || ! Settings::bool('publish.four_eyes')) {
            return;
        }
        $author = $term->revisions()->where('revision', $term->revision)->value('author_id');
        if ($author !== null && $author === $approver->id && $term->hasUnpublishedChanges()) {
            throw new FourEyesRequired($term);
        }
    }

    /** Neueste Revision freigeben und Ereignis für den Change-Feed schreiben; null, wenn schon veröffentlicht. */
    private function markPublished(Term $term, ?User $approver): ?TermPublicationEvent
    {
        /** @var TermRevision|null $latest */
        $latest = $term->revisions()->where('revision', $term->revision)->first();
        if ($latest === null) {
            throw new InvalidArgumentException('Begriff hat noch keine Revision.');
        }
        if ($term->published_revision_id === $latest->id) {
            return null;
        }
        // Gleicher Inhalt wie der öffentliche Stand (z. B. nach «Entwurf verwerfen»): nichts veröffentlichen (DEC-022)
        $published = $term->published_revision_id !== null ? TermRevision::query()->find($term->published_revision_id) : null;
        if ($published !== null && $published->snapshot == $latest->snapshot) {
            return null;
        }

        $latest->published_at = now()->toImmutable();
        $latest->approved_by_id = $approver?->id;
        $latest->save();

        $term->published_revision_id = $latest->id;
        $term->save();

        return TermPublicationEvent::query()->create([
            'term_id' => $term->id, 'action' => 'published', 'revision' => $latest->revision,
        ] + Journal::eventActor($approver));
    }

    /**
     * Doppelte zusammenführen (#16): $target bleibt, $others werden zur Weiterleitung auf $target.
     *
     * - Kategorien, Herkunft, offizielle und alternative Aliase werden vereinigt.
     * - Texte: je Feld der Wert des in $choices gewählten Begriffs (Feld → ID), sonst der von $target.
     * - Abkürzungen und Bezeichnungen der anderen, die nicht übernommen werden, kommen zu den Suchbegriffen.
     * - War einer der Begriffe veröffentlicht, wird das Ergebnis gleich veröffentlicht (ein Datenstand); die
     *   anderen erscheinen im Change-Feed als «merged» mit Verweis auf $target.
     * - Persönliche Darstellungen gehen auf $target über; hat dieselbe Person dort schon eine, werden nur leere
     *   Felder ergänzt und bei Widerspruch bleibt die Anpassung am alten Begriff (nichts wird still überschrieben).
     *
     * @param  list<Term>  $others
     * @param  array<string, string>  $choices
     *
     * @throws InvalidArgumentException bei ungültiger Auswahl
     * @throws OfficialFieldLocked ohne Recht für offizielle Felder
     */
    public function merge(Term $target, array $others, array $choices, ?User $user, bool $canEditOfficial): Term
    {
        if ($others === []) {
            throw new InvalidArgumentException('Mindestens zwei Begriffe zum Zusammenführen wählen.');
        }
        $all = [$target->id => $target];
        foreach ($others as $other) {
            if ($other->id === $target->id || isset($all[$other->id])) {
                throw new InvalidArgumentException('Jeder Begriff darf nur einmal vorkommen.');
            }
            $all[$other->id] = $other;
        }
        foreach ($all as $term) {
            $this->guardMaster($term);
            if ($term->merged_into_id !== null) {
                throw new InvalidArgumentException('«'.$term->title().'» wurde schon zusammengeführt.');
            }
        }

        $data = [];
        foreach (self::MERGE_CHOICE as $field) {
            $from = $all[$choices[$field] ?? $target->id] ?? throw new InvalidArgumentException("Auswahl für «{$field}» gehört nicht zu den gewählten Begriffen.");
            $value = $from->{$field};
            $data[$field] = $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        $categories = $sources = $official = $alternative = $search = $relations = $links = [];
        foreach ($all as $term) {
            $term->loadMissing(['categories', 'sources', 'aliases', 'termRelations', 'links']);
            // Links aller Begriffe (#536): Hauptlinks, die nicht gewählt sind, und alle weiteren Links bleiben erhalten
            if ((string) $term->url !== '') {
                $links[] = ['url' => (string) $term->url, 'title' => null];
            }
            foreach ($term->links as $link) {
                $links[] = ['url' => (string) $link->url, 'title' => $link->title];
            }
            foreach ($term->categories as $category) {
                $categories[] = (string) $category->key;
            }
            foreach ($term->sources as $source) {
                $sources[] = (string) $source->key;
            }
            $official = [...$official, ...$term->aliases->where('alias_type', 'official')->pluck('alias')->all()];
            $alternative = [...$alternative, ...$term->aliases->where('alias_type', 'alternative')->pluck('alias')->all()];
            $search = [...$search, ...(preg_split('/[;,]/', (string) $term->search_terms) ?: [])];
            // Beziehungen aller Begriffe (X2, #283); solche innerhalb der Auswahl entfallen
            foreach ($term->termRelations as $relation) {
                if (! isset($all[$relation->related_term_id])) {
                    $relations[] = ['type' => $relation->relation_type, 'term_id' => $relation->related_term_id];
                }
            }
        }
        // Namen der anderen bleiben auffindbar
        $kept = array_map(fn ($v): string => mb_strtolower(trim((string) $v)), [
            $data['official_abbreviation'], $data['official_name'],
        ]);
        foreach ($all as $term) {
            foreach ([$term->official_abbreviation, $term->official_name] as $name) {
                $name = trim((string) $name);
                if ($name !== '' && ! in_array(mb_strtolower($name), $kept, true)) {
                    $search[] = $name;
                }
            }
        }
        $searchTerms = [];
        foreach ($search as $item) {
            $item = trim((string) $item);
            if ($item !== '' && ! in_array(mb_strtolower($item), array_map('mb_strtolower', $searchTerms), true)) {
                $searchTerms[] = $item;
            }
        }

        $data += [
            'categories' => array_values(array_unique($categories)),
            'sources' => array_values(array_unique($sources)),
            'official_aliases' => array_values(array_unique($official)),
            'alternative_aliases' => array_values(array_unique($alternative)),
            'search_terms' => implode('; ', $searchTerms),
            'is_active' => array_filter($all, fn (Term $t): bool => $t->is_active) !== [],
        ];
        // mehrere Nachfolger: der des Zielbegriffs, sonst der erste
        $successors = array_filter($relations, fn (array $r): bool => $r['type'] === RelationType::Successor->value);
        if (count(array_unique(array_column($successors, 'term_id'))) > 1) {
            $first = reset($successors);
            $own = $target->termRelations->firstWhere('relation_type', RelationType::Successor->value);
            $keep = $own !== null ? $own->related_term_id : ($first !== false ? $first['term_id'] : null);
            $relations = array_values(array_filter($relations, fn (array $r): bool => $r['type'] !== RelationType::Successor->value || $r['term_id'] === $keep));
        }
        $data['relations'] = $relations;
        $data['links'] = array_values(array_filter($links, fn (array $l): bool => $l['url'] !== (string) ($data['url'] ?? '')));

        $context = ['merged_from' => array_map(fn (Term $t): string => $t->id, $others), 'choices' => $choices];

        return DB::transaction(function () use ($target, $others, $all, $data, $user, $canEditOfficial, $context): Term {
            $anyPublished = array_filter($all, fn (Term $t): bool => $t->published_revision_id !== null) !== [];
            $target = $this->save($target, $data, $user, $canEditOfficial, null, 'merged', $context);
            $conflicts = 0;

            $events = [];
            foreach ($others as $other) {
                $wasPublished = $other->published_revision_id !== null;
                $other->merged_into_id = $target->id;
                $other->merged_at = now()->toImmutable();
                $other->published_revision_id = null;
                $other->save();
                // Frühere Weiterleitungen auf diesen Begriff zeigen jetzt direkt auf $target
                Term::query()->where('merged_into_id', $other->id)->update(['merged_into_id' => $target->id]);
                $conflicts += $this->moveOverrides($other, $target);
                if ($wasPublished) {
                    $events[] = TermPublicationEvent::query()->create([
                        'term_id' => $other->id, 'action' => 'merged', 'merged_into_id' => $target->id,
                    ] + Journal::eventActor($user));
                }
            }
            $this->lastMergeConflicts = $conflicts;
            if ($anyPublished) {
                $event = $this->markPublished($target, $user);
                if ($event !== null) {
                    $events[] = $event;
                }
            }
            if ($events !== []) {
                $this->newRelease($target->id, 'merged', $user, $events);
            }

            return $target->refresh();
        });
    }

    /**
     * Zusammenführung aus dem Master nachvollziehen (#180, A7): $other wird Weiterleitung auf $target, ohne neue
     * Revision von $target; persönliche Darstellungen gehen über; war $other öffentlich, steht «merged» im Change-Feed.
     */
    public function followMerge(Term $other, Term $target): void
    {
        $this->guardMaster($other);
        DB::transaction(function () use ($other, $target): void {
            $wasPublished = $other->published_revision_id !== null;
            $other->merged_into_id = $target->id;
            $other->merged_at = now()->toImmutable();
            $other->published_revision_id = null;
            $other->save();
            Term::query()->where('merged_into_id', $other->id)->update(['merged_into_id' => $target->id]);
            $this->moveOverrides($other, $target);
            if ($wasPublished) {
                $event = TermPublicationEvent::query()->create([
                    'term_id' => $other->id, 'action' => 'merged', 'merged_into_id' => $target->id,
                ] + Journal::eventActor(null));
                $this->newRelease($target->id, 'merged', null, [$event]);
            }
        });
    }

    /** Persönliche Darstellungen von $from auf $to übertragen; Rückgabe: Anzahl mit Widerspruch (bleiben bei $from). */
    private function moveOverrides(Term $from, Term $to): int
    {
        $conflicts = 0;
        foreach (TermUserOverride::query()->where('term_id', $from->id)->get() as $override) {
            $existing = TermUserOverride::query()->where('term_id', $to->id)->where('user_id', $override->user_id)->first();
            if ($existing === null) {
                $override->term_id = $to->id;
                $override->save();

                continue;
            }
            $conflict = false;
            foreach (TermUserOverride::FIELDS as $field) {
                $mine = $override->getAttribute($field);
                if ($mine === null || $mine === '' || $mine === []) {
                    continue;
                }
                $theirs = $existing->getAttribute($field);
                if ($theirs === null || $theirs === '' || $theirs === []) {
                    $existing->setAttribute($field, $mine);
                } elseif ($theirs !== $mine) {
                    $conflict = true;
                }
            }
            // ergänzte Werte ohne gleiche Freigabe brauchen eine neue Freigabe (#148)
            if ($existing->isDirty(TermUserOverride::FIELDS) && $existing->approved_organization_id !== $override->approved_organization_id) {
                $existing->forceFill(['approved_organization_id' => null, 'approved_by_id' => null, 'approved_at' => null]);
            }
            $existing->save();
            if ($conflict) {
                $conflicts++;
            } else {
                $override->delete();
            }
        }

        return $conflicts;
    }

    /**
     * Frühere Revision wiederherstellen (DEC-022): neue Revision mit deren gemeinsamen Feldern (nie Altfelder), auf
     * Wunsch gleich veröffentlicht. Die alte Revision bleibt unverändert. Ohne Abweichung entsteht keine Revision.
     *
     * @throws InvalidArgumentException unbekannte Revision, fehlende Kategorie/Herkunft, zusammengeführter Begriff
     * @throws OfficialFieldLocked ohne Recht für offizielle Felder
     */
    public function restore(Term $term, int $revision, ?User $user, bool $canEditOfficial, bool $publish = false): Term
    {
        /** @var TermRevision|null $source */
        $source = $term->revisions()->where('revision', $revision)->first();
        if ($source === null) {
            throw new InvalidArgumentException("Revision {$revision} gibt es nicht.");
        }
        $s = $source->snapshot;
        $data = [];
        foreach (self::TEXT as $field) {
            $data[$field] = $s[$field] ?? null;
        }
        $data += [
            'official_aliases' => (array) ($s['official_aliases'] ?? []),
            'alternative_aliases' => (array) ($s['alternative_aliases'] ?? []),
            'categories' => (array) ($s['categories'] ?? []),
            'sources' => (array) ($s['sources'] ?? []),
            'status' => TermStatus::normalize($s['status'] ?? $s['lifecycle_status'] ?? null),
            'is_active' => (bool) ($s['is_active'] ?? true),
            'valid_from' => $s['valid_from'] ?? null,
            'valid_until' => $s['valid_until'] ?? null,
            'translations' => (array) ($s['translations'] ?? []),
            'relations' => (array) ($s['relations'] ?? []),
            'links' => (array) ($s['links'] ?? []),
        ];

        return DB::transaction(function () use ($term, $data, $user, $canEditOfficial, $publish, $revision): Term {
            $term = $this->save($term, $data, $user, $canEditOfficial, null, 'restored', ['restored_from' => $revision]);

            return $publish ? $this->publish($term, $user) : $term;
        });
    }

    /** Veröffentlichung zurückziehen: Begriff ist danach nicht mehr öffentlich (Tombstone im Change-Feed). */
    public function unpublish(Term $term, ?User $user): Term
    {
        $this->guardMaster($term);
        if ($term->published_revision_id === null) {
            return $term;
        }

        return DB::transaction(function () use ($term, $user): Term {
            $term->published_revision_id = null;
            $term->save();
            $event = TermPublicationEvent::query()->create(['term_id' => $term->id, 'action' => 'unpublished'] + Journal::eventActor($user));
            $this->newRelease($term->id, 'unpublished', $user, [$event]);

            return $term->refresh();
        });
    }

    /**
     * Abbild eines Begriffs für Revisionen (Grundlage von API/Export). Nur gemeinsame Felder; Listen sortiert, damit
     * die Reihenfolge allein keine Änderung ergibt.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Term $term): array
    {
        $term->loadMissing(['categories', 'sources', 'aliases', 'translations', 'termRelations', 'links']);
        $aliases = function (string $type) use ($term): array {
            $list = $term->aliases->where('alias_type', $type)->pluck('alias')->map(fn ($a): string => (string) $a)->values()->all();
            sort($list);

            return $list;
        };
        /**
         * @param  iterable<Category|Source>  $items
         * @return list<string>
         */
        $keys = function (iterable $items): array {
            $keys = [];
            foreach ($items as $item) {
                $keys[] = (string) $item->key;
            }
            sort($keys);

            return $keys;
        };

        $snapshot = [];
        foreach (self::TEXT as $field) {
            $snapshot[$field] = $term->{$field};
        }

        // Weitere Links (#536) nur, wenn vorhanden: Abbilder ohne Links bleiben wie bisher (gleiche Prüfsummen)
        $links = $term->links->map(fn (TermLink $l): array => ['url' => (string) $l->url, 'title' => $l->title])->values()->all();

        return [
            'id' => $term->id,
            'slug' => $term->slug,
            ...$snapshot,
            'official_aliases' => $aliases('official'),
            'alternative_aliases' => $aliases('alternative'),
            'search_aliases' => $aliases('search'),
            'categories' => $keys($term->categories),
            'sources' => $keys($term->sources),
            'status' => $term->status,
            'is_active' => $term->is_active,
            'valid_from' => $term->valid_from?->toDateString(),
            'valid_until' => $term->valid_until?->toDateString(),
            'translations' => $this->translationsOf($term),
            'relations' => $this->relationsOf($term),
            ...($links === [] ? [] : ['links' => $links]),
        ];
    }

    /**
     * Beziehungen fürs Abbild (X2, #283): Art und Ziel, sortiert.
     *
     * @return list<array{type: string, term_id: string}>
     */
    private function relationsOf(Term $term): array
    {
        $out = [];
        foreach ($term->termRelations as $relation) {
            $out[] = ['type' => $relation->relation_type, 'term_id' => $relation->related_term_id];
        }
        usort($out, fn (array $a, array $b): int => [$a['type'], $a['term_id']] <=> [$b['type'], $b['term_id']]);

        return $out;
    }

    /** @param  list<array{type: string, term_id: string}>  $relations */
    private function syncRelations(Term $term, array $relations): void
    {
        $term->termRelations()->delete();
        foreach ($relations as $relation) {
            $term->termRelations()->create(['related_term_id' => $relation['term_id'], 'relation_type' => $relation['type']]);
        }
    }

    /**
     * Beziehungen prüfen (X2, #283): bekannte Art, bestehender Begriff (zusammengeführt → dessen Ziel), nicht der
     * Begriff selbst, höchstens ein Nachfolger; doppelte entfallen.
     *
     * @return list<array{type: string, term_id: string}>
     */
    private function normalizeRelations(mixed $data, ?string $self): array
    {
        $out = [];
        foreach ((array) $data as $row) {
            $row = (array) $row;
            $type = RelationType::fromAny((string) ($row['type'] ?? ''));
            if ($type === null) {
                throw new InvalidArgumentException('Beziehung «'.($row['type'] ?? '').'» ist unbekannt.');
            }
            $target = Term::query()->find((string) ($row['term_id'] ?? ''));
            if ($target !== null && $target->merged_into_id !== null) {
                $target = $target->mergeTarget();
            }
            if ($target === null) {
                throw new InvalidArgumentException('Begriff für die Beziehung «'.$type->label().'» gibt es nicht.');
            }
            if ($target->id === $self) {
                throw new InvalidArgumentException('Ein Begriff kann nicht mit sich selbst verbunden werden.');
            }
            $out[$type->value.'|'.$target->id] = ['type' => $type->value, 'term_id' => (string) $target->id];
        }
        $out = array_values($out);
        if (count(array_filter($out, fn (array $r): bool => $r['type'] === RelationType::Successor->value)) > 1) {
            throw new InvalidArgumentException('Höchstens ein Nachfolger.');
        }
        usort($out, fn (array $a, array $b): int => [$a['type'], $a['term_id']] <=> [$b['type'], $b['term_id']]);

        return $out;
    }

    /**
     * Übersetzungen fürs Abbild (X1, #282): Sprache → Felder, nur Sprachen mit Inhalt, feste Reihenfolge.
     *
     * @return array<string, array<string, string|null>>
     */
    private function translationsOf(Term $term): array
    {
        $out = [];
        foreach (Locale::translated() as $locale) {
            $row = $term->translations->firstWhere('locale', $locale);
            if ($row instanceof TermTranslation) {
                $out[$locale] = array_combine(TermTranslation::FIELDS, array_map(fn (string $f): ?string => $row->{$f}, TermTranslation::FIELDS));
            }
        }

        return $out;
    }

    /**
     * Weitere Links prüfen (#536): http(s), höchstens 500 Zeichen, Titel höchstens 120, ohne Doppel, höchstens 30.
     *
     * @return list<array{url: string, title: string|null}>
     */
    private function normalizeLinks(mixed $links): array
    {
        $out = [];
        foreach ((array) $links as $link) {
            $link = is_array($link) ? $link : ['url' => (string) $link];
            $url = trim((string) ($link['url'] ?? ''));
            $title = trim((string) ($link['title'] ?? ''));
            if ($url === '') {
                continue;
            }
            if (preg_match('#^https?://\S+$#i', $url) !== 1 || mb_strlen($url) > 500) {
                throw new InvalidArgumentException("Link «{$url}» muss mit http:// oder https:// beginnen (höchstens 500 Zeichen).");
            }
            if (mb_strlen($title) > 120) {
                throw new InvalidArgumentException("Titel des Links «{$title}» höchstens 120 Zeichen.");
            }
            $out[$url] ??= ['url' => $url, 'title' => $title === '' ? null : $title];
        }
        if (count($out) > 30) {
            throw new InvalidArgumentException('Höchstens 30 weitere Links je Begriff.');
        }

        return array_values($out);
    }

    /**
     * Neuer Hauptlink (#536): der bisherige wird zum ersten weiteren Link, der neue verschwindet aus den weiteren
     * (so wird «zum Hauptlink machen» ein Tausch).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function keepPreviousUrl(Term $term, array $values): array
    {
        $old = (string) ($term->url ?? '');
        $new = (string) ($values['url'] ?? '');
        if ($old === $new) {
            if (array_key_exists('links', $values) && $new !== '') {
                $values['links'] = array_values(array_filter($values['links'], fn (array $l): bool => $l['url'] !== $new));
            }

            return $values;
        }
        $links = $values['links'] ?? $term->links()->get()->map(fn (TermLink $l): array => ['url' => (string) $l->url, 'title' => $l->title])->all();
        $links = array_values(array_filter($links, fn (array $l): bool => $l['url'] !== $new));
        if ($old !== '' && ! in_array($old, array_column($links, 'url'), true)) {
            array_unshift($links, ['url' => $old, 'title' => null]);
        }
        $values['links'] = $links;

        return $values;
    }

    /** @param  list<array{url: string, title: string|null}>  $links */
    private function syncLinks(Term $term, array $links): void
    {
        $term->links()->delete();
        foreach ($links as $n => $link) {
            $term->links()->create(['url' => $link['url'], 'title' => $link['title'], 'sort_order' => $n]);
        }
    }

    /** @param  array<string, array<string, string|null>>  $translations */
    private function syncTranslations(Term $term, array $translations): void
    {
        $term->translations()->whereNotIn('locale', array_keys($translations))->delete();
        foreach ($translations as $locale => $fields) {
            $term->translations()->updateOrCreate(['locale' => $locale], $fields);
        }
    }

    /** Prüfsumme über alle veröffentlichten Revisionen (gleiche Daten → gleiche Prüfsumme). */
    public function checksum(): string
    {
        $rows = Term::query()->published()->with('publishedRevision')->orderBy('id')->get()
            ->map(fn (Term $t): array => [$t->id, $t->publishedRevision?->revision, $t->publishedRevision?->snapshot])
            ->all();

        return hash('sha256', (string) json_encode($rows, JSON_UNESCAPED_UNICODE));
    }

    // ---------- intern ----------

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, bool $creating): array
    {
        $values = [];
        foreach (self::TEXT as $field) {
            if (array_key_exists($field, $data)) {
                $value = trim((string) ($data[$field] ?? ''));
                $values[$field] = $value === '' ? null : $value;
            }
        }

        if (isset($values['short_description']) && mb_strlen($values['short_description']) > 160) {
            throw new InvalidArgumentException('Kurzbeschreibung höchstens 160 Zeichen.');
        }
        if (isset($values['url']) && preg_match('#^https?://\S+$#i', $values['url']) !== 1) {
            throw new InvalidArgumentException('URL muss mit http:// oder https:// beginnen.');
        }
        if (array_key_exists('lifecycle_status', $data) && ! array_key_exists('status', $data)) {
            $data['status'] = $data['lifecycle_status'];   // gespeicherte Vorschläge bis 0.13 (#330)
        }
        if (array_key_exists('status', $data)) {
            $status = TermStatus::fromAny((string) $data['status']);   // Wert, bisheriger Wert oder Label
            if ($status === null) {
                throw new InvalidArgumentException('Status «'.$data['status'].'» ist unbekannt.');
            }
            $values['status'] = $status->value;
        }
        if (array_key_exists('is_active', $data)) {
            $values['is_active'] = (bool) $data['is_active'];
        }
        foreach (['valid_from', 'valid_until'] as $field) {
            if (array_key_exists($field, $data)) {
                $date = trim((string) ($data[$field] ?? ''));
                if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
                    throw new InvalidArgumentException("Datum «{$date}» im Format JJJJ-MM-TT angeben.");
                }
                $values[$field] = $date === '' ? null : $date;
            }
        }
        foreach (['official_aliases', 'alternative_aliases'] as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = $this->list($data[$field]);
                foreach ($values[$field] as $alias) {
                    if (mb_strlen($alias) > 120) {
                        throw new InvalidArgumentException("Schreibweise «{$alias}» höchstens 120 Zeichen.");
                    }
                }
            }
        }
        if (array_key_exists('categories', $data)) {
            $values['categories'] = $this->resolve(Category::class, $this->list($data['categories']), 'Kategorie');
        }
        if (array_key_exists('sources', $data)) {
            $values['sources'] = $this->resolve(Source::class, $this->list($data['sources']), 'Herkunft');
        }

        if (array_key_exists('translations', $data)) {
            $values['translations'] = $this->normalizeTranslations($data['translations']);
        }
        if (array_key_exists('links', $data)) {
            $values['links'] = $this->normalizeLinks($data['links']);
        }
        // Recherche (#479): nur «KI-unterstützt» lässt sich so setzen; «geprüft» und leer ändern nichts
        if (array_key_exists('research_basis', $data)) {
            $basis = $data['research_basis'];
            $case = is_bool($basis) ? ($basis ? ResearchBasis::AiAssisted : null) : ResearchBasis::fromAny((string) $basis);
            if ($case === null && ! in_array($basis, [null, '', false], true)) {
                throw new InvalidArgumentException('Recherche «'.(is_scalar($basis) ? $basis : '').'» ist unbekannt (KI-unterstützt oder leer).');
            }
            if ($case === ResearchBasis::AiAssisted) {
                $values['research_basis'] = $case->value;
            }
        }

        if ($creating) {
            $names = array_filter([$values['official_abbreviation'] ?? null, $values['official_name'] ?? null]);
            if ($names === []) {
                throw new InvalidArgumentException('Abkürzung oder Bezeichnung angeben.');
            }
        }

        return $values;
    }

    /**
     * Übersetzungen prüfen (X1, #282): nur fr/it/en, leere Felder → null, Sprachen ganz ohne Inhalt entfallen.
     *
     * @return array<string, array<string, string|null>>
     */
    private function normalizeTranslations(mixed $data): array
    {
        $out = [];
        foreach ((array) $data as $locale => $fields) {
            if (! in_array($locale, Locale::translated(), true)) {
                throw new InvalidArgumentException("Sprache «{$locale}» wird nicht übersetzt (erlaubt: ".implode(', ', Locale::translated()).').');
            }
            $row = [];
            foreach (TermTranslation::FIELDS as $field) {
                $value = trim((string) (((array) $fields)[$field] ?? ''));
                $row[$field] = $value === '' ? null : $value;
            }
            if (isset($row['short_description']) && mb_strlen($row['short_description']) > 160) {
                throw new InvalidArgumentException('Kurzbeschreibung ('.$locale.') höchstens 160 Zeichen.');
            }
            if (array_filter($row) !== []) {
                $out[$locale] = $row;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Offizielle Felder: ohne Recht nur leere Felder setzen, nie ändern oder leeren.
     *
     * @param  array<string, mixed>  $values
     */
    private function guardOfficial(Term $term, array $values): void
    {
        foreach (['official_abbreviation', 'official_name'] as $field) {
            if (array_key_exists($field, $values) && $term->{$field} !== null && $values[$field] !== $term->{$field}) {
                throw new OfficialFieldLocked($field);
            }
        }
        if (array_key_exists('official_aliases', $values)) {
            $current = $term->aliases()->where('alias_type', 'official')->pluck('alias')->sort()->values()->all();
            /** @var list<string> $new */
            $new = $values['official_aliases'];
            sort($new);
            if ($current !== [] && $current !== $new) {
                throw new OfficialFieldLocked('official_aliases');
            }
        }
    }

    /**
     * Aliase neu schreiben: offizielle, alternative Schreibweisen und Suchbegriffe (Text search_terms, «;» oder «,»).
     *
     * @param  array<string, mixed>  $values
     */
    private function syncAliases(Term $term, array $values): void
    {
        $current = $term->aliases()->get();
        $official = $values['official_aliases'] ?? $current->where('alias_type', 'official')->pluck('alias')->all();
        $alternative = $values['alternative_aliases'] ?? $current->where('alias_type', 'alternative')->pluck('alias')->all();

        $term->aliases()->delete();
        foreach (array_unique((array) $official) as $alias) {
            $term->aliases()->create(['alias' => $alias, 'alias_type' => 'official', 'locale' => 'de']);
        }
        foreach (array_unique((array) $alternative) as $alias) {
            $term->aliases()->create(['alias' => $alias, 'alias_type' => 'alternative', 'locale' => 'de']);
        }
        // Suchbegriffe nur als Aliase (E1, #266): Text aus dem Formular bzw. Excel, sonst die bisherigen
        $search = array_key_exists('search_terms', $values)
            ? $this->list(preg_split('/[;,]/', (string) $values['search_terms']) ?: [])
            : $current->where('alias_type', 'search')->pluck('alias')->all();
        foreach (array_unique($search) as $alias) {
            $term->aliases()->create(['alias' => $alias, 'alias_type' => 'search', 'locale' => 'de']);
        }
    }

    /**
     * Neuer Datenstand; die Ereignisse dieses Schritts werden ihm zugeordnet.
     *
     * @param  list<TermPublicationEvent>  $events
     */
    private function newRelease(?string $termId, string $action, ?User $user, array $events): void
    {
        $release = PublicationRelease::query()->create([
            'term_id' => $termId,
            'action' => $action,
            'checksum' => $this->checksum(),
            'term_count' => Term::query()->published()->count(),
            'published_by_id' => $user?->id,
        ]);
        TermPublicationEvent::query()->whereKey(array_map(fn (TermPublicationEvent $e): int => $e->id, $events))
            ->update(['publication_release_id' => $release->id]);
    }

    /** Slug aus Bezeichnung bzw. Abkürzung, eindeutig mit -2, -3 … */
    private function uniqueSlug(Term $term): string
    {
        $base = Str::slug((string) ($term->official_name ?: $term->official_abbreviation), '-', 'de') ?: 'begriff';
        $slug = $base;
        for ($i = 2; Term::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * Liste aus Array oder Text mit «;» – getrimmt, ohne Leere und Doppelte.
     *
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(';', (string) $value);
        $items = array_map(fn ($v): string => trim((string) $v), $items);

        return array_values(array_unique(array_filter($items, fn (string $v): bool => $v !== '')));
    }

    /**
     * Schlüssel, Kürzel oder Label einer Liste → IDs; Unbekanntes ist ein Fehler.
     *
     * @param  class-string<Category|Source>  $model
     * @param  list<string>  $refs
     * @return list<string>
     */
    private function resolve(string $model, array $refs, string $what): array
    {
        $ids = [];
        foreach ($refs as $ref) {
            $id = $model::query()
                ->where('key', $ref)
                ->orWhere('abbreviation', $ref)
                ->orWhere('label', $ref)
                ->orWhere('name', $ref)
                ->value('id');
            if ($id === null) {
                throw new InvalidArgumentException("{$what} «{$ref}» ist unbekannt.");
            }
            $ids[] = (string) $id;
        }

        return array_values(array_unique($ids));
    }
}
