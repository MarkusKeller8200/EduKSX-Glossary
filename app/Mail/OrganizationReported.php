<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Hinweis an die Rechteverwaltung der Plattform (Recht «manage-users»): Eine Organisation wurde gemeldet (#682,
 * Architektur KONZEPT-ROLLEN RO14 SG6). Ohne Angabe der meldenden Person.
 */
class OrganizationReported extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $organizationId, public string $organization, public string $reason) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Organisation gemeldet – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.organization-reported', with: ['url' => url('/admin/organisationen/'.$this->organizationId)]);
    }
}
