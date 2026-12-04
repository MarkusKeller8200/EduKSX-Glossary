<?php

namespace App\Candidates;

use App\Models\Term;
use App\Models\TermCandidate;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Kandidaten aus Erweiterung und Einbindung (#480, DEC-042): melden (Duplikate zählen nur hoch, Verworfenes kommt
 * nicht wieder), sichten und entscheiden. Übertragen werden nur Wort, Kommentar und Adresse ohne Abfrage.
 */
final class CandidateService
{
    public const MAX_WORD = 80;

    public const MAX_COMMENT = 500;

    /** höchstens so viele Kommentare je Kandidat (die neuesten) */
    private const MAX_COMMENTS = 10;

    /** höchstens so viele Fundstellen je Kandidat (die neuesten, #603) */
    public const MAX_EVIDENCE = 5;

    /** Kanäle für die Bewertung (#604); in der Spalte `channel` steht der erste mit dem älteren Wertebereich */
    public const CHANNELS = ['extension' => 'Erweiterung', 'embed' => 'Einbindung', 'text' => 'Text prüfen (Redaktion)',
        'public' => 'Text prüfen (öffentlich)', 'source' => 'Beobachtete Quelle', 'search' => 'Suche'];

    /**
     * Rauschen (#604): automatisch gesammelte Wörter, die keine Begriffe sind – Kantone, Länder, Monate, Wochentage,
     * Masseinheiten, Währungen, Dateitypen, römische Zahlen, Anreden und Kürzel aus Adressen.
     */
    public const NOISE = [
        'AG', 'AI', 'AR', 'BE', 'BL', 'BS', 'FR', 'GE', 'GL', 'GR', 'JU', 'LU', 'NE', 'NW', 'OW', 'SG', 'SH', 'SO', 'SZ',
        'TG', 'TI', 'UR', 'VD', 'VS', 'ZG', 'ZH', 'CH', 'DE', 'AT', 'FL', 'EU', 'USA', 'UK',
        'JAN', 'FEB', 'MÄR', 'MAR', 'APR', 'MAI', 'JUN', 'JUL', 'AUG', 'SEP', 'SEPT', 'OKT', 'NOV', 'DEZ',
        'MO', 'DI', 'MI', 'DO', 'SA', 'SO', 'KW', 'CHF', 'EUR', 'USD', 'KM', 'KG', 'CM', 'MM', 'KB', 'MB', 'GB', 'TB',
        'PDF', 'DOC', 'DOCX', 'XLS', 'XLSX', 'PPT', 'PPTX', 'JPG', 'JPEG', 'PNG', 'HTML', 'URL', 'WWW', 'HTTP', 'HTTPS',
        'II', 'III', 'IV', 'VI', 'VII', 'VIII', 'IX', 'XI', 'XII', 'NR', 'TEL', 'FAX', 'PLZ', 'ZB', 'USW', 'ETC', 'BZW',
        'HR', 'FRAU', 'HERR', 'OK', 'PS', 'FAQ', 'AGB', 'CEO', 'GPS', 'SMS', 'TV', 'IT', 'PC',
    ];

    /** Wort gehört zum Rauschen (#604)? */
    public static function noise(string $word): bool
    {
        return in_array(mb_strtoupper(trim($word)), self::NOISE, true);
    }

    /**
     * Punktzahl je Kandidat (#604): Häufigkeit, verschiedene Kanäle, Suchen ohne Treffer, Langform und Fundstellen.
     * Ein Kürzel, das gesucht wird, in einer Quelle steht und im Text-Check auftaucht, steht oben.
     */
    public static function score(TermCandidate $candidate, int $searchMisses = 0): int
    {
        $channels = array_values(array_unique([$candidate->channel, ...($candidate->channels ?? [])]));

        return min($candidate->count, 50)
            + 10 * (count($channels) - 1)
            + 2 * min($searchMisses, 25)
            + ($candidate->long_form !== null ? 5 : 0)
            + 3 * count($candidate->evidence ?? []);
    }

    /** Adresse ohne Abfrageparameter und Anker, nur http(s); sonst null. */
    public static function cleanUrl(?string $url): ?string
    {
        $parts = parse_url(trim((string) $url));
        if ($parts === false || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! isset($parts['host'])) {
            return null;
        }
        $clean = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '/');

        return mb_substr($clean, 0, 500);
    }

    public static function normalize(string $word): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $word)));
    }

    /** Wort gesperrt (Einstellung «Gesperrte Wörter»)? */
    public static function blocked(string $word): bool
    {
        $normalized = self::normalize($word);
        foreach (explode(',', Settings::string('candidates.blocklist')) as $entry) {
            $entry = self::normalize($entry);
            if ($entry !== '' && str_contains($normalized, $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Meldung annehmen. Gibt den Kandidaten zurück (neu oder hochgezählt); null bei gesperrtem Wort.
     *
     * @throws InvalidArgumentException bei ungültigen Angaben
     */
    public function report(string $word, string $kind, string $channel, ?string $code, ?string $comment, ?string $url, ?User $user): ?TermCandidate
    {
        $word = trim((string) preg_replace('/\s+/u', ' ', strip_tags($word)));
        if ($word === '' || mb_strlen($word) > self::MAX_WORD) {
            throw new InvalidArgumentException('Wort mit 1 bis '.self::MAX_WORD.' Zeichen angeben.');
        }
        if (! in_array($kind, ['missing', 'wrong'], true) || ! in_array($channel, ['extension', 'embed'], true)) {
            throw new InvalidArgumentException('Unbekannte Art der Meldung.');
        }
        $comment = $comment === null ? null : trim(strip_tags($comment));
        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT) {
            throw new InvalidArgumentException('Kommentar höchstens '.self::MAX_COMMENT.' Zeichen.');
        }
        $term = null;
        if ($kind === 'wrong') {
            $term = $code !== null ? Term::query()->published()->current()->where('code', strtoupper($code))->first() : null;
            if ($term === null) {
                throw new InvalidArgumentException('Begriff zur Meldung «Erklärung falsch» nicht gefunden.');
            }
        }
        if (self::blocked($word)) {
            return null;
        }
        $url = self::cleanUrl($url);
        $normalized = mb_substr(self::normalize($word), 0, self::MAX_WORD);

        return DB::transaction(function () use ($word, $normalized, $kind, $channel, $term, $comment, $url, $user): TermCandidate {
            // gleiches Wort, gleiche Art (und gleicher Begriff): nur hochzählen; Verworfenes bleibt verworfen
            $existing = TermCandidate::query()->where('normalized', $normalized)->where('kind', $kind)
                ->where('term_id', $term?->id)->whereIn('status', ['new', 'rejected'])
                ->orderByRaw("case when status = 'new' then 0 else 1 end")->lockForUpdate()->first();
            $candidate = $existing ?? new TermCandidate([]);
            if ($existing === null) {
                $candidate->word = $word;
                $candidate->normalized = $normalized;
                $candidate->kind = $kind;
                $candidate->channel = $channel;
                $candidate->term_id = $term?->id;
                $candidate->first_url = $url;
                $candidate->reported_by_id = $user?->id;
            } else {
                $candidate->count++;
                $candidate->reported_by_id ??= $user?->id;
            }
            $candidate->last_url = $url ?? $candidate->last_url;
            $candidate->channels = self::addChannel($candidate->channels, $channel);
            $candidate->last_seen_at = now()->toImmutable();
            if ($comment !== null && $comment !== '') {
                $candidate->comments = array_slice([...($candidate->comments ?? []), $comment], -self::MAX_COMMENTS);
            }
            $candidate->save();

            return $candidate;
        });
    }

    /**
     * Automatisch gesammelter Kandidat (#435; Kanäle «text», «public», «source», «search»): aus «Text prüfen» nur das
     * Wort, nie der Text oder eine Adresse. Langform und Fundstelle (#603) nur aus öffentlichen, beobachteten Quellen.
     * Gleiches Wort zählt hoch statt einen zweiten Eintrag anzulegen. Null bei gesperrtem, ungültigem Wort oder Rauschen.
     *
     * @param  array{url: string, text: string}|null  $evidence
     */
    public function collect(string $word, string $channel = 'text', ?string $longForm = null, ?array $evidence = null): ?TermCandidate
    {
        $word = trim((string) preg_replace('/\s+/u', ' ', strip_tags($word)));
        if ($word === '' || mb_strlen($word) > self::MAX_WORD || self::blocked($word) || self::noise($word)
            || ! in_array($channel, ['text', 'search', 'public', 'source'], true)) {
            return null;
        }
        if ($channel !== 'source') {
            $longForm = null;
            $evidence = null;
        }
        $normalized = mb_substr(self::normalize($word), 0, self::MAX_WORD);

        return DB::transaction(function () use ($word, $normalized, $channel, $longForm, $evidence): TermCandidate {
            $candidate = TermCandidate::query()->where('normalized', $normalized)->where('kind', 'missing')->whereNull('term_id')
                ->orderByRaw("case when status = 'new' then 0 else 1 end")->lockForUpdate()->first();
            if ($candidate === null) {
                $candidate = new TermCandidate([]);
                $candidate->word = $word;
                $candidate->normalized = $normalized;
                $candidate->kind = 'missing';
                $candidate->channel = in_array($channel, ['text', 'search'], true) ? $channel : 'text';
            } else {
                $candidate->count++;
            }
            $candidate->channels = self::addChannel($candidate->channels, $channel);
            if ($longForm !== null && trim($longForm) !== '') {
                $candidate->long_form ??= mb_substr(trim($longForm), 0, 200);
            }
            if ($evidence !== null) {
                $item = ['url' => mb_substr($evidence['url'], 0, 500), 'text' => mb_substr(trim($evidence['text']), 0, 400)];
                $list = array_values(array_filter($candidate->evidence ?? [], fn (array $e): bool => $e !== $item));
                $candidate->evidence = array_slice([...$list, $item], -self::MAX_EVIDENCE);
            }
            $candidate->last_seen_at = now()->toImmutable();
            $candidate->save();

            return $candidate;
        });
    }

    /**
     * @param  list<string>|null  $channels
     * @return list<string>
     */
    private static function addChannel(?array $channels, string $channel): array
    {
        return array_values(array_unique([...($channels ?? []), $channel]));
    }

    /**
     * Entschiedene Wörter (#435): normalisiertes Wort → Status («rejected», «alias», «accepted»), damit Verworfenes in
     * «Text prüfen» nicht mehr auftaucht.
     *
     * @param  list<string>  $words
     * @return array<string, string>
     */
    public static function decided(array $words): array
    {
        $normalized = array_values(array_unique(array_map(fn (string $w): string => mb_substr(self::normalize($w), 0, self::MAX_WORD), $words)));
        if ($normalized === []) {
            return [];
        }

        return TermCandidate::query()->whereIn('normalized', $normalized)->where('kind', 'missing')->whereNull('term_id')
            ->where('status', '!=', 'new')->pluck('status', 'normalized')->all();
    }

    /** Verwerfen (kommt nicht wieder) bzw. als erledigt markieren. */
    public function decide(TermCandidate $candidate, string $status, ?string $reason, User $user, ?Term $result = null): void
    {
        if (! in_array($status, ['accepted', 'rejected', 'alias'], true)) {
            throw new InvalidArgumentException('Unbekannter Entscheid.');
        }
        $candidate->status = $status;
        $candidate->reason = $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, 500);
        $candidate->result_term_id = $result !== null ? $result->id : $candidate->result_term_id;
        $candidate->decided_by_id = $user->id;
        $candidate->decided_at = now()->toImmutable();
        $candidate->save();
    }
}
