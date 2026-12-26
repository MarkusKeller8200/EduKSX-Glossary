<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Hinweis an die bisher verantwortliche Person: Jemand anderes hat ihr Servicekonto übernommen (#821). Ohne Namen des Kontos und der neuen Person. */
class ServiceResponsibleReplaced extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verantwortung für ein Servicekonto übergeben – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-responsible-replaced', with: ['url' => url('/admin/servicekonten')]);
    }
}
