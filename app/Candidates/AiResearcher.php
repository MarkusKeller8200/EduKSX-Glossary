<?php

namespace App\Candidates;

use App\Models\Proposal;
use App\Models\ServiceAccount;
use App\Models\Term;
use App\Models\TermCandidate;
use App\Proposals\ProposalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * KI-Recherche für Kandidaten (#605, Konzept Einsammeln E8, Variante A): nimmt die bestbewerteten Kandidaten mit
 * Fundstellen aus öffentlichen Quellen, fragt ein Sprachmodell über eine OpenAI-kompatible Schnittstelle und reicht das
 * Ergebnis als Vorschlag des Servicekontos ein («KI-unterstützt»). Das Modell darf nur aus den Fundstellen ableiten;
 * ohne Beleg kein Vorschlag. Gesendet werden nur Kürzel, Langform und die öffentlichen Sätze, nie Personendaten.
 */
final class AiResearcher
{
    public const SYSTEM = 'Du hilfst der Redaktion eines Glossars der Volksschule im Kanton Zürich. Leite Bedeutung und '
        .'Kurzbeschreibung eines Kürzels ausschliesslich aus den mitgegebenen Fundstellen ab. Ergänze nichts aus eigenem '
        .'Wissen. Wenn die Fundstellen die Bedeutung nicht eindeutig belegen, antworte {"belegt": false}. Antworte nur mit '
        .'einem JSON-Objekt, ohne weiteren Text.';

    public function __construct(private readonly ProposalService $proposals) {}

    /** Eingerichtet? Sonst ein Satz, was fehlt. */
    public static function problem(): ?string
    {
        $c = (array) config('glossary.ai_research');
        if (! (bool) ($c['enabled'] ?? false)) {
            return 'KI-Recherche ist aus (GLOSSARY_AI_RESEARCH).';
        }
        foreach (['base_url' => 'GLOSSARY_AI_BASE_URL', 'api_key' => 'GLOSSARY_AI_API_KEY', 'model' => 'GLOSSARY_AI_MODEL', 'service_account' => 'GLOSSARY_AI_SERVICE_ACCOUNT'] as $key => $env) {
            if (trim((string) ($c[$key] ?? '')) === '') {
                return "{$env} fehlt.";
            }
        }
        $account = ServiceAccount::query()->find((string) $c['service_account']);
        if ($account === null || ! $account->isActive() || ! $account->hasScope('glossary:proposals.create')) {
            return 'Servicekonto für die KI-Recherche fehlt, ist gesperrt oder hat den Scope «glossary:proposals.create» nicht.';
        }

        return null;
    }

    /**
     * Bestbewertete offene Kandidaten mit Fundstelle, noch nicht recherchiert, ohne Rauschen.
     *
     * @return list<TermCandidate>
     */
    public static function queue(int $limit): array
    {
        $list = TermCandidate::query()->where('status', 'new')->where('kind', 'missing')->whereNull('term_id')
            ->whereNull('researched_at')->whereNotNull('evidence')->limit(1000)->get()
            ->reject(fn (TermCandidate $c): bool => CandidateService::noise($c->word) || ($c->evidence ?? []) === []);
        $misses = DB::table('search_misses')->whereIn('query', $list->pluck('normalized')->unique()->values()->all())->pluck('count', 'query');

        return array_values($list->sortByDesc(fn (TermCandidate $c): int => CandidateService::score($c, (int) ($misses[$c->normalized] ?? 0)))
            ->take(max(1, $limit))->values()->all());
    }

    /**
     * @return list<array{wort: string, ergebnis: string, vorschlag: int|null}>
     */
    public function run(?int $limit = null, bool $dryRun = false): array
    {
        $problem = self::problem();
        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
        $c = (array) config('glossary.ai_research');
        $account = ServiceAccount::query()->findOrFail((string) $c['service_account']);
        $open = $this->openAbbreviations();
        $out = [];
        foreach (self::queue($limit ?? (int) $c['limit']) as $candidate) {
            $key = mb_strtoupper($candidate->word);
            if (isset($open[$key]) || Term::query()->current()->whereRaw('upper(official_abbreviation) = ?', [$key])->exists()) {
                $out[] = ['wort' => $candidate->word, 'ergebnis' => 'schon vorhanden oder vorgeschlagen', 'vorschlag' => null];
                $dryRun || $this->mark($candidate);

                continue;
            }
            try {
                $answer = $this->ask($candidate);
            } catch (Throwable $e) {
                report($e);
                $out[] = ['wort' => $candidate->word, 'ergebnis' => 'Fehler der KI-Schnittstelle', 'vorschlag' => null];

                continue;   // nicht markieren: nächstes Mal nochmals
            }
            if ($answer === null) {
                $out[] = ['wort' => $candidate->word, 'ergebnis' => 'nicht belegt', 'vorschlag' => null];
                $dryRun || $this->mark($candidate);

                continue;
            }
            if ($dryRun) {
                $out[] = ['wort' => $candidate->word, 'ergebnis' => "{$answer['name']} – {$answer['short']}", 'vorschlag' => null];

                continue;
            }
            try {
                $proposal = $this->proposals->submit(null, [
                    'official_abbreviation' => $candidate->word,
                    'official_name' => $answer['name'],
                    'short_description' => $answer['short'],
                    'url' => $answer['url'],
                    'research_basis' => 'ai_assisted',
                ], "KI-Recherche ({$c['model']}) aus der Fundstelle {$answer['url']}: «{$answer['quote']}»"
                    .($answer['reason'] !== '' ? " – {$answer['reason']}" : ''), null, $account);
                $out[] = ['wort' => $candidate->word, 'ergebnis' => "{$answer['name']} – {$answer['short']}", 'vorschlag' => $proposal->number];
            } catch (InvalidArgumentException $e) {
                $out[] = ['wort' => $candidate->word, 'ergebnis' => 'Vorschlag abgelehnt: '.$e->getMessage(), 'vorschlag' => null];
            }
            $this->mark($candidate);
        }

        return $out;
    }

    /**
     * Antwort des Modells, geprüft: Quelle muss eine der Fundstellen sein.
     *
     * @return array{name: string, short: string, url: string, quote: string, reason: string}|null
     */
    public function ask(TermCandidate $candidate): ?array
    {
        $c = (array) config('glossary.ai_research');
        $evidence = $candidate->evidence ?? [];
        $lines = [];
        foreach ($evidence as $i => $e) {
            $lines[] = ($i + 1).'. «'.$e['text'].'» ('.$e['url'].')';
        }
        $prompt = "Kürzel: {$candidate->word}\n"
            .($candidate->long_form !== null ? "Automatisch erkannte Langform: {$candidate->long_form}\n" : '')
            ."Fundstellen:\n".implode("\n", $lines)."\n\n"
            .'Antwort als JSON: {"belegt": true, "bezeichnung": "ausgeschriebene Bezeichnung", '
            .'"kurzbeschreibung": "ein Satz, höchstens 160 Zeichen, sachlich", "quelle": "eine der URLs oben", '
            .'"zitat": "der Satz, der es belegt", "begruendung": "kurz"} oder {"belegt": false}.';

        $response = Http::withToken((string) $c['api_key'])->timeout(60)->acceptJson()
            ->post(rtrim((string) $c['base_url'], '/').'/chat/completions', [
                'model' => (string) $c['model'],
                'temperature' => 0,
                'messages' => [['role' => 'system', 'content' => self::SYSTEM], ['role' => 'user', 'content' => $prompt]],
            ])->throw();
        $content = (string) $response->json('choices.0.message.content', '');
        if (preg_match('/\{.*\}/s', $content, $m) !== 1) {
            return null;
        }
        $data = json_decode($m[0], true);
        if (! is_array($data) || ($data['belegt'] ?? false) !== true) {
            return null;
        }
        $name = trim((string) ($data['bezeichnung'] ?? ''));
        $short = trim((string) ($data['kurzbeschreibung'] ?? ''));
        $url = trim((string) ($data['quelle'] ?? ''));
        $urls = array_column($evidence, 'url');
        if ($name === '' || mb_strlen($name) > 200 || $short === '' || ! in_array($url, $urls, true)) {
            return null;
        }

        return [
            'name' => $name,
            'short' => mb_strlen($short) > 160 ? rtrim(mb_substr($short, 0, 159)).'…' : $short,
            'url' => $url,
            'quote' => mb_substr(trim((string) ($data['zitat'] ?? '')), 0, 300),
            'reason' => mb_substr(trim((string) ($data['begruendung'] ?? '')), 0, 300),
        ];
    }

    /** @return array<string, true> Kürzel offener Vorschläge für neue Begriffe */
    private function openAbbreviations(): array
    {
        $out = [];
        foreach (Proposal::query()->whereIn('status', Proposal::OPEN)->where('proposal_type', 'new')->get(['changes']) as $p) {
            $abbr = $p->changes['official_abbreviation'] ?? null;
            if (is_string($abbr) && $abbr !== '') {
                $out[mb_strtoupper($abbr)] = true;
            }
        }

        return $out;
    }

    private function mark(TermCandidate $candidate): void
    {
        TermCandidate::query()->whereKey($candidate->id)->toBase()->update(['researched_at' => now()]);
    }
}
