<?php

namespace App\Console\Commands;

use App\Curation\ReviewSchedule;
use App\Mail\SponsorDigest;
use App\Models\Category;
use App\Models\User;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Hinweis an die Paten (#438, Konzept Einsammeln P3, O4): einmal im Monat je Konto eine Mail mit den fälligen Begriffen
 * der Kategorien, für die es Pate ist. Nur aktive Konten mit Recht «edit-terms»; ohne Fälliges keine Mail.
 */
class SponsorDigestCommand extends Command
{
    public const LIMIT = 30;

    protected $signature = 'glossary:paten-hinweis {--probelauf : nur anzeigen, nichts senden}';

    protected $description = 'Paten der Kategorien auf fällige Prüfungen hinweisen (monatlich)';

    public function handle(): int
    {
        $sent = 0;
        $bySponsor = Category::query()->whereNotNull('sponsor_id')->get()->groupBy('sponsor_id');
        foreach ($bySponsor as $sponsorId => $categories) {
            $user = User::query()->find((string) $sponsorId);
            if ($user === null || ! $user->isActive() || ! $user->hasPermission('edit-terms')) {
                continue;
            }
            $ids = $categories->pluck('id')->all();
            $query = DB::table('terms as t')->whereNotNull('t.published_revision_id')->whereNull('t.merged_into_id')
                ->whereIn('t.id', DB::table('term_categories')->whereIn('category_id', $ids)->select('term_id'));
            ReviewSchedule::whereDue($query);
            $total = (clone $query)->count();
            if ($total === 0) {
                continue;
            }
            $items = $query->orderBy('t.review_due_at')->limit(self::LIMIT)->get(['t.id', 't.official_abbreviation', 't.official_name', 't.review_due_at'])
                ->map(fn (object $r): array => [
                    'title' => trim(((string) ($r->official_abbreviation ?? '') !== '' ? $r->official_abbreviation.' – ' : '').(string) $r->official_name, ' –'),
                    'url' => url('/admin/begriffe/'.$r->id),
                    'reason' => $r->review_due_at !== null ? 'fällig seit '.date('d.m.Y', (int) strtotime((string) $r->review_due_at)) : 'lange nicht geprüft',
                ])->values()->all();
            $names = $categories->map(fn (Category $c): string => $c->displayLabel())->values()->all();
            $this->line("{$user->email}: {$total} fällig in ".implode(', ', $names));
            if ($this->option('probelauf') || ! MailConnections::configured()) {
                continue;
            }
            try {
                Mail::to($user->email)->send(new SponsorDigest(array_values($names), array_values($items), $total));
                $sent++;
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->info("{$sent} Hinweise gesendet.");

        return self::SUCCESS;
    }
}
