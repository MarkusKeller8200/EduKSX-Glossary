<?php

namespace App\Http\Controllers\Admin;

use App\Candidates\CandidateService;
use App\Http\Controllers\Controller;
use App\Models\Term;
use App\Models\TermCandidate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Administration › Kandidaten (#480, DEC-042 M10): gemeldete Wörter sichten, als Entwurf anlegen oder verwerfen. */
class CandidateAdminController extends Controller
{
    public function __construct(private readonly CandidateService $candidates) {}

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['new', 'accepted', 'alias', 'rejected'], true) ? (string) $request->query('status') : 'new';
        $list = TermCandidate::query()->with('term:id,official_abbreviation,official_name,code')->where('status', $status)
            ->orderByDesc('count')->orderByDesc('last_seen_at')->limit(1000)->get()
            // Rauschen (#604) ausblenden – ältere Einträge aus der Zeit vor der Liste
            ->reject(fn (TermCandidate $c): bool => $status === 'new' && $c->kind === 'missing' && CandidateService::noise($c->word));
        // Suchen ohne Treffer zum gleichen Wort (#604)
        $misses = DB::table('search_misses')->whereIn('query', $list->pluck('normalized')->unique()->values()->all())->pluck('count', 'query');
        $rows = $list->sortByDesc(fn (TermCandidate $c): int => CandidateService::score($c, (int) ($misses[$c->normalized] ?? 0)))
            ->take(500)->values()
            ->map(fn (TermCandidate $c): array => [
                'punkte' => CandidateService::score($c, (int) ($misses[$c->normalized] ?? 0)),
                'kanaele' => array_values(array_unique([$c->channel, ...($c->channels ?? [])])),
                'gesucht' => (int) ($misses[$c->normalized] ?? 0),
                'langform' => $c->long_form,
                'fundstellen' => $c->evidence ?? [],
                'recherchiert' => $c->researched_at?->toIso8601String(),
                'id' => $c->id,
                'wort' => $c->word,
                'art' => $c->kind,
                'kanal' => $c->channel,
                'anzahl' => $c->count,
                'begriff' => $c->term !== null ? ['id' => $c->term->id, 'titel' => $c->term->title()] : null,
                'adresse' => $c->last_url,
                'kommentare' => $c->comments ?? [],
                'angemeldet' => $c->reported_by_id !== null,
                'zuletzt' => $c->last_seen_at?->toIso8601String(),
                'grund' => $c->reason,
            ])->all();

        return Inertia::render('admin/candidates', [
            'status' => $status,
            'kandidaten' => $rows,
            'anzahl' => TermCandidate::query()->where('status', 'new')->count(),
        ]);
    }

    public function decide(Request $request, TermCandidate $candidate): RedirectResponse
    {
        $data = $request->validate([
            'entscheid' => ['required', 'in:accepted,rejected,alias'],
            'grund' => ['nullable', 'string', 'max:500'],
            // Alias (#435): Kürzel oder Code des bestehenden Begriffs
            'begriff' => ['required_if:entscheid,alias', 'nullable', 'string', 'max:60'],
        ]);
        $target = null;
        if ($data['entscheid'] === 'alias') {
            $key = trim((string) $data['begriff']);
            $target = Term::query()->current()->where(fn ($q) => $q->where('code', strtoupper($key))
                ->orWhereRaw('lower(official_abbreviation) = ?', [mb_strtolower($key)]))->first();
            if ($target === null) {
                return back()->withErrors(['entscheid' => "Kein Begriff mit Kürzel oder Code «{$key}» gefunden."]);
            }
        }
        try {
            $this->candidates->decide($candidate, (string) $data['entscheid'], $data['grund'] ?? null, $this->currentUser($request), $target);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['entscheid' => $e->getMessage()]);
        }
        if ($target !== null) {
            return redirect()->route('admin.terms.edit', $target)
                ->with('status', "«{$candidate->word}» als Alias gemerkt – jetzt im Begriff unter «Alias» eintragen und speichern.");
        }

        return back()->with('status', $data['entscheid'] === 'rejected' ? "«{$candidate->word}» verworfen – kommt nicht wieder." : "«{$candidate->word}» erledigt.");
    }
}
