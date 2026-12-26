<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Hinweis an die Organisations-Admins: Die Verwaltung der Plattform hat die Organisation gesperrt, entsperrt,
 * umbenannt oder jemanden zum Organisations-Admin ernannt (#682, RO14 SG6, Datenschutzprüfung P9 Auflage 47). Nennt die Art der Änderung, nie die handelnde Person.
 */
class OrganizationChangedByPlatform extends Mailable implements ShouldQueue
{
    use Queueable;

    /** Art der Änderung → Text in der Mail */
    public const CHANGES = [
        'locked' => 'gesperrt: Einladungen, Beitritte und die Verwaltung durch die Organisations-Admins sind bis auf Weiteres nicht möglich; Austreten bleibt möglich',
        'unlocked' => 'entsperrt: Einladungen, Beitritte und die Verwaltung sind wieder möglich',
        'renamed' => 'umbenannt',
        'admin_appointed' => 'Ihnen zur Verwaltung übertragen, weil sie keinen wirksamen Organisations-Admin mehr hatte',
    ];

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $organization, public string $change) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Änderung an Ihrer Organisation – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.organization-changed-by-platform', with: [
            'url' => url('/organisation'),
            'text' => self::CHANGES[$this->change] ?? 'geändert',
        ]);
    }
}
