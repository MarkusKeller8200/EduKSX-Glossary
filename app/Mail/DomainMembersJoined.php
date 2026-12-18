<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Hinweis an die Org-Admins: Konten mit der Domain der Organisation sind über den Vorschlag beigetreten (#462, RO14 SG5).
 * Nicht mehr verwendet seit der Datenschutzprüfung P9 (Auflage 43): ersetzt durch {@see JoinRequested}. Bleibt, bis
 * keine Aufträge mit dieser Klasse mehr in der Warteschlange stehen können.
 */
class DomainMembersJoined extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param  list<string>  $names */
    public function __construct(public string $organization, public string $domain, public array $names) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Neue Mitglieder über die Domain – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.domain-members-joined', with: ['url' => url('/organisation')]);
    }
}
