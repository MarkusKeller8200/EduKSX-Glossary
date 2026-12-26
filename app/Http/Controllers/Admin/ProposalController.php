<?php

namespace App\Http\Controllers\Admin;

use App\Access\CoreAccess;
use App\Glossary\OfficialFieldLocked;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Proposal;
use App\Models\ProposalEvent;
use App\Models\ServiceAccount;
use App\Models\Source;
use App\Models\Term;
use App\Proposals\ProposalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Moderation der Vorschläge (#113, Recht «moderate»): annehmen (Entwurf), ablehnen mit Begründung, Rückfrage. */
class ProposalController extends Controller
{
    public function __construct(private readonly ProposalService $proposals) {}

    public function index(Request $request): Response
    {
        $filter = $request->query('status') === 'alle' ? 'alle' : 'offen';
        // Vorschläge in der Prüfung durch eine Organisation (#148) erscheinen erst nach deren Bestätigung
        $list = Proposal::query()->with('term')->where('status', '!=', Proposal::ORG_REVIEW)
            ->when($filter === 'offen', fn ($q) => $q->whereIn('status', Proposal::MODERATION))
            ->orderByRaw("case when status = 'submitted' then 0 when status = 'query' then 1 else 2 end")
            ->latest('id')->limit(500)->get()
            ->map(fn (Proposal $p): array => [
                'id' => $p->id,
                'nummer' => $p->number,
                'art' => $p->proposal_type === 'new' ? 'Neuer Begriff' : 'Korrektur',
                'titel' => $p->proposal_type === 'new'
                    ? Term::titleFrom($p->changes)
                    : ($p->term?->title() ?? '(Begriff gelöscht)'),
                'felder' => array_map(fn (string $f): string => ProposalService::FIELDS[$f] ?? $f, array_keys($p->changes)),
                'von' => $p->author_label,
                'status' => $p->status,
                'status_label' => Proposal::STATUS[$p->status] ?? $p->status,
                'eingereicht' => $p->created_at?->toIso8601String(),
            ])->all();

        return Inertia::render('admin/proposals', ['vorschlaege' => $list, 'filter' => $filter]);
    }

    public function show(Proposal $proposal): Response
    {
        abort_if($proposal->status === Proposal::ORG_REVIEW, 404);
        $categories = Category::query()->get()->mapWithKeys(fn (Category $c): array => [$c->key => $c->displayLabel()])->all();

        return Inertia::render('admin/proposal-show', [
            'vorschlag' => [
                'id' => $proposal->id,
                'nummer' => $proposal->number,
                'art' => $proposal->proposal_type,
                'begriff' => $proposal->term === null ? null : ['id' => $proposal->term->id, 'titel' => $proposal->term->title(), 'revision' => $proposal->term->revision],
                'basis' => $proposal->base_revision,
                'von' => $proposal->author_label,
                'servicekonto' => $proposal->service_account_id !== null,
                'begruendung' => $proposal->reason,
                'status' => $proposal->status,
                'status_label' => Proposal::STATUS[$proposal->status] ?? $proposal->status,
                'offen' => $proposal->inModeration(),
                'ergebnis' => $proposal->result_revision,
                'eingereicht' => $proposal->created_at?->toIso8601String(),
            ],
            'vergleich' => $this->proposals->compare($proposal),
            'kategorien' => $categories,
            'ereignisse' => $proposal->events->map(fn (ProposalEvent $e): array => [
                'typ' => $e->event_type,
                'am' => $e->created_at->toIso8601String(),
                'von' => $e->actor_label,
                'text' => $e->message,
                'details' => $e->details,
            ])->all(),
            'offiziellErlaubt' => CoreAccess::shows('edit-official'),
        ]);
    }

    public function accept(Request $request, Proposal $proposal): RedirectResponse
    {
        $data = $request->validate(['felder' => ['array'], 'felder.*' => ['string'], 'notiz' => ['nullable', 'string', 'max:2000']]);
        try {
            $term = $this->proposals->accept($proposal, $this->currentUser($request), array_values(array_map('strval', (array) ($data['felder'] ?? []))),
                Gate::allows('edit-official'), $data['notiz'] ?? null);
        } catch (OfficialFieldLocked $e) {
            throw ValidationException::withMessages(['felder' => $e->getMessage().' Feld abwählen oder durch eine Person mit diesem Recht annehmen lassen.']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['felder' => $e->getMessage()]);
        }

        return redirect("/admin/begriffe/{$term->id}")->with('status', "Vorschlag Nr. {$proposal->number} angenommen – Revision {$term->revision} ist ein Entwurf; veröffentlichen nach Prüfung.");
    }

    /**
     * Vorschläge gesammelt prüfen (#588): offene Vorschläge, auf Wunsch eines Servicekontos und einer Art, je Vorschlag
     * der Vergleich Feld für Feld. Höchstens 100 auf einmal.
     */
    public function bulk(Request $request): Response
    {
        $account = (string) $request->query('konto', '');
        $kind = in_array($request->query('art'), ['new', 'change'], true) ? (string) $request->query('art') : '';
        $list = Proposal::query()->with('term')->whereIn('status', Proposal::MODERATION)
            ->when($account !== '', fn ($q) => $account === 'personen' ? $q->whereNull('service_account_id') : $q->where('service_account_id', $account))
            ->when($kind !== '', fn ($q) => $q->where('proposal_type', $kind))
            ->orderBy('created_at')->orderBy('id')->limit(100)->get();
        $labels = [
            'categories' => Category::query()->get()->mapWithKeys(fn (Category $c): array => [$c->key => $c->displayLabel()])->all(),
            'sources' => Source::query()->get()->mapWithKeys(fn (Source $s): array => [$s->key => $s->displayLabel()])->all(),
        ];
        $accounts = ServiceAccount::query()->whereIn('id', Proposal::query()->whereIn('status', Proposal::MODERATION)->whereNotNull('service_account_id')->select('service_account_id'))
            ->orderBy('name')->get(['id', 'name'])->map(fn (ServiceAccount $a): array => ['id' => $a->id, 'name' => $a->name])->all();

        return Inertia::render('admin/proposals-bulk', [
            'vorschlaege' => $list->map(fn (Proposal $p): array => [
                'id' => $p->id,
                'nummer' => $p->number,
                'art' => $p->proposal_type,
                'titel' => $p->proposal_type === 'new' ? Term::titleFrom($p->changes) : ($p->term?->title() ?? '(Begriff gelöscht)'),
                'von' => $p->author_label,
                'begruendung' => $p->reason,
                'vergleich' => $this->proposals->compare($p),
            ])->all(),
            'konten' => $accounts,
            'filter' => ['konto' => $account, 'art' => $kind],
            'labels' => $labels,
            'offiziellErlaubt' => CoreAccess::shows('edit-official'),
        ]);
    }

    /**
     * Ausgewählte Vorschläge annehmen oder ablehnen (#588). Annehmen übernimmt je Vorschlag alle Felder ohne Konflikt
     * ausser den abgewählten; Felder mit Konflikt bleiben aussen vor (einzeln prüfen). Fehler je Vorschlag werden
     * gemeldet, die übrigen laufen weiter.
     */
    public function bulkApply(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['uuid'],
            'aktion' => ['required', 'in:annehmen,ablehnen'],
            'begruendung' => ['nullable', 'required_if:aktion,ablehnen', 'string', 'max:2000'],
            'felder_aus' => ['nullable', 'array'],
            'felder_aus.*' => ['array'],
            'felder_aus.*.*' => ['string', 'max:50'],
        ]);
        $user = $this->currentUser($request);
        $official = Gate::allows('edit-official');
        $done = 0;
        $errors = [];
        foreach (Proposal::query()->whereIn('id', (array) $data['ids'])->orderBy('created_at')->get() as $proposal) {
            try {
                if ($data['aktion'] === 'ablehnen') {
                    $this->proposals->reject($proposal, $user, (string) $data['begruendung']);
                } else {
                    $off = array_map('strval', (array) (((array) ($data['felder_aus'] ?? []))[$proposal->id] ?? []));
                    $fields = [];
                    foreach ($this->proposals->compare($proposal) as $row) {
                        if (! $row['konflikt'] && ! $row['erledigt'] && ! in_array($row['feld'], $off, true)) {
                            $fields[] = $row['feld'];
                        }
                    }
                    $this->proposals->accept($proposal, $user, $fields, $official);
                }
                $done++;
            } catch (OfficialFieldLocked|InvalidArgumentException $e) {
                $errors[] = "Nr. {$proposal->number}: ".$e->getMessage();
            }
        }
        $verb = $data['aktion'] === 'ablehnen' ? 'abgelehnt' : 'angenommen (als Entwurf)';
        $response = back()->with('status', "{$done} Vorschläge {$verb}.");

        return $errors === [] ? $response : $response->withErrors(['ids' => implode(' ', array_slice($errors, 0, 20))]);
    }

    public function reject(Request $request, Proposal $proposal): RedirectResponse
    {
        $data = $request->validate(['begruendung' => ['required', 'string', 'max:2000']]);
        $this->guard(fn () => $this->proposals->reject($proposal, $this->currentUser($request), (string) $data['begruendung']), 'begruendung');

        return redirect('/admin/vorschlaege')->with('status', "Vorschlag Nr. {$proposal->number} abgelehnt.");
    }

    public function ask(Request $request, Proposal $proposal): RedirectResponse
    {
        $data = $request->validate(['frage' => ['required', 'string', 'max:2000']]);
        $this->guard(fn () => $this->proposals->ask($proposal, $this->currentUser($request), (string) $data['frage']), 'frage');

        return back()->with('status', 'Rückfrage gesendet.');
    }

    /** @param  callable(): void  $action */
    private function guard(callable $action, string $field): void
    {
        try {
            $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
