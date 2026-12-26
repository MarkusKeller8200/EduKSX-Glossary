<?php

namespace App\Proposals;

use App\Access\BasicRights;
use App\Access\Sso\IdentOrganizations;
use App\Enums\Locale;
use App\Enums\ResearchBasis;
use App\Enums\TermStatus;
use App\Glossary\ExcelFormat;
use App\Glossary\GlossaryService;
use App\Glossary\Journal;
use App\Glossary\OfficialFieldLocked;
use App\Models\Category;
use App\Models\Proposal;
use App\Models\ProposalEvent;
use App\Models\ServiceAccount;
use App\Models\Source;
use App\Models\Term;
use App\Models\TermRevision;
use App\Models\TermTranslation;
use App\Models\User;
use App\Organizations\OrganizationService;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Einzige Stelle für Vorschläge (#113, DEC-022, DEC-024): Einreichen (Konto mit «propose» oder Servicekonto mit
 * Scope), Rückfrage und Antwort, Annehmen mit feldweiser Konfliktprüfung, Ablehnen mit Begründung, Zurückziehen.
 *
 * - Eine Korrektur nennt die veröffentlichte Revision als Basis; gespeichert werden nur die geänderten Felder.
 * - Annehmen (Recht «moderate») schreibt über GlossaryService::save eine neue Revision als **Entwurf** (Kontext
 *   «vorschlag»); veröffentlicht wird getrennt mit «publish». Felder mit Konflikt (seit der Basis geändert) werden
 *   nie still überschrieben: die Moderation wählt die Felder ausdrücklich.
 * - Nie öffentlich. Personenbezug 24 Monate nach Abschluss bzw. bei Kontolöschung entfernt («Community»).
 */
final class ProposalService
{
    /** Felder, die vorgeschlagen werden können (Positivliste) → Bezeichnung. */
    public const FIELDS = [
        'official_abbreviation' => 'Abkürzung',
        'official_name' => 'Bezeichnung',
        'short_description' => 'Kurzbeschreibung',
        'description' => 'Beschreibung',
        'url' => 'Hauptlink',
        'links' => 'Weitere Links',
        'alternative_aliases' => 'Alternative Schreibweisen',
        'categories' => 'Kategorien',
        // alle Felder (#588)
        'official_aliases' => 'Aliase offiziell',
        'sources' => 'Herkunft',
        'search_terms' => 'Suchbegriffe',
        'note' => 'Notiz',
        'status' => 'Status',
        'valid_from' => 'Gültig ab',
        'valid_until' => 'Gültig bis',
        'is_active' => 'Aktiv',
        'translations' => 'Übersetzungen',
        'research_basis' => 'Recherche',
    ];

    /** Listenfelder. */
    public const LIST_FIELDS = ['alternative_aliases', 'categories', 'official_aliases', 'sources'];

    /** Felder des Formulars «Begriff vorschlagen» auf der Website; die übrigen nur über die API (#588). */
    public const FORM_FIELDS = ['official_abbreviation', 'official_name', 'short_description', 'description', 'url', 'links', 'alternative_aliases', 'categories'];

    /** Felder, die allein keinen Vorschlag ergeben (Kennzeichen). */
    private const MARKERS = ['research_basis'];

    /** Aufbewahrung mit Personenbezug nach Abschluss (Entscheid 08.11.2026). */
    public const RETENTION_MONTHS = 24;

    public function __construct(private readonly GlossaryService $glossary) {}

    /**
     * Vorschlag einreichen. $term null = neuer Begriff. $values: Felder aus FIELDS (Listen als Array oder «a; b»).
     *
     * @param  array<string, mixed>  $values
     * @param  string|null  $source  Weg des Servicekontos für die Historie, z. B. «mcp» (API-Guideline D5)
     *
     * @throws InvalidArgumentException bei ungültigen oder fehlenden Angaben
     */
    public function submit(?Term $term, array $values, ?string $reason, ?User $user, ?ServiceAccount $service = null, ?string $source = null): Proposal
    {
        if ($user === null && $service === null) {
            throw new InvalidArgumentException('Vorschläge brauchen ein Konto oder ein Servicekonto.');
        }
        BasicRights::use('propose', $user);   // abschaltbar und Mengengrenze je Person (RO12 GK8, GK9)
        if ($term !== null && $term->merged_into_id !== null) {
            throw new InvalidArgumentException('Der Begriff wurde zusammengeführt.');
        }
        $values = $this->clean($values);
        $base = null;
        if ($term !== null) {
            // Basis: veröffentlichter Stand, bei Entwürfen (#588) der aktuelle Arbeitsstand
            $base = $term->publishedRevision ?? TermRevision::query()->where('term_id', $term->id)->where('revision', $term->revision)->first();
            if ($base === null) {
                throw new InvalidArgumentException('Zu diesem Begriff gibt es noch keinen Stand.');
            }
            $snapshot = $base->snapshot;
            if (isset($values['translations'])) {
                $values['translations'] = self::overlayTranslations((array) ($snapshot['translations'] ?? []), $values['translations'], true);
                if ($values['translations'] === []) {
                    unset($values['translations']);
                }
            }
            // nur Felder, die sich vom Stand der Basis unterscheiden
            $values = array_filter($values, fn (mixed $v, string $f): bool => $this->norm($v) !== $this->norm($snapshot[$f] ?? null),
                ARRAY_FILTER_USE_BOTH);
            if (array_diff_key($values, array_flip(self::MARKERS)) === []) {
                throw new InvalidArgumentException('Der Vorschlag ändert nichts am bisherigen Stand.');
            }
        } elseif (($values['official_abbreviation'] ?? '') === '' && ($values['official_name'] ?? '') === '') {
            throw new InvalidArgumentException('Für einen neuen Begriff Abkürzung oder Bezeichnung angeben.');
        }
        $reason = trim((string) $reason);
        if (mb_strlen($reason) > 2000) {
            throw new InvalidArgumentException('Begründung höchstens 2000 Zeichen.');
        }
        $label = $service !== null ? 'Servicekonto «'.$service->name.'»' : (string) Journal::actorLabel($user);
        // Mitglieder einer Organisation: zuerst Bestätigung durch einen Organisations-Admin (#148); Vorschläge von
        // Organisations-Admins und Servicekonten gehen direkt in die Moderation
        $member = $service === null ? app(OrganizationService::class)->membershipOf($user) : null;
        // Zugehörigkeit nur aus dem Token von EduKSX-Ident: Der Vorschlag nennt die Organisation nicht (GR6)
        $member = $member !== null && $member->exists && $member->isActive() ? $member : null;
        // In einer Organisation, die Ident führt, sind deren Organisations-Admins nur in ihrer Sitzung bekannt: Niemand würde
        // benachrichtigt, der Vorschlag bliebe liegen. Er geht darum direkt in die Moderation (#186)
        $status = $member !== null && ! IdentOrganizations::leads($member->organization) && ! app(OrganizationService::class)->mayManage($user, $member->organization) ? Proposal::ORG_REVIEW : 'submitted';

        return DB::transaction(function () use ($term, $values, $reason, $user, $service, $source, $base, $label, $member, $status): Proposal {
            $proposal = Proposal::query()->create([
                'proposal_type' => $term === null ? 'new' : 'change',
                'term_id' => $term?->id,
                'base_revision' => $base?->revision,
                'changes' => $values,
                'reason' => $reason === '' ? null : $reason,
                'status' => $status,
                'organization_id' => $member?->organization_id,
                'author_id' => $user?->id,
                'service_account_id' => $service?->id,
                'author_label' => $label,
            ]);
            $this->event($proposal, 'submitted', $user, true, null, $service !== null ? ['service_account' => $service->id, ...($source !== null ? ['source' => $source] : [])] : null, $label);

            return $proposal;
        });
    }

    /** Rückfrage der Moderation an die einreichende Person. */
    public function ask(Proposal $proposal, User $moderator, string $message): void
    {
        $this->requireModeration($proposal);
        $this->requireText($message, 'Bitte die Rückfrage formulieren.');
        DB::transaction(function () use ($proposal, $moderator, $message): void {
            $proposal->forceFill(['status' => 'query'])->save();
            $this->event($proposal, 'query', $moderator, false, $message);
        });
    }

    /** Antwort der einreichenden Person; der Vorschlag geht zurück an die Moderation. */
    public function answer(Proposal $proposal, User $author, string $message): void
    {
        $this->requireAuthor($proposal, $author);
        if ($proposal->status !== 'query') {
            throw new InvalidArgumentException('Zu diesem Vorschlag gibt es keine offene Rückfrage.');
        }
        $this->requireText($message, 'Bitte eine Antwort eingeben.');
        DB::transaction(function () use ($proposal, $author, $message): void {
            $proposal->forceFill(['status' => 'submitted'])->save();
            $this->event($proposal, 'reply', $author, true, $message);
        });
    }

    public function withdraw(Proposal $proposal, User $author): void
    {
        $this->requireAuthor($proposal, $author);
        $this->requireOpen($proposal);
        DB::transaction(function () use ($proposal, $author): void {
            $proposal->forceFill(['status' => 'withdrawn', 'resolved_at' => now()])->save();
            $this->event($proposal, 'withdrawn', $author, true);
        });
    }

    /** Zurückziehen durch das Servicekonto, das den Vorschlag eingereicht hat (API, #347). */
    public function withdrawByService(Proposal $proposal, ServiceAccount $service): void
    {
        if ($proposal->service_account_id !== $service->id) {
            throw new InvalidArgumentException('Nur das einreichende Servicekonto kann den Vorschlag zurückziehen.');
        }
        $this->requireOpen($proposal);
        DB::transaction(function () use ($proposal, $service): void {
            $proposal->forceFill(['status' => 'withdrawn', 'resolved_at' => now()])->save();
            $this->event($proposal, 'withdrawn', null, true, null, ['service_account' => $service->id], 'Servicekonto «'.$service->name.'»');
        });
    }

    public function reject(Proposal $proposal, User $moderator, string $reason): void
    {
        $this->requireModeration($proposal);
        $this->requireText($reason, 'Bitte eine Begründung für die Ablehnung angeben.');
        DB::transaction(function () use ($proposal, $moderator, $reason): void {
            $proposal->forceFill(['status' => 'rejected', 'resolved_at' => now()])->save();
            $this->event($proposal, 'rejected', $moderator, false, $reason);
        });
    }

    /**
     * Annehmen: die gewählten Felder als neue Revision (Entwurf). Neue Begriffe werden angelegt.
     *
     * @param  list<string>  $fields  übernommene Felder (bei Konflikt ausdrücklich wählen)
     *
     * @throws InvalidArgumentException|OfficialFieldLocked
     */
    public function accept(Proposal $proposal, User $moderator, array $fields, bool $canEditOfficial, ?string $note = null): Term
    {
        $this->requireModeration($proposal);
        $data = array_intersect_key($proposal->changes, array_flip($fields));
        if ($data === []) {
            throw new InvalidArgumentException('Mindestens ein Feld übernehmen – oder den Vorschlag ablehnen.');
        }
        $term = $proposal->proposal_type === 'change' ? $proposal->term : null;
        if ($proposal->proposal_type === 'change' && $term === null) {
            throw new InvalidArgumentException('Den Begriff gibt es nicht mehr.');
        }
        if ($term !== null && $term->merged_into_id !== null) {
            throw new InvalidArgumentException('Der Begriff wurde zusammengeführt; Vorschlag bitte ablehnen oder neu erfassen.');
        }

        return DB::transaction(function () use ($proposal, $moderator, $data, $term, $canEditOfficial, $note, $fields): Term {
            $context = ['via' => 'vorschlag', 'proposal_id' => $proposal->id, 'proposal_number' => $proposal->number, 'proposed_by' => $proposal->author_label];
            if (isset($data['translations'])) {
                // Übersetzungen (#588): nur die vorgeschlagenen Sprachen und Felder über den aktuellen Stand legen
                $current = $term !== null ? (array) ($this->glossary->snapshot($term)['translations'] ?? []) : [];
                $data['translations'] = self::overlayTranslations($current, (array) $data['translations'], false);
            }
            $result = $this->glossary->save($term, $data, $moderator, $canEditOfficial, null, 'updated', $context);
            $proposal->forceFill([
                'status' => 'accepted', 'resolved_at' => now(),
                'result_term_id' => $result->id, 'result_revision' => $result->revision,
            ])->save();
            $skipped = array_values(array_diff(array_keys($proposal->changes), $fields));
            $this->event($proposal, 'accepted', $moderator, false, $note, [
                'revision' => $result->revision, 'fields' => array_keys($data), 'skipped' => $skipped,
            ]);

            return $result;
        });
    }

    /**
     * Feldweiser Vergleich für die Moderation: Basis (veröffentlicht beim Einreichen), aktueller Arbeitsstand und
     * Vorschlag. Konflikt = das Feld hat sich seit der Basis geändert.
     *
     * @return list<array{feld: string, label: string, basis: mixed, aktuell: mixed, vorschlag: mixed, konflikt: bool, erledigt: bool}>
     */
    public function compare(Proposal $proposal): array
    {
        $base = [];
        $current = [];
        if ($proposal->proposal_type === 'change' && $proposal->term !== null) {
            $base = TermRevision::query()->where('term_id', $proposal->term_id)->where('revision', $proposal->base_revision)
                ->value('snapshot') ?? [];
            $base = is_array($base) ? $base : (array) json_decode((string) $base, true);
            $current = $this->glossary->snapshot($proposal->term);
        }
        $rows = [];
        foreach ($proposal->changes as $field => $value) {
            $b = $base[$field] ?? null;
            $c = $current[$field] ?? null;
            if ($field === 'translations' && is_array($value)) {
                $value = self::overlayTranslations((array) $c, $value, false);   // Anzeige: Vorschlag über dem aktuellen Stand
            }
            $rows[] = [
                'feld' => (string) $field,
                'label' => self::FIELDS[$field] ?? (string) $field,
                'basis' => $b,
                'aktuell' => $c,
                'vorschlag' => $value,
                'konflikt' => $proposal->proposal_type === 'change' && $this->norm($b) !== $this->norm($c),
                'erledigt' => $proposal->proposal_type === 'change' && $this->norm($c) === $this->norm($value),
            ];
        }

        return $rows;
    }

    /** Personenbezug abgeschlossener Vorschläge nach Ablauf der Frist entfernen; Anzahl. */
    public function anonymizeResolvedBefore(DateTimeInterface $before): int
    {
        $ids = Proposal::query()->whereNotNull('resolved_at')->where('resolved_at', '<', $before)
            ->where(fn ($q) => $q->whereNotNull('author_id')->orWhere('author_label', '!=', Proposal::ANONYMOUS))
            ->whereNull('service_account_id')->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
        $this->anonymize($ids);

        return count($ids);
    }

    /** Kontolöschung: Vorschläge der Person ohne Personenbezug (Journal::forget). */
    public static function forget(User $user): void
    {
        $ids = Proposal::query()->where('author_id', $user->id)->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
        (new self(app(GlossaryService::class)))->anonymize($ids);
        ProposalEvent::query()->where('actor_id', $user->id)->toBase()->update(['actor_id' => null]);
    }

    // ---------- intern ----------

    /** @param  array<int, string>  $ids */
    private function anonymize(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        Proposal::query()->whereIn('id', $ids)->toBase()->update(['author_id' => null, 'author_label' => Proposal::ANONYMOUS]);
        ProposalEvent::query()->whereIn('proposal_id', $ids)->where('is_by_author', true)->toBase()
            ->update(['actor_id' => null, 'actor_label' => Proposal::ANONYMOUS]);
    }

    /**
     * Nur Felder der Positivliste; Texte getrimmt, Listen als Liste, Kategorien als bekannte Schlüssel.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        $out = [];
        foreach (array_keys(self::FIELDS) as $field) {
            if (! array_key_exists($field, $values)) {
                continue;
            }
            $v = $values[$field];
            if ($field === 'links') {
                // Weitere Links (#536): Liste aus {url, title}, «Titel | URL»-Texten oder ein Text wie im Excel
                $out[$field] = self::links($v);

                continue;
            }
            if (in_array($field, self::LIST_FIELDS, true)) {
                $list = is_array($v) ? $v : explode(';', (string) $v);
                $list = array_values(array_unique(array_filter(array_map(fn (mixed $x): string => is_scalar($x) ? trim((string) $x) : '', $list), fn (string $x): bool => $x !== '')));
                $out[$field] = $list;
            } elseif ($field === 'translations') {
                $out[$field] = self::translations($v);
            } elseif ($field === 'is_active') {
                $out[$field] = is_bool($v) ? $v : ! in_array(mb_strtolower(trim((string) (is_scalar($v) ? $v : ''))), ['nein', 'n', 'no', '0', 'false', 'falsch', ''], true);
            } elseif ($field === 'status') {
                $status = TermStatus::fromAny(is_scalar($v) ? (string) $v : null);
                if ($status === null) {
                    throw new InvalidArgumentException('Status «'.(is_scalar($v) ? $v : '').'» ist unbekannt.');
                }
                $out[$field] = $status->value;
            } elseif ($field === 'research_basis') {
                // nur «KI-unterstützt» kann vorgeschlagen werden; «geprüft» bestätigt ein Mensch (#479)
                if (ResearchBasis::fromAny(is_scalar($v) ? (string) $v : null) !== ResearchBasis::AiAssisted) {
                    throw new InvalidArgumentException('«Recherche» kann nur als «ai_assisted» (KI-unterstützt) vorgeschlagen werden.');
                }
                $out[$field] = ResearchBasis::AiAssisted->value;
            } elseif (in_array($field, ['valid_from', 'valid_until'], true)) {
                $date = trim(is_scalar($v) ? (string) $v : '');
                if ($date !== '' && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) {
                    throw new InvalidArgumentException('«'.self::FIELDS[$field].'» als Datum JJJJ-MM-TT angeben.');
                }
                $out[$field] = $date === '' ? null : $date;
            } else {
                $text = trim(is_scalar($v) ? (string) $v : '');
                if (mb_strlen($text) > (in_array($field, ['description', 'note'], true) ? 5000 : ($field === 'search_terms' ? 1000 : 255))) {
                    throw new InvalidArgumentException('«'.self::FIELDS[$field].'» ist zu lang.');
                }
                $out[$field] = $text;
            }
        }
        $short = $out['short_description'] ?? '';
        if (is_string($short) && $short !== '' && mb_strlen($short) > 160) {
            throw new InvalidArgumentException('Kurzbeschreibung höchstens 160 Zeichen.');
        }
        $url = $out['url'] ?? '';
        if (is_string($url) && $url !== '' && preg_match('#^https?://\S+$#i', $url) !== 1) {
            throw new InvalidArgumentException('URL muss mit http:// oder https:// beginnen.');
        }
        if (isset($out['sources']) && is_array($out['sources'])) {
            $keys = array_values(array_filter($out['sources'], 'is_string'));
            $known = Source::query()->whereIn('key', $keys)->pluck('key')->map(fn ($k): string => (string) $k)->all();
            $unknown = array_diff($keys, $known);
            if ($unknown !== []) {
                throw new InvalidArgumentException('Unbekannte Herkunft: '.implode(', ', $unknown).'.');
            }
        }
        if (isset($out['categories']) && is_array($out['categories'])) {
            $keys = array_values(array_filter($out['categories'], 'is_string'));
            $known = Category::query()->whereIn('key', $keys)->pluck('key')->map(fn ($k): string => (string) $k)->all();
            $unknown = array_diff($keys, $known);
            if ($unknown !== []) {
                throw new InvalidArgumentException('Unbekannte Kategorie: '.implode(', ', $unknown).'.');
            }
        }

        return $out;
    }

    /**
     * Weitere Links eines Vorschlags prüfen (#536).
     *
     * @return list<array{url: string, title: string|null}>
     */
    private static function links(mixed $value): array
    {
        $items = is_array($value) ? $value : ExcelFormat::links((string) $value);
        $out = [];
        foreach ($items as $item) {
            $item = is_array($item) ? $item : (ExcelFormat::links((string) $item)[0] ?? ['url' => '', 'title' => null]);
            $url = trim((string) ($item['url'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            if ($url === '') {
                continue;
            }
            if (preg_match('#^https?://\S+$#i', $url) !== 1 || mb_strlen($url) > 500 || mb_strlen($title) > 120) {
                throw new InvalidArgumentException("Weiterer Link «{$url}»: mit http:// oder https:// beginnen, Titel höchstens 120 Zeichen.");
            }
            $out[$url] ??= ['url' => $url, 'title' => $title === '' ? null : $title];
        }
        if (count($out) > 30) {
            throw new InvalidArgumentException('Höchstens 30 weitere Links.');
        }

        return array_values($out);
    }

    /**
     * Übersetzungen eines Vorschlags prüfen (#588): Sprache → Feld → Text, nur bekannte Sprachen und Felder.
     *
     * @return array<string, array<string, string>>
     */
    private static function translations(mixed $value): array
    {
        if (! is_array($value)) {
            throw new InvalidArgumentException('«Übersetzungen» als Objekt Sprache → Felder angeben, z. B. {"fr": {"name": "…"}}.');
        }
        $out = [];
        foreach ($value as $locale => $fields) {
            if (! in_array((string) $locale, Locale::translated(), true) || ! is_array($fields)) {
                throw new InvalidArgumentException('Übersetzung: Sprache «'.$locale.'» ist nicht vorgesehen ('.implode(', ', Locale::translated()).').');
            }
            foreach ($fields as $field => $text) {
                if (! in_array((string) $field, TermTranslation::FIELDS, true)) {
                    throw new InvalidArgumentException('Übersetzung: Feld «'.$field.'» unbekannt ('.implode(', ', TermTranslation::FIELDS).').');
                }
                $text = trim(is_scalar($text) ? (string) $text : '');
                if (mb_strlen($text) > ($field === 'description' ? 5000 : 255)) {
                    throw new InvalidArgumentException("Übersetzung {$locale}/{$field} ist zu lang.");
                }
                $out[(string) $locale][(string) $field] = $text;
            }
        }

        return $out;
    }

    /**
     * Vorgeschlagene Übersetzungen über einen Stand legen. $onlyChanged: nur Sprachen/Felder behalten, die sich ändern
     * (zum Speichern im Vorschlag); sonst der ganze Stand mit den Änderungen (zum Übernehmen und Anzeigen).
     *
     * @param  array<mixed>  $current
     * @param  array<mixed>  $proposed
     * @return array<string, array<string, string|null>>
     */
    private static function overlayTranslations(array $current, array $proposed, bool $onlyChanged): array
    {
        $out = [];
        if (! $onlyChanged) {
            foreach ($current as $locale => $fields) {
                foreach ((array) $fields as $field => $text) {
                    $out[(string) $locale][(string) $field] = is_scalar($text) ? (string) $text : null;
                }
            }
        }
        foreach ($proposed as $locale => $fields) {
            foreach ((array) $fields as $field => $text) {
                $old = trim((string) (((array) ($current[$locale] ?? []))[$field] ?? ''));
                $text = is_scalar($text) ? (string) $text : '';
                if (! $onlyChanged || $old !== trim($text)) {
                    $out[(string) $locale][(string) $field] = $text;
                }
            }
        }

        return $out;
    }

    /** Vergleichbarer Wert: Listen sortiert, Texte getrimmt, leer = ''; Links als «Titel | URL». */
    private function norm(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'ja' : 'nein';
        }
        if (is_array($value) && $value !== [] && ! array_is_list($value)) {
            // Übersetzungen: Sprache → Feld → Text; leere Felder zählen nicht
            $flat = [];
            foreach ($value as $locale => $fields) {
                foreach ((array) $fields as $field => $text) {
                    if (trim(is_scalar($text) ? (string) $text : '') !== '') {
                        $flat[] = $locale.'.'.$field.'='.trim((string) $text);
                    }
                }
            }
            sort($flat);

            return implode("\n", $flat);
        }
        if (is_array($value)) {
            $list = array_map(fn (mixed $v): string => is_array($v) ? trim(((string) ($v['title'] ?? '') !== '' ? $v['title'].' | ' : '').($v['url'] ?? '')) : (string) $v, $value);
            sort($list);

            return implode("\n", $list);
        }

        return trim((string) $value);
    }

    /**
     * Entscheid der Organisation (#148): bestätigen → Moderation, ablehnen → abgeschlossen. Die Rechte prüft der
     * OrganizationService.
     */
    public function decideForOrganization(Proposal $proposal, User $orgAdmin, bool $confirm, ?string $reason = null): void
    {
        if ($proposal->status !== Proposal::ORG_REVIEW) {
            throw new InvalidArgumentException('Dieser Vorschlag wartet nicht auf die Organisation.');
        }
        if (! $confirm) {
            $this->requireText((string) $reason, 'Bitte eine Begründung für die Ablehnung angeben.');
        }
        DB::transaction(function () use ($proposal, $orgAdmin, $confirm, $reason): void {
            $proposal->forceFill($confirm ? ['status' => 'submitted'] : ['status' => 'rejected', 'resolved_at' => now()])->save();
            $this->event($proposal, $confirm ? 'confirmed_by_organization' : 'rejected_by_organization', $orgAdmin, false, $reason);
        });
    }

    /**
     * Vorschläge, die auf die Organisation warten, direkt in die Moderation geben (Austritt, Entfernen, Organisation
     * gelöscht).
     *
     * @param  array<int, string>  $ids
     */
    public static function forwardFromOrganization(array $ids, string $reason): void
    {
        $service = app(self::class);
        foreach (Proposal::query()->whereIn('id', $ids)->where('status', Proposal::ORG_REVIEW)->get() as $proposal) {
            $proposal->forceFill(['status' => 'submitted'])->save();
            $service->event($proposal, 'forwarded_by_organization', null, false, $reason, null, OrganizationService::LABEL);
        }
    }

    private function requireModeration(Proposal $proposal): void
    {
        if (! $proposal->inModeration()) {
            throw new InvalidArgumentException($proposal->status === Proposal::ORG_REVIEW
                ? 'Dieser Vorschlag wartet noch auf die Bestätigung der Organisation.'
                : 'Dieser Vorschlag ist abgeschlossen.');
        }
    }

    private function requireOpen(Proposal $proposal): void
    {
        if (! $proposal->isOpen()) {
            throw new InvalidArgumentException('Dieser Vorschlag ist abgeschlossen.');
        }
    }

    private function requireAuthor(Proposal $proposal, User $user): void
    {
        if ($proposal->author_id !== $user->id) {
            throw new InvalidArgumentException('Nur die einreichende Person kann das.');
        }
    }

    private function requireText(string $text, string $message): void
    {
        if (trim($text) === '' || mb_strlen($text) > 2000) {
            throw new InvalidArgumentException($message);
        }
    }

    /** @param  array<string, mixed>|null  $details */
    private function event(Proposal $proposal, string $type, ?User $actor, bool $byAuthor, ?string $message = null, ?array $details = null, ?string $label = null): void
    {
        ProposalEvent::query()->create([
            'proposal_id' => $proposal->id,
            'event_type' => $type,
            'actor_id' => $actor?->id,
            'actor_label' => $label ?? Journal::actorLabel($actor),
            'is_by_author' => $byAuthor,
            'message' => $message !== null && trim($message) !== '' ? trim($message) : null,
            'details' => $details,
        ]);
    }
}
