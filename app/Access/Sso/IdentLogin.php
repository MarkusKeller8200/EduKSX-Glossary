<?php

namespace App\Access\Sso;

use App\Access\Audit;
use App\Mail\SecurityNotice;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\IdentClaims;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Discovery;
use EduKSX\Core\Federation\FederatedLogin;
use EduKSX\Core\Federation\FederatedSessions;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\FederationFailed;
use EduKSX\Core\Federation\IdentAccounts;
use EduKSX\Core\Federation\Identity;
use EduKSX\Core\Federation\IdentityLinks;
use EduKSX\Core\Federation\ModuleAssignment;
use EduKSX\Core\Http\Controllers\FederationController;
use Illuminate\Http\Request;
use Illuminate\Http\Response as IlluminateResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anmeldung mit EduKSX-Ident (#185, docs/plan/PLAN-185-IDENT-ANBINDUNG-2026-12.md). Ablauf, Prüfung des ID-Tokens und
 * Verknüpfung führt eduksx/core (Federation); hier steht, was das Glossary dazu braucht: Schalter, Verknüpfen aus
 * «Mein Konto», Zustand der Sitzung und Abmelden.
 */
final class IdentLogin
{
    /** Schlüssel des Anbieters in `eduksx.federation.providers` */
    public const PROVIDER = 'ident';

    public const LABEL = 'EduKSX-Ident';

    /** Wie lange nach der Bestätigung in «Mein Konto» eine Verknüpfung abgeschlossen werden darf. */
    private const LINK_MINUTES = 10;

    /** Adresse des Ident-Kontos für die Seite vor dem Verknüpfen schon angefragt; gilt bis zu diesem Zeitpunkt, falls die Person bei Ident abbricht */
    private const SESSION_LABEL = 'ident_label_asked';

    /** Bestätigte Verknüpfung aus «Mein Konto»: Konto-ID und Ablauf */
    private const SESSION_LINK = 'ident.link';

    /** Sitzung bei Ident offen, hier aber lokal angemeldet (abgewiesenes Verknüpfen). */
    private const SESSION_OPEN = 'ident.open';

    /** Anmeldung mit Ident wartet auf den eigenen zweiten Faktor */
    private const SESSION_PENDING = 'ident.pending';

    /** Erprobung auf test: Bestätigung bei Ident läuft */
    public const SESSION_CONFIRMING = 'ident.confirming';

    /** Erprobung auf test: Zeitpunkt der letzten Bestätigung bei Ident */
    public const SESSION_CONFIRMED = 'ident.confirmed';

    /** Adresse zum Abmelden bei Ident für die Hinweisseite, nur bis zu deren Aufruf */
    private const SESSION_SIGN_OUT = 'ident.sign_out';

    /** Attribut der Anfrage: Die Verwaltung erteilt eben eine Freigabe für ein anderes Konto (#858) */
    public const RELEASING = 'glossary.ident.releasing';

    /** Abgewiesene Verknüpfung (Core #453): Grund im Protokoll und Meldung, nie mit Angaben zur anderen Identität oder zum anderen Konto */
    private const REFUSED = [
        'already_linked' => ['gehört zu einem anderen Konto', 'Dieses Konto bei EduKSX-Ident ist schon mit einem anderen Konto verknüpft.'],
        'account_linked' => ['Konto ist schon verknüpft', 'Ihr Konto ist schon mit einem anderen Konto bei EduKSX-Ident verknüpft. Lösen Sie zuerst die bisherige Verknüpfung.'],
        'relink_not_released' => ['nicht freigegeben', 'Die Benutzerverwaltung hat die bisherige Verknüpfung gelöst. Bitte lassen Sie dort zuerst eine neue Verknüpfung freigeben.'],
        'identity_blocked' => ['gelöste Identität gesperrt', 'Dieses Konto bei EduKSX-Ident war mit einem anderen Konto verknüpft. Hat die Benutzerverwaltung die Verknüpfung mit diesem Konto freigegeben, wählen Sie bei EduKSX-Ident die Organisation, zu der es gehört. Sonst wenden Sie sich an die Benutzerverwaltung.'],
        'link_ambiguous' => ['Verknüpfung ungeklärt', 'Es ist noch nicht geklärt, welche Verknüpfung mit EduKSX-Ident gilt. Bitte wenden Sie sich an die Benutzerverwaltung.'],
    ];

    /** Eingeschaltet und gültig eingerichtet? Eine ungültige Einrichtung blendet den Weg aus (Systemseite nennt den Grund). */
    public static function enabled(): bool
    {
        if (! Federation::enabled()) {
            return false;
        }
        try {
            return Federation::provider(self::PROVIDER) !== null;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Erprobung auf test (Core #402, #405): Ident belegt den zweiten Faktor und gibt ein Refresh-Token aus. */
    public static function trial(): bool
    {
        return self::issuesClaims() && ! IdentRoles::enabled();
    }

    /** Liefert der Anbieter Rollen, Beleg des zweiten Faktors und Refresh-Token (Art `ident`)? */
    public static function issuesClaims(): bool
    {
        return self::enabled() && Federation::provider(self::PROVIDER)?->isIdent() === true;
    }

    /**
     * Kennungen aus Ident zu diesem Konto (Core #434), nur aus dessen eigenen Verknüpfungen: Deutet der Core die Konto-ID als
     * Kennung eines anderen Kontos, zählt das nicht.
     *
     * @return array{subjects: list<string>, unlinked: bool, ambiguous: bool} `unlinked`: Ident ist eingeschaltet, eine
     *                                                                        Verknüpfung fehlt; `ambiguous`: Das Konto war einmal mit mehreren Identitäten verknüpft (Core #453)
     */
    public static function references(User $user): array
    {
        $id = strtolower((string) $user->id);
        $found = IdentAccounts::of($id);
        $own = $found['linked'] === true && $found['account'] === $id;

        return ['subjects' => $own ? $found['subjects'] : [], 'unlinked' => $found['linked'] !== null && ! $own, 'ambiguous' => $found['ambiguous']];
    }

    /**
     * Stand der Erprobung für «Mein Konto», nur Ergebnisse, keine Werte aus dem Token.
     *
     * @return array{faktor: bool, bestaetigt: ?string, moeglich: bool}|null
     */
    public static function trialState(Request $request, User $user): ?array
    {
        $provider = self::trial() && self::session($request) ? Federation::provider(self::PROVIDER) : null;
        if ($provider === null) {
            return null;
        }
        $at = $request->session()->get(self::SESSION_CONFIRMED);

        return [
            'faktor' => Federation::providerFactor($request),
            'bestaetigt' => is_int($at) ? CarbonImmutable::createFromTimestamp($at, (string) config('app.timezone'))->format('H:i:s') : null,
            'moeglich' => ! $user->hasTwoFactor() && IdentClaims::active($request, $provider),
        ];
    }

    /**
     * Verknüpfungen eines Kontos für die Anzeige, ohne Kennung. `aktuell`: beim eingerichteten Aussteller; andere stammen von
     * einem früheren oder von der ausgeschalteten Anbindung und lassen sich nur noch lösen (P27 Auflagen 141, 143).
     *
     * @return list<array{id: string, anbieter: string, seit: string, aktuell: bool}>
     */
    public static function links(User $user): array
    {
        $issuer = self::enabled() ? Federation::provider(self::PROVIDER)?->issuer : null;

        return array_values(DB::table(Federation::TABLE)->where('account_id', (string) $user->id)->orderBy('linked_at')->get(['id', 'issuer', 'linked_at'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'anbieter' => self::LABEL,
                'seit' => CarbonImmutable::parse((string) $row->linked_at)->toDateString(),
                'aktuell' => $row->issuer === $issuer,
            ])->all());
    }

    /** ID der geltenden Verknüpfung; null ohne. */
    public static function current(User $user): ?string
    {
        return array_column(array_filter(self::links($user), fn (array $link): bool => $link['aktuell']), 'id')[0] ?? null;
    }

    /**
     * Hat die Benutzerverwaltung die Verknüpfung gelöst (Core #453, VK4)? Dann braucht eine neue ihre Freigabe.
     *
     * @return array{freigegeben_bis: ?string, anderes_konto: bool, entschieden: bool}|null null: nichts gesperrt; `anderes_konto`: Die
     *                                                                                      Freigabe gilt nicht für dieses Konto (#836), das sieht nur die Verwaltung
     */
    public static function relinkBlock(User $user): ?array
    {
        $issuer = self::enabled() ? Federation::provider(self::PROVIDER)?->issuer : null;
        $row = $issuer !== null ? DB::table(IdentityLinks::BLOCKS)->where('issuer', $issuer)->where('account_id', (string) $user->id)->first(['released_until', 'released_to_id']) : null;
        if ($row === null) {
            return null;
        }
        $until = $row->released_until !== null ? CarbonImmutable::parse((string) $row->released_until, (string) config('app.timezone')) : null;   // Core schreibt in Ortszeit (Core #462)

        return [
            'freigegeben_bis' => $until !== null && $until->isFuture() ? $until->toIso8601String() : null,
            'anderes_konto' => $row->released_to_id !== null,
            'entschieden' => array_filter(IdentityLinks::blocksOf((string) $user->id), fn (array $block): bool => $block['issuer'] === $issuer && $block['decision'] !== null) !== [],
        ];
    }

    /**
     * Dasselbe für die Person: Von einem anderen Konto erfährt sie nichts (VK4 d).
     *
     * @return array{freigegeben_bis: ?string}|null
     */
    public static function ownRelinkBlock(User $user): ?array
    {
        $block = self::relinkBlock($user);

        return $block === null ? null : ['freigegeben_bis' => $block['anderes_konto'] ? null : $block['freigegeben_bis']];
    }

    /**
     * Gilt die Freigabe für dieses andere Konto schon länger, als es Mitglied seiner Organisation ist (VK4 e, #858)? Dann galt sie für eine
     * andere Organisation und zählt nicht. Beim Erteilen einer neuen ({@see RELEASING}) spielt die alte keine Rolle.
     */
    public static function releasedBefore(User $previous, User $target, ?CarbonImmutable $memberSince): bool
    {
        if (request()->attributes->get(self::RELEASING) === true) {
            return false;
        }
        $until = DB::table(IdentityLinks::BLOCKS)->where('account_id', (string) $previous->id)->where('released_to_id', (string) $target->id)->max('released_until');

        return is_string($until) && ($memberSince === null || $memberSince->getTimestamp() > CarbonImmutable::parse($until, (string) config('app.timezone'))->subDays(LinkManagement::RELEASE_DAYS)->getTimestamp());
    }

    /** Mit einem eigenen Passwort bestätigt nur noch die Person selbst (VK4 b): Eine Bestätigung der Verwaltung entfällt (#836). */
    public static function dropConfirmation(User $user): void
    {
        DB::table('identity_link_requests')->where('account_id', (string) $user->id)->where('decision', 'account')->delete();
    }

    /** Fehlt die Angabe, wer gelöst hat (vor #836 oder nach dem Zurückspielen)? Dann entscheidet niemand anstelle der Person. */
    public static function unknownInvolved(User $user): bool
    {
        return DB::table(IdentityLinks::BLOCKS)->where('account_id', (string) $user->id)->whereNull('involved_ids')->exists();
    }

    /** Seit wann die Verknüpfung gelöst ist und eine neue die Freigabe braucht; null, wenn nichts gesperrt ist. */
    public static function blockedSince(User $user): ?CarbonImmutable
    {
        $issuer = self::enabled() ? Federation::provider(self::PROVIDER)?->issuer : null;
        $at = $issuer !== null ? DB::table(IdentityLinks::BLOCKS)->where('issuer', $issuer)->where('account_id', (string) $user->id)->value('blocked_at') : null;

        return is_string($at) ? CarbonImmutable::parse($at, (string) config('app.timezone')) : null;   // Core schreibt den Zeitpunkt in Ortszeit (Core #462)
    }

    /** Verknüpfen aus «Mein Konto» erlauben, nachdem die Person ihr Konto bestätigt hat; gilt nur für dieses Konto. */
    private static function allowLink(Request $request, User $user): void
    {
        $request->session()->forget(self::SESSION_CONFIRMING);
        $request->session()->put(self::SESSION_LINK, ['user' => (string) $user->id, 'until' => now()->addMinutes(self::LINK_MINUTES)->getTimestamp()]);
    }

    /** Zu Ident zum Verknüpfen, immer mit neuer Anmeldung dort. Wirft FederationFailed, wenn Ident nicht antwortet. */
    public static function startLink(Request $request, User $user): string
    {
        $location = (string) Federation::start($request, self::PROVIDER, freshLogin: true, linkLabel: true)->headers->get('Location');
        self::allowLink($request, $user);

        return $location;
    }

    /**
     * Auf der Seite vor dem Verknüpfen ein anderes Konto wählen (#808): neue Anmeldung bei Ident, ohne dass eine Verknüpfung
     * entsteht. Die Bestätigung mit dem Passwort gilt weiter bis zu ihrem Ablauf. Wirft FederationFailed.
     */
    public static function linkOther(Request $request, User $user): string
    {
        $until = LinkCheck::until($request) ?? throw FederationFailed::because('link_expired');
        $location = (string) Federation::start($request, self::PROVIDER, freshLogin: true, linkLabel: true)->headers->get('Location');
        LinkCheck::forget($request);
        $request->session()->put(self::SESSION_LINK, ['user' => (string) $user->id, 'until' => $until]);

        return $location;
    }

    /**
     * Abschluss nach geprüfter Identität (Federation::completeUsing). In einer angemeldeten Sitzung wird nie das Konto
     * gewechselt: Mit einer Bestätigung aus «Mein Konto» entsteht die Verknüpfung mit genau diesem Konto, sonst
     * geschieht nichts. Ohne Anmeldung gilt der Ablauf des Core; ist die Identität noch nicht verknüpft, verlangt das
     * Glossary zuerst eine neue Anmeldung bei Ident (geteiltes Gerät). Darf dagegen ein neues Konto entstehen (#185), führt der
     * Core zur Hinweisseite und schliesst selbst ab ({@see NewAccount}); dafür genügt die laufende Anmeldung.
     *
     * @param  array<string, ?string>  $profile  leer: Name und Adresse gibt es erst nach der Hinweisseite (FA8)
     */
    public static function complete(Request $request, Identity $identity, #[\SensitiveParameter] array $profile = [], ?ModuleAssignment $assignment = null): Response
    {
        if (IdentOrganizations::refuses($identity)) {
            LinkCheck::forget($request);
            if ($request->session()->pull(self::SESSION_LINK) !== null && $request->user() !== null && ! self::session($request)) {
                // beim Verknüpfen abgewiesen: Bei Ident ist trotzdem eine Sitzung offen, das Abmelden beendet auch sie (Auflage 123)
                FederatedSessions::begin($request, $identity);
                self::keepLocal($request, true);
            }

            return IdentOrganizations::refuse($request);   // vor dem Anlegen, Verknüpfen und Anmelden (OA5)
        }
        IdentOrganizations::rememberForLink($request, $identity);
        try {
            return self::completeAccepted($request, $identity, $profile, $assignment);
        } finally {
            if (! $request->session()->has(FederatedLogin::SESSION)) {
                IdentOrganizations::forgetForLink($request);   // nichts mehr offen
            }
        }
    }

    /** @param  array<string, ?string>  $profile */
    private static function completeAccepted(Request $request, Identity $identity, #[\SensitiveParameter] array $profile, ?ModuleAssignment $assignment): Response
    {
        $allowed = $request->session()->pull(self::SESSION_LINK);
        // Verknüpft wird nur nach einer neuen Anmeldung bei Ident, nie mit einer dort noch offenen Sitzung (Auflage 113)
        $user = $request->user();
        if ($user instanceof User) {
            $valid = is_array($allowed) && ($allowed['user'] ?? null) === (string) $user->id && (int) ($allowed['until'] ?? 0) >= now()->getTimestamp() && $identity->freshFactor;

            if (LinkCheck::confirmed($request, $user, $identity)) {
                return self::link($request, $user, $identity);   // neue Anmeldung bei Ident war vor der Frage, dasselbe Konto dort
            }
            if ($valid) {
                return LinkCheck::needed($request) && self::linkable($user, $identity)
                    ? self::askLink($request, $user, $identity, (int) $allowed['until'])
                    : self::link($request, $user, $identity);
            }
            if (! IdentRoles::enabled()) {
                return redirect('/konto');
            }
            // dieselbe Person meldet sich neu bei Ident an, damit deren Rollen gelten (MX4, MX5)
            $linked = IdentityLinks::accountFor($identity);
            if ($linked === null) {
                return redirect('/konto')->withErrors(['ident' => 'Die Bestätigung ist abgelaufen. Bitte das Verknüpfen neu starten.']);
            }
            if ($linked !== (string) $user->id) {
                return redirect('/konto')->withErrors(['ident' => 'Bei EduKSX-Ident ist ein anderes Konto angemeldet. Melden Sie sich zuerst hier und dort ab.']);
            }
        }
        $linked = IdentityLinks::accountFor($identity);
        self::dropLink($request);   // eine wartende Verknüpfung gehört zu einer früheren Anmeldung
        if (NewAccount::linking($request) && $linked === null && $identity->freshFactor) {
            $request->attributes->set(FederatedLogin::NO_ACCOUNT, true);   // auf der Hinweisseite gewählt: bestehendes Konto verknüpfen
        }
        $response = FederatedLogin::complete($request, $identity, Federation::accounts() ?? throw FederationFailed::because('not_configured'), $profile, $assignment);
        // Mit «Konto vor dem Verknüpfen zeigen» (#808) fragt das Glossary die Adresse in einer eigenen Anfrage an, auch wenn die Anmeldung bei Ident
        // eben erst war (Core #426); höchstens einmal, falls Ident keine bestätigte Adresse nennt
        $asked = (int) $request->session()->pull(self::SESSION_LABEL, 0) >= now()->getTimestamp();
        $unnamed = ! $asked && config('eduksx.federation.link_label') !== null && ! is_string($request->attributes->get(Federation::LINK_LABEL));
        if ($linked === null && (! $identity->freshFactor || $unnamed) && FederatedLogin::pending($request) !== null) {
            self::dropLink($request);
            $request->session()->put(self::SESSION_LABEL, now()->addMinutes(self::LINK_MINUTES)->getTimestamp());

            return Federation::start($request, self::PROVIDER, freshLogin: true, linkLabel: true);
        }

        return $response;
    }

    /** Käme die Verknüpfung zustande? Sonst gleich abweisen, ohne die Adresse zu zeigen. */
    private static function linkable(User $user, Identity $identity): bool
    {
        $block = self::ownRelinkBlock($user);

        return IdentityLinks::accountFor($identity) === null && self::current($user) === null
            && ($block === null || $block['freigegeben_bis'] !== null) && IdentLinkEffects::blocksLinking($user) === null;
    }

    /** Zuerst zeigen, mit welchem Konto von Ident verknüpft würde (#808). Die Sitzung dort beendet das Abmelden (Auflage 123). */
    private static function askLink(Request $request, User $user, Identity $identity, int $until): Response
    {
        if (! self::session($request)) {
            FederatedSessions::begin($request, $identity);
            self::keepLocal($request, true);
        }
        LinkCheck::ask($request, $user, $identity, $until);

        return redirect()->route('ident.link-check');
    }

    private static function link(Request $request, User $user, Identity $identity): Response
    {
        // Bei Ident ist jetzt eine Sitzung offen: Abmelden muss auch sie beenden, sonst bliebe sie auf einem geteilten Gerät
        // zurück (P24, Auflage 123). Umgekehrt beendet das Abmelden bei Ident diese Sitzung.
        $local = ! self::session($request);
        if (! $local) {
            FederatedSessions::extend($request, $identity);
        } else {
            $request->session()->put(Federation::SESSION_PROVIDER, self::PROVIDER);
            FederatedSessions::begin($request, $identity);
        }
        try {
            if (IdentReconciliation::restorePending()) {
                // nach dem Zurückspielen einer Sicherung gilt die Anmeldung über Ident erst wieder nach dem Abgleich (#820)
                self::keepLocal($request, $local);

                return redirect('/konto')->withErrors(['ident' => 'EduKSX-Ident ist nach einer Wiederherstellung noch gesperrt. Bitte später nochmals versuchen.']);
            }
            if (IdentityLinks::accountFor($identity) === (string) $user->id) {
                if (IdentRoles::enabled()) {
                    Auth::login(User::query()->findOrFail($user->id));
                }

                return redirect('/konto')->with('status', self::LABEL.' ist schon verknüpft.');
            }
            // seit dem Start könnte der zweite Organisations-Admin weggefallen sein
            $blocked = IdentLinkEffects::blocksLinking($user);
            if ($blocked !== null) {
                self::keepLocal($request, $local);

                return redirect('/konto')->withErrors(['ident' => $blocked]);
            }
            IdentityLinks::link($identity, (string) $user->id);   // höchstens eine je Konto (Core #453), auch gleichzeitig
        } catch (FederationFailed $e) {
            [$reason, $message] = self::REFUSED[$e->reason] ?? ['abgewiesen', 'Die Verknüpfung mit EduKSX-Ident hat nicht geklappt. Bitte später nochmals versuchen.'];
            Audit::log($user, $user, 'identity.linked', ['provider' => self::PROVIDER, 'reason' => $reason], 'denied');
            self::keepLocal($request, $local);

            return redirect('/konto')->withErrors(['ident' => $message]);
        }
        if ($local) {
            $request->session()->forget(self::SESSION_OPEN);   // ab jetzt gilt die Sitzung selbst als eine über Ident
        }
        Audit::log($user, $user, 'identity.linked', ['provider' => self::PROVIDER]);
        SecurityNotice::sendTo($user, SecurityNotice::IDENT_LINKED);
        if (IdentRoles::enabled()) {
            // neue Anmeldung desselben Kontos: Der Core übernimmt damit die Rollen aus dem eben geprüften Token
            Auth::login(User::query()->findOrFail($user->id));
        }

        return redirect('/konto')->with('status', self::LABEL.' verknüpft.');
    }

    /**
     * Verknüpfen abgewiesen: Die Sitzung bleibt lokal, sonst gälten ihre Rollen nicht mehr (#186). Die offene Sitzung bei
     * Ident beendet trotzdem erst das Abmelden (Auflage 123), darum bleibt sie vermerkt.
     */
    private static function keepLocal(Request $request, bool $local): void
    {
        if (! $local || ! IdentRoles::enabled()) {
            return;
        }
        $request->session()->put(self::SESSION_OPEN, $request->session()->pull(FederatedSessions::SESSION));
        $request->session()->forget(Federation::SESSION_PROVIDER);
    }

    /** Muss das Abmelden auch zu Ident führen: Sitzung über Ident oder dort noch eine offen? */
    public static function signsOut(Request $request): bool
    {
        return self::session($request) || $request->session()->has(self::SESSION_OPEN);
    }

    /** Der eigene zweite Faktor steht noch aus: Core hat `login.succeeded` geschrieben, angemeldet ist noch niemand. */
    public static function awaitSecondFactor(Request $request): void
    {
        $request->session()->put(self::SESSION_PENDING, true);
    }

    /** Zweiter Faktor bestätigt: Abschluss einer Anmeldung mit Ident festhalten. */
    public static function completed(Request $request, User $user): void
    {
        self::dropLink($request);
        if ($request->session()->pull(self::SESSION_PENDING) === true) {
            Audit::log($user, $user, 'login.second_factor', ['provider' => self::PROVIDER]);
        }
    }

    /** Code-Abfrage abgebrochen: festhalten und den Anbieter der Sitzung vergessen. */
    public static function aborted(Request $request): void
    {
        $id = $request->session()->get('login.id');
        if ($request->session()->get(self::SESSION_PENDING) === true && is_string($id) && ($user = User::query()->find($id)) !== null) {
            Audit::log($user, $user, 'login.second_factor', ['provider' => self::PROVIDER, 'reason' => 'abgebrochen'], 'failed');
        }
        self::forget($request);
    }

    /**
     * Zustand einer Anmeldung mit Ident aus der Sitzung nehmen: vor jeder anderen Anmeldung, damit das Abmelden nicht zu
     * Ident führt und eine offene Verknüpfung nicht im nächsten Konto landet. Vor jedem Ende der Sitzung ohne die
     * Abmeldung des Core ebenso: Ein Refresh-Token (Erprobung auf test) wird dabei widerrufen.
     */
    public static function forget(Request $request): void
    {
        IdentClaims::forget($request);
        LinkCheck::forget($request);
        IdentOrganizations::forgetForLink($request);
        $request->session()->forget([Federation::SESSION_PROVIDER, Federation::SESSION_FACTOR, FederatedSessions::SESSION, FederatedLogin::SESSION, self::SESSION_LABEL, self::SESSION_LINK, self::SESSION_OPEN, self::SESSION_PENDING, self::SESSION_CONFIRMED, self::SESSION_CONFIRMING]);
    }

    /**
     * Angaben und Refresh-Token von Ident verwerfen, die Anmeldung bleibt (P23): nach dem Lösen der Verknüpfung und nach
     * dem Einrichten des eigenen zweiten Faktors. Der Anbieter der Sitzung bleibt, damit das Abmelden zu Ident führt.
     */
    public static function dropClaims(Request $request): void
    {
        IdentClaims::forget($request);
        $request->session()->forget([self::SESSION_CONFIRMED, self::SESSION_CONFIRMING]);
    }

    /** Offene Verknüpfungen verwerfen, die laufende Anmeldung bleibt. */
    public static function dropLink(Request $request): void
    {
        LinkCheck::forget($request);
        $request->session()->forget([FederatedLogin::SESSION, self::SESSION_LINK]);
    }

    /** Ist die laufende Sitzung über Ident angemeldet? */
    public static function session(Request $request): bool
    {
        return $request->session()->get(Federation::SESSION_PROVIDER) === self::PROVIDER;
    }

    /**
     * Abmelden: Core beendet die Sitzung im Glossary, danach folgt die Abmeldung bei Ident (auch bei Aufrufen von Inertia).
     * Kann der Core sie dort nicht selbst beenden, antwortet er mit einer Seite statt einer Weiterleitung (Core #456, AB7);
     * sie erhält hier eine eigene Adresse, weil Inertia nur Weiterleitungen folgt.
     */
    public static function logout(Request $request): Response
    {
        if ($request->session()->has(self::SESSION_OPEN)) {
            $request->session()->put(Federation::SESSION_PROVIDER, self::PROVIDER);
            $request->session()->put(FederatedSessions::SESSION, $request->session()->pull(self::SESSION_OPEN));
        }
        $response = app(FederationController::class)->logout($request);

        if ($request->header('X-Inertia') === null) {
            return $response;
        }
        $page = $response instanceof IlluminateResponse ? $response->getOriginalContent() : null;
        if ($page instanceof View) {
            $request->session()->put(self::SESSION_SIGN_OUT, (string) $page->getData()['continue']);

            return Inertia::location(route('ident.signed-out'));
        }

        return Inertia::location((string) $response->headers->get('Location'));
    }

    /** Hinweisseite nach dem Abmelden, solange die Sitzung bei Ident offen sein kann; ohne solche Abmeldung zur Startseite. */
    public static function signedOut(Request $request): Response
    {
        $continue = $request->session()->pull(self::SESSION_SIGN_OUT);

        return is_string($continue)
            ? response()->view('auth.ident-logout', ['continue' => $continue, 'home' => url('/')])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store, private')
            : redirect('/');
    }

    /** Wartende Verknüpfung verwerfen und bei Ident abmelden; ohne wartende Verknüpfung geschieht nichts. */
    public static function abortLink(Request $request): Response
    {
        // auch eine abgelaufene Bestätigung: Die Sitzung bei Ident kann noch offen sein (AB7)
        if ($request->user() !== null || (! $request->session()->has(FederatedLogin::SESSION) && ! NewAccount::asking($request))) {
            return redirect('/anmelden');
        }
        NewAccount::forget($request);
        $request->session()->forget(FederatedLogin::SESSION);
        $request->session()->put(Federation::SESSION_PROVIDER, self::PROVIDER);

        return self::logout($request);
    }

    /** Antwortet Ident? Holt die Angaben des Ausstellers (vorgehalten), bevor jemand das Passwort bestätigt. */
    public static function reachable(): bool
    {
        try {
            $provider = Federation::provider(self::PROVIDER);

            return $provider !== null && Discovery::metadata($provider)->authorizationEndpoint !== '';
        } catch (FederationFailed|InvalidArgumentException) {
            return false;
        }
    }
}
