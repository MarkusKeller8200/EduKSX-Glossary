<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Hinweis an den Plattformbetrieb: eine fachliche Plattformrolle wurde vergeben, bitte sichten (RO13 FP6). Ohne Namen. */
class PlatformRoleGrantedNotice extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Plattformrolle vergeben, bitte sichten – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.platform-role-granted', with: ['url' => url('/'.trim((string) config('eduksx.access_admin.path', 'rechte'), '/').'/plattform')]);
    }
}
