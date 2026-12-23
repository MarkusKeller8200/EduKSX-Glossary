<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Link an die eigene Adresse, mit dem die Person ein ruhendes Konto übernimmt (#186, GR8). Verschlüsselt in der Warteschlange: Der Link genügt. */
class ConfirmAdoption extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(#[\SensitiveParameter] public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Konto übernehmen – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.confirm-adoption');
    }
}
