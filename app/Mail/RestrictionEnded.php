<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Ende der eingeschränkten Bearbeitung bei abgelaufener Löschfrist (#872): Datum der Löschung nach der Nachfrist. */
class RestrictionEnded extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param  bool  $keepable  inaktives Konto: Eine Anmeldung behält es */
    public function __construct(public string $deleteOn, public bool $keepable) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ihr Konto wird gelöscht – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.restriction-ended', with: ['url' => url('/anmelden')]);
    }
}
