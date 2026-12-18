<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Hinweis an die Organisations-Admins: Ein Konto mit der Domain der Organisation hat nach dem Vorschlag den Beitritt
 * angefragt (#682, RO14 SG5, Datenschutzprüfung P9 Auflage 43). Nennt den Namen der Person, damit die Admins wissen,
 * worüber sie entscheiden; die E-Mail-Adresse steht nur auf der Seite der Organisation.
 */
class JoinRequested extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $organization, public string $name, public int $days) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Beitrittsanfrage – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.join-requested', with: ['url' => url('/organisation')]);
    }
}
