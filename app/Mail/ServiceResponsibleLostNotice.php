<?php

namespace App\Mail;

use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Hinweis an den Plattformbetrieb: Einem Servicekonto fehlt die verantwortliche Person (#186, MX15). Ohne Namen der Person. */
class ServiceResponsibleLostNotice extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $serviceAccountId, public bool $suspended, public ?string $until = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: ($this->suspended ? 'Servicekonto gesperrt' : 'Servicekonto braucht eine verantwortliche Person').' – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.service-responsible-lost', with: [
            'suspended' => $this->suspended,
            'id' => $this->serviceAccountId,
            'deadline' => $this->until !== null ? CarbonImmutable::parse($this->until)->setTimezone('Europe/Zurich')->format('d.m.Y') : null,
        ]);
    }
}
