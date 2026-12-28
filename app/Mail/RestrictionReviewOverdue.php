<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Meldung an die Funktionsadresse: Die Überprüfung einer eingeschränkten Bearbeitung ist überfällig (#944). Ohne Name und Konto. */
class RestrictionReviewOverdue extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $caseRef, public string $reviewOn) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Überprüfung überfällig – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.restriction-review-overdue', with: ['caseRef' => $this->caseRef, 'reviewOn' => $this->reviewOn]);
    }
}
