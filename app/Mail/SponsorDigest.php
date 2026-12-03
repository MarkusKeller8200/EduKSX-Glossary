<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Monatlicher Hinweis an die Paten einer Kategorie (#438, Konzept Einsammeln P3): fällige Prüfungen und Begriffe mit
 * Prüfbedarf aus beobachteten Quellen in den eigenen Kategorien.
 */
class SponsorDigest extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /**
     * @param  list<string>  $categories
     * @param  list<array{title: string, url: string, reason: string}>  $items
     */
    public function __construct(public array $categories, public array $items, public int $total) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Prüfbedarf in Ihren Kategorien ({$this->total}) – ".config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.sponsor-digest', with: [
            'categories' => $this->categories,
            'items' => $this->items,
            'total' => $this->total,
            'url' => url('/admin/einsammeln'),
        ]);
    }
}
