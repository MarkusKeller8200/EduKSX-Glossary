<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Hinweis an den Plattformbetrieb: das Rollenmodell aus Core wurde ein- oder ausgeschaltet bzw. der Rückweg lief
 * (Datenschutzprüfung P14 Auflage 70). Ohne Namen, ohne Konten und ohne Grund; Einzelheiten nur im Sicherheitsprotokoll.
 */
class AccessSwitchNotice extends Mailable implements ShouldQueue
{
    use Queueable;

    public const ENABLED = 'eingeschaltet';

    public const SWITCHED_ON = 'wieder_eingeschaltet';

    public const SWITCHED_OFF = 'ausgeschaltet';

    public const RESTORED = 'rueckweg';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param self::ENABLED|self::SWITCHED_ON|self::SWITCHED_OFF|self::RESTORED $kind */
    public function __construct(public string $kind, public string $at) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Rechte: '.$this->title().' – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.access-switch', with: ['title' => $this->title(), 'kind' => $this->kind, 'at' => $this->at]);
    }

    public function title(): string
    {
        return match ($this->kind) {
            self::ENABLED => 'Rollenmodell aus Core eingeschaltet',
            self::SWITCHED_ON => 'Schalter wieder eingeschaltet',
            self::SWITCHED_OFF => 'Schalter ausgeschaltet',
            default => 'Bisherige Rollen wiederhergestellt',
        };
    }
}
