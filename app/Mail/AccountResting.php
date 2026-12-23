<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Einzige Mitteilung, wenn ein Konto aus EduKSX-Ident ruht (#186, GR8): Frist, Übernahme und sofortige Löschung. Verschlüsselt in der Warteschlange: Der Link genügt. */
class AccountResting extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(#[\SensitiveParameter] public string $url, public string $deleteOn, public bool $adoptable) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ihr Konto ruht – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.account-resting');
    }
}
