<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Hinweis an die vorgeschlagene Person: Sie soll die Verantwortung für ein Servicekonto übernehmen (#821). Ohne Namen des Kontos und der Person, die vorschlägt. */
class ServiceResponsibleProposed extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public int $days) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verantwortung für ein Servicekonto – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-responsible-proposed', with: ['url' => url('/admin/servicekonten')]);
    }
}
