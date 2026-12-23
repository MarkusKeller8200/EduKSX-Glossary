<?php

namespace App\Mail;

use App\Models\User;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Hinweis an das Konto nach einer sicherheitsrelevanten Änderung (#351, ASVS 2.2.3): Passwort geändert oder
 * zurückgesetzt, zweiter Faktor eingerichtet, EduKSX-Ident verknüpft oder gelöst (#185). Wer das nicht selbst veranlasst hat, soll sofort reagieren.
 */
class SecurityNotice extends Mailable implements ShouldQueue
{
    use Queueable;

    public const PASSWORD_CHANGED = 'password_changed';

    public const PASSWORD_RESET = 'password_reset';

    public const PASSWORD_RESET_LINKED = 'password_reset_linked';

    public const TWO_FACTOR_ENABLED = 'two_factor_enabled';

    public const IDENT_CREATED = 'ident_created';

    public const IDENT_LINKED = 'ident_linked';

    public const IDENT_UNLINKED = 'ident_unlinked';

    public const IDENT_UNLINKED_BY_ADMIN = 'ident_unlinked_by_admin';

    public const IDENT_UNLINKED_ENDED = 'ident_unlinked_ended';

    public const IDENT_RELEASED = 'ident_released';

    /** Folge des Lösens durch die Verwaltung oder den Abgleich (KONZEPT-ANMELDUNG VK4) */
    private const UNTIL_RELEASE = 'Bis die Benutzerverwaltung eine neue Verknüpfung freigibt, lässt sich das Konto nicht neu verknüpfen. So lange, höchstens 12 Monate, entsteht bei einer Anmeldung mit diesem Konto von EduKSX-Ident auch kein neues Konto im Glossary. Welche Angaben dazu gespeichert sind, zeigt die Datenherausgabe unter «Mein Konto».';

    private const TEXTS = [
        self::PASSWORD_CHANGED => ['Passwort geändert', 'Das Passwort Ihres Kontos wurde geändert. Andere Sitzungen wurden abgemeldet.'],
        self::PASSWORD_RESET => ['Passwort zurückgesetzt', 'Das Passwort Ihres Kontos wurde über den Link per Mail neu gesetzt. Alle Sitzungen wurden abgemeldet.'],
        self::PASSWORD_RESET_LINKED => ['Passwort zurückgesetzt', 'Das Passwort Ihres Kontos wurde über den Link per Mail neu gesetzt. Alle Sitzungen wurden abgemeldet. Ihr Konto ist ausserdem mit einem Konto bei EduKSX-Ident verknüpft, das sich weiterhin anmelden kann. Kennen Sie dieses nicht, lösen Sie die Verknüpfung unter «Mein Konto».'],
        self::TWO_FACTOR_ENABLED => ['Zweiter Faktor eingerichtet', 'Für Ihr Konto wurde ein zweiter Faktor (Authenticator-App) eingerichtet.'],
        self::IDENT_CREATED => ['Konto angelegt', 'Bei der ersten Anmeldung mit EduKSX-Ident ist für diese E-Mail-Adresse ein Konto im Glossary entstanden. Hatten Sie schon ein Konto mit einer anderen E-Mail-Adresse, löschen Sie dieses neue unter «Mein Konto», melden sich mit dem bisherigen an und verknüpfen es dort. Waren das nicht Sie, setzen Sie ein eigenes Passwort und lösen danach unter «Mein Konto» die Verknüpfung mit EduKSX-Ident.'],
        self::IDENT_LINKED => ['EduKSX-Ident verknüpft', 'Ihr Konto wurde mit einem Konto bei EduKSX-Ident verknüpft. Die Anmeldung ist damit auch über EduKSX-Ident möglich.'],
        self::IDENT_UNLINKED => ['Verknüpfung mit EduKSX-Ident gelöst', 'Die Verknüpfung Ihres Kontos mit EduKSX-Ident wurde gelöst. Die Anmeldung ist nur noch mit den übrigen Methoden möglich.'],
        self::IDENT_UNLINKED_BY_ADMIN => ['Verknüpfung mit EduKSX-Ident gelöst', 'Die Benutzerverwaltung hat die Verknüpfung Ihres Kontos mit EduKSX-Ident gelöst. '.self::UNTIL_RELEASE],
        self::IDENT_UNLINKED_ENDED => ['Verknüpfung mit EduKSX-Ident gelöst', 'Ihre Schule führt Sie in EduKSX-Ident nicht mehr. Ihr Konto im Glossary bleibt bestehen, die Verknüpfung mit EduKSX-Ident ist gelöst. Sie melden sich mit den übrigen Methoden an. Haben Sie kein Passwort, setzen Sie eines über «Passwort vergessen». '.self::UNTIL_RELEASE],
        self::IDENT_RELEASED => ['Neue Verknüpfung mit EduKSX-Ident freigegeben', 'Die Benutzerverwaltung hat eine neue Verknüpfung Ihres Kontos mit EduKSX-Ident freigegeben. Sie können sie innert 7 Tagen unter «Mein Konto» einrichten.'],
    ];

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $kind) {}

    /** Hinweis senden, wenn der Mailversand eingerichtet ist; ein Fehler beim Versand bricht die Aktion nicht ab. */
    public static function sendTo(User $user, string $kind): void
    {
        if (! MailConnections::configured()) {
            return;
        }
        try {
            Mail::to($user->email)->send(new self($kind));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: (self::TEXTS[$this->kind][0] ?? 'Sicherheitshinweis').' – '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.security-notice', with: [
            'title' => self::TEXTS[$this->kind][0] ?? 'Sicherheitshinweis',
            'text' => self::TEXTS[$this->kind][1] ?? '',
            'url' => url('/konto'),
        ]);
    }
}
