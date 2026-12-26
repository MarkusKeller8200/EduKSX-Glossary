<?php

namespace App\Mail;

use App\Access\AccountManager;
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

    public const TWO_FACTOR_RESET = 'two_factor_reset';

    public const TWO_FACTOR_RESET_BLOCKED = 'two_factor_reset_blocked';

    public const ACTED_ON_SERVER = 'acted_on_server';

    public const IDENT_CREATED = 'ident_created';

    public const IDENT_LINKED = 'ident_linked';

    public const IDENT_UNLINKED = 'ident_unlinked';

    public const IDENT_UNLINKED_BY_ADMIN = 'ident_unlinked_by_admin';

    public const IDENT_UNLINKED_ENDED = 'ident_unlinked_ended';

    public const IDENT_UNLINKED_FACTOR = 'ident_unlinked_factor';

    public const IDENT_RELEASED = 'ident_released';

    public const IDENT_CONFIRMED = 'ident_confirmed';

    public const IDENT_NEW_ACCOUNT = 'ident_new_account';

    public const IDENT_CORRECTED = 'ident_corrected';

    public const IDENT_TARGET = 'ident_target';

    /** Folge des Lösens durch die Verwaltung oder den Abgleich (KONZEPT-ANMELDUNG VK4) */
    private const UNTIL_RELEASE = 'Bis die Benutzerverwaltung eine neue Verknüpfung freigibt, lässt sich das Konto nicht neu verknüpfen. So lange, höchstens 12 Monate, entsteht bei einer Anmeldung mit diesem Konto von EduKSX-Ident auch kein neues Konto im Glossary. Welche Angaben dazu gespeichert sind, zeigt die Datenherausgabe unter «Mein Konto».';

    private const RESET = 'Die Benutzerverwaltung oder der Betrieb hat den zweiten Faktor Ihres Kontos zurückgesetzt. Alle Sitzungen sind beendet. Für den neuen zweiten Faktor erhalten Sie einen Link in einer eigenen E-Mail; kommt keiner, richten Sie ihn nach der nächsten Anmeldung ein. Haben Sie das nicht verlangt, wenden Sie sich sofort an die Benutzerverwaltung.';

    private const TEXTS = [
        self::PASSWORD_CHANGED => ['Passwort geändert', 'Das Passwort Ihres Kontos wurde geändert. Andere Sitzungen wurden abgemeldet.'],
        self::PASSWORD_RESET => ['Passwort zurückgesetzt', 'Das Passwort Ihres Kontos wurde über den Link per Mail neu gesetzt. Alle Sitzungen wurden abgemeldet.'],
        self::PASSWORD_RESET_LINKED => ['Passwort zurückgesetzt', 'Das Passwort Ihres Kontos wurde über den Link per Mail neu gesetzt. Alle Sitzungen wurden abgemeldet. Ihr Konto ist ausserdem mit einem Konto bei EduKSX-Ident verknüpft, das sich weiterhin anmelden kann. Kennen Sie dieses nicht, lösen Sie die Verknüpfung unter «Mein Konto».'],
        self::TWO_FACTOR_ENABLED => ['Zweiter Faktor eingerichtet', 'Für Ihr Konto wurde ein zweiter Faktor (Authenticator-App) eingerichtet.'],
        self::TWO_FACTOR_RESET => ['Zweiter Faktor zurückgesetzt', self::RESET],
        self::TWO_FACTOR_RESET_BLOCKED => ['Zweiter Faktor zurückgesetzt', self::RESET.' Die Verknüpfung mit EduKSX-Ident war schon vorher gelöst; eine bereits erteilte Freigabe für eine neue gilt nicht mehr.'],
        self::ACTED_ON_SERVER => ['Serverbefehl in Ihrem Namen', 'Mit einem Serverbefehl wurde ein Konto geändert, und dabei sind Sie als handelnde Person angegeben. Geschäftsnummer und Zeitpunkt stehen im Sicherheitsprotokoll. Haben Sie das nicht veranlasst, wenden Sie sich sofort an den Betrieb.'],
        self::IDENT_CREATED => ['Konto angelegt', 'Bei der ersten Anmeldung mit EduKSX-Ident ist für diese E-Mail-Adresse ein Konto im Glossary entstanden. Hatten Sie schon ein Konto mit einer anderen E-Mail-Adresse, löschen Sie dieses neue unter «Mein Konto», melden sich mit dem bisherigen an und verknüpfen es dort. Waren das nicht Sie, setzen Sie ein eigenes Passwort und lösen danach unter «Mein Konto» die Verknüpfung mit EduKSX-Ident.'],
        self::IDENT_LINKED => ['EduKSX-Ident verknüpft', 'Ihr Konto wurde mit einem Konto bei EduKSX-Ident verknüpft. Die Anmeldung ist damit auch über EduKSX-Ident möglich.'],
        self::IDENT_UNLINKED => ['Verknüpfung mit EduKSX-Ident gelöst', 'Die Verknüpfung Ihres Kontos mit EduKSX-Ident wurde gelöst. Die Anmeldung ist nur noch mit den übrigen Methoden möglich.'],
        self::IDENT_UNLINKED_BY_ADMIN => ['Verknüpfung mit EduKSX-Ident gelöst', 'Die Benutzerverwaltung hat die Verknüpfung Ihres Kontos mit EduKSX-Ident gelöst. '.self::UNTIL_RELEASE],
        self::IDENT_UNLINKED_FACTOR => ['Zweiter Faktor zurückgesetzt', 'Die Benutzerverwaltung oder der Betrieb hat den zweiten Faktor Ihres Kontos zurückgesetzt und dabei die Verknüpfung mit EduKSX-Ident gelöst. Alle Sitzungen sind beendet. Für den neuen zweiten Faktor erhalten Sie einen Link in einer eigenen E-Mail; kommt keiner, richten Sie ihn nach der nächsten Anmeldung ein. Danach melden Sie sich mit den übrigen Methoden an. Haben Sie kein Passwort, setzen Sie eines über «Passwort vergessen». Haben Sie das nicht verlangt, wenden Sie sich sofort an die Benutzerverwaltung. '.self::UNTIL_RELEASE],
        self::IDENT_UNLINKED_ENDED => ['Verknüpfung mit EduKSX-Ident gelöst', 'Ihre Schule führt Sie in EduKSX-Ident nicht mehr. Ihr Konto im Glossary bleibt bestehen, die Verknüpfung mit EduKSX-Ident ist gelöst. Sie melden sich mit den übrigen Methoden an. Haben Sie kein Passwort, setzen Sie eines über «Passwort vergessen». '.self::UNTIL_RELEASE],
        self::IDENT_RELEASED => ['Neue Verknüpfung mit EduKSX-Ident freigegeben', 'Die Benutzerverwaltung hat eine neue Verknüpfung Ihres Kontos mit EduKSX-Ident freigegeben. Sie können sie innert 7 Tagen unter «Mein Konto» einrichten.'],
        self::IDENT_CONFIRMED => ['Konto für EduKSX-Ident bestätigt', 'Die Benutzerverwaltung hat auf Anfrage bestätigt, dass dieses Konto Ihnen gehört. Es wird verknüpft, sobald Sie sich mit EduKSX-Ident anmelden. Die Bestätigung gilt höchstens 7 Tage. Haben Sie das nicht verlangt, wenden Sie sich sofort an die Benutzerverwaltung.'],
        self::IDENT_NEW_ACCOUNT => ['Neues Konto im Glossary erlaubt', 'Die Benutzerverwaltung hat auf Anfrage erlaubt, dass bei der nächsten Anmeldung mit EduKSX-Ident ein neues Konto entsteht. Das gilt höchstens 7 Tage. Danach ist Ihr bisheriges Konto gesperrt, lässt sich nicht wiederherstellen und wird nach Ablauf der Löschfrist gelöscht; Rollen und Beiträge gehen nicht auf das neue über. Möchten Sie die Daten des bisherigen Kontos, laden Sie sie vorher unter «Mein Konto» herunter oder verlangen Sie bis zur Löschung eine Auskunft bei der Benutzerverwaltung. Haben Sie das nicht verlangt, wenden Sie sich sofort an sie.'],
        self::IDENT_CORRECTED => ['Verknüpfung mit EduKSX-Ident berichtigt', 'Die gelöste Verknüpfung mit EduKSX-Ident gehörte nicht zu Ihrem Konto. Ihr Konto und Ihre Angaben bleiben, wie sie sind. Möchten Sie es selbst mit EduKSX-Ident verknüpfen, bitten Sie die Benutzerverwaltung um die Freigabe.'],
        self::IDENT_TARGET => ['Verknüpfung mit EduKSX-Ident erlaubt', 'Die Benutzerverwaltung hat auf Anfrage erlaubt, Ihr Konto mit EduKSX-Ident zu verknüpfen. Melden Sie sich dazu innert höchstens 7 Tagen mit EduKSX-Ident an und bestätigen Sie Ihr Konto mit E-Mail-Adresse und Passwort. Ohne Ihre Bestätigung geschieht nichts. Haben Sie das nicht verlangt, wenden Sie sich sofort an die Benutzerverwaltung.'],
    ];

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $kind) {}

    /** Hinweis senden, wenn der Mailversand eingerichtet ist; ein Fehler beim Versand bricht die Aktion nicht ab. */
    public static function sendTo(User $user, string $kind): void
    {
        if (! MailConnections::configured() || AccountManager::isReplaced($user)) {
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
