<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Audit;
use App\Access\CoreAccess;
use App\Access\ProcessingRestriction;
use App\Access\RoleManager;
use App\Access\Sso\IdentHeld;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentOrganizations;
use App\Access\Sso\IdentRoles;
use App\Access\Sso\RestingAccounts;
use App\Access\UserAccounts;
use App\Data\PersonalData;
use App\Enums\InstitutionKind;
use App\Http\Controllers\Controller;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAudit;
use App\Models\UserIdentity;
use App\Support\History;
use EduKSX\Core\Access\LinkManagement;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Federation\FederationFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Benutzerverwaltung (#38, docs/KONZEPT-BENUTZER.md 3 und 5.4): Liste, Detail mit Rollen, sperren, zweiten Faktor
 * zurücksetzen, Protokoll. Alle Änderungen über RoleManager/AccountManager (Schutzregeln, Audit).
 */
class UserController extends Controller
{
    use ConfirmsManager;

    /** Bezeichnungen der Protokoll-Aktionen. */
    public const ACTIONS = [
        'role.assigned' => 'Rolle vergeben',
        'role.revoked' => 'Rolle entzogen',
        'role.permissions' => 'Rechte der Rolle geändert',
        'role.created' => 'Rolle angelegt',
        'account.created' => 'Konto angelegt',
        'account.blocked' => 'Konto gesperrt',
        'account.unblocked' => 'Konto entsperrt',
        'account.ident_created' => 'Konto bei der ersten Anmeldung mit EduKSX-Ident angelegt',
        'account.ident_ended' => 'EduKSX-Ident meldet: gehört nicht mehr zur Schule',
        'account.ident_restarted' => 'Frist nach eingeschränkter Bearbeitung neu begonnen',
        'account.ident_blocked' => 'Durch EduKSX-Ident gesperrt',
        'account.ident_unblocked' => 'Sperre aus EduKSX-Ident aufgehoben',
        'account.ident_resumed' => 'Wieder mit EduKSX-Ident angemeldet',
        'account.ident_adopted' => 'Konto aus EduKSX-Ident als eigenes übernommen',
        'accounts.locked' => 'Konto gesperrt',
        'accounts.unlocked' => 'Konto entsperrt',
        'accounts.refused' => 'Schritt für dieses Konto abgewiesen',
        'accounts.check_missing' => 'Ohne Angabe zum Prüfen der Anfrage abgewiesen',
        'accounts.request_checked' => 'Anfrage zum Konto geprüft',
        'accounts.lock_limited' => 'Zu viele Sperren oder Entsperrungen, abgewiesen',
        'accounts.notice_failed' => 'Mail zur Sperre nicht zugestellt',
        'accounts.factor_reset_requested' => 'Zurücksetzen des zweiten Faktors beantragt',
        'accounts.factor_reset' => 'Zweiter Faktor zurückgesetzt',
        'accounts.factor_reset_rejected' => 'Zurücksetzen des zweiten Faktors abgelehnt oder zurückgezogen',
        'accounts.factor_reset_expired' => 'Zurücksetzen des zweiten Faktors verfallen',
        'accounts.factor_reset_mail_failed' => 'Mail zum Zurücksetzen nicht zugestellt',
        'accounts.factor_reset_limited' => 'Zu viele Rücksetzungen, abgewiesen',
        'accounts.factor_restored' => 'Zweiter Faktor über den Link neu eingerichtet',
        'accounts.factor_restore_failed' => 'Einrichten über den Link gescheitert',
        'account.password_set_on_server' => 'Passwort auf dem Server gesetzt',
        'mfa.enabled' => 'Zweiter Faktor eingerichtet',
        'mfa.reset' => 'Zweiter Faktor zurückgesetzt',
        'mfa.reset_requested' => 'Link zum Zurücksetzen des zweiten Faktors angefordert',
        'password.reset_sent' => 'Link zum Zurücksetzen des Passworts gesendet',
        'mfa.recovery_codes' => 'Neue Wiederherstellungscodes',
        'mfa.recovery_used' => 'Wiederherstellungscode verwendet',
        'account.password' => 'Passwort geändert',
        'account.deleted' => 'Konto gelöscht',
        'account.deletion_scheduled' => 'Konto zum Löschen vorgemerkt',
        'account.deletion_restored' => 'Gelöschtes Konto wiederhergestellt',
        'role.requested' => 'Als Moderator/in beworben',
        'account.notices_reset' => 'Hinweise wieder angezeigt',
        'role.request_withdrawn' => 'Bewerbung zurückgezogen',
        'role.request_accepted' => 'Bewerbung angenommen',
        'role.request_rejected' => 'Bewerbung abgelehnt',
        'account.delete_requested' => 'Link zum Löschen des Kontos gesendet',
        'system.testmail' => 'Testmail ausgelöst',
        'system.mail_retry' => 'Fehlgeschlagene Mail erneut versucht',
        'system.mail_forget' => 'Fehlgeschlagene Mail verworfen',
        'account.registered' => 'Registriert',
        'account.verified' => 'E-Mail bestätigt',
        'account.email_change_requested' => 'Änderung der E-Mail-Adresse angefragt',
        'account.email_changed' => 'E-Mail-Adresse geändert',
        'audit.cleaned' => 'Protokoll bereinigt (Adressen, gelöschte Konten)',
        'account.password_link_requested' => 'Link zum Setzen eines Passworts gesendet',
        'account.password_reset' => 'Passwort über Link zurückgesetzt',
        'privacy.acknowledged' => 'Datenschutzerklärung zur Kenntnis genommen',
        'identity.linked' => 'Anmeldedienst verknüpft',
        'identity.unlinked' => 'Anmeldedienst gelöst',
        'identity.unlink_confirmed' => 'Lösen durch den Abgleich mit EduKSX-Ident bestätigt',
        'identity.unlink_refused' => 'Lösen eines Anmeldedienstes abgewiesen',
        'identity.relink_released' => 'Neue Verknüpfung mit EduKSX-Ident freigegeben',
        'identity.redirect_released' => 'Verknüpfung mit EduKSX-Ident für ein anderes Konto freigegeben',
        'identity.redirect_agreed' => 'Verknüpfung mit einem anderen Konto zugestimmt',
        'identity.redirect_confirmed' => 'Verknüpfung mit EduKSX-Ident berichtigt',
        'identity.link_confirmed' => 'Konto für EduKSX-Ident durch die Verwaltung bestätigt',
        'identity.new_account_allowed' => 'Neues Konto statt dieses erlaubt',
        'identity.account_replaced' => 'Durch ein neues Konto ersetzt',
        'identity.release_withdrawn' => 'Freigabe zur Verknüpfung entfallen',
        'identity.link_refused' => 'Verknüpfung mit EduKSX-Ident abgewiesen',
        'identity.account_kept' => 'Konto trotz Löschung bei EduKSX-Ident behalten',
        'identity.ambiguous' => 'Zeit mit mehreren Verknüpfungen zu EduKSX-Ident',
        'identity.clarified' => 'Verknüpfung mit EduKSX-Ident geklärt',
        'login.succeeded' => 'Von EduKSX-Ident bestätigt',
        'login.second_factor' => 'Anmeldung mit EduKSX-Ident: zweiter Faktor',
        'logout.succeeded' => 'Abgemeldet (EduKSX-Ident)',
        'logout.by_provider' => 'Von EduKSX-Ident abgemeldet',
        'account.locked_by_ident' => 'Von EduKSX-Ident gesperrt',
        'membership.removed_by_ident' => 'Von EduKSX-Ident aus der Organisation entfernt',
        'account.ident_held' => 'Meldung von EduKSX-Ident zurückgehalten',
        'account.processing_restricted' => 'Bearbeitung eingeschränkt',
        'account.processing_unrestricted' => 'Einschränkung aufgehoben',
        'account.processing_reviewed' => 'Einschränkung überprüft, neues Datum',
        'account.processing_review_confirmed' => 'Verlängerung der Einschränkung bestätigt',
        'account.processing_review_due' => 'Überprüfung der Einschränkung fällig',
        'account.processing_review_overdue' => 'Überprüfung der Einschränkung überfällig',
        'account.processing_review_reported' => 'Überfällige Überprüfung an die Funktionsadresse gemeldet',
        'account.data_exported' => 'Daten herausgegeben',
        'personal_data.disclosed' => 'Eigene Daten heruntergeladen',
        'rights.refused' => 'Grundrecht abgeschaltet, abgewiesen',
        'rights.limit_exceeded' => 'Tagesgrenze überschritten',
        'organization.admin_granted' => 'Organisations-Admin vergeben',
        'organization.admin_dormant' => 'Organisations-Admin ruht (EduKSX-Ident)',
        'auth.local_login_linked' => 'Mit Passwort angemeldet (mit EduKSX-Ident verknüpft)',
        'organization.admin_revoked' => 'Organisations-Admin entzogen',
        'organization.member_blocked' => 'In der Organisation gesperrt',
        'organization.member_unblocked' => 'In der Organisation entsperrt',
        'organization.member_removed' => 'Aus der Organisation entfernt',
        'organization.join_confirmed' => 'Beitritt bestätigt',
        'organization.join_rejected' => 'Beitritt abgelehnt',
    ];

    public function __construct(private readonly RoleManager $roles, private readonly AccountManager $accounts) {}

    public function index(): Response
    {
        $roleNames = Role::query()->pluck('name', 'id');
        $assignments = DB::table('user_roles')->get()->groupBy('user_id');

        // Organisation je Konto (#412): aktive Mitgliedschaft in einer nicht gelöschten Organisation
        $memberships = self::memberships();

        // von Ident gemeldete, zurückgehaltene Sperren und Löschungen (#185)
        $held = IdentHeld::open();
        $users = User::query()->orderBy('last_name')->orderBy('first_name')->get()->map(fn (User $u): array => $u->is_processing_restricted ? [
            // Bearbeitung eingeschränkt (#312, DB B13): Daten nicht anzeigen
            'id' => $u->id, 'name' => 'Bearbeitung eingeschränkt', 'community_name' => null, 'einrichtung' => '', 'email' => '',
            'rollen' => [], 'status' => $u->status, 'zweiter_faktor' => false,
            'organisation' => null, 'letzte_anmeldung' => null, 'angelegt' => null,
            'loeschen_am' => null,   // die Löschung wartet (#872)
            'ueberpruefen_am' => $u->restriction_review_on?->toDateString(),
            'frist_abgelaufen' => ProcessingRestriction::expired($u),
            'ident_gemeldet' => $held[(string) $u->id] ?? null,
        ] : [
            'id' => $u->id,
            'name' => $u->name,
            'community_name' => $u->community_name,
            'einrichtung' => $u->institutionLabel(),
            'email' => $u->isEmergency() ? '' : AccountManager::shownEmail($u),   // der Anmeldename bleibt im Umschlag
            'notfallkonto' => $u->isEmergency(),
            'rollen' => ($assignments[$u->id] ?? collect())->map(fn ($a): string => (string) ($roleNames[$a->role_id] ?? ''))->values()->all(),
            'status' => $u->status,
            'zweiter_faktor' => $u->hasTwoFactor(),
            'organisation' => $memberships[$u->id] ?? null,
            'letzte_anmeldung' => $u->last_login_on?->toDateString(),
            'angelegt' => $u->created_at?->toDateString(),
            // zum Löschen vorgemerkt (#626): Tag der endgültigen Löschung
            'loeschen_am' => AccountManager::deletionDue($u)?->toDateString(),
            'ident_gemeldet' => $held[(string) $u->id] ?? null,
        ])->all();

        return Inertia::render('admin/users', ['benutzer' => $users,
            // mit dem Rollenmodell des Core geben die Rollen der Liste ausser den Grundrechten nichts frei (#838)
            'rechte_core' => CoreAccess::rightsNotice()]);
    }

    /**
     * Organisation je Konto (#412, #414): aktive Mitgliedschaft in einer nicht gelöschten Organisation.
     *
     * @return array<string, array{id: string, name: string, rolle: string}>
     */
    private static function memberships(?string $userId = null): array
    {
        $out = [];
        OrganizationMember::query()->with('organization')
            ->where('status', 'active')
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->whereHas('organization')
            ->get()
            ->each(function (OrganizationMember $m) use (&$out): void {
                $out[$m->user_id] = [
                    'id' => $m->organization->id,
                    'name' => $m->organization->name,
                    'rolle' => $m->roleLabel(),
                ];
            });

        return $out;
    }

    /** Konto administrativ anlegen (solange keine Selbstregistrierung möglich ist). */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', Password::defaults()],
        ]);
        $user = User::query()->create([
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
            'email' => strtolower((string) $data['email']), 'password' => $data['password'],
        ]);
        Audit::log($this->currentUser($request), $user, 'account.created');
        $this->roles->assignDefault($user, 'Kontoanlage');

        return redirect("/admin/benutzer/{$user->id}")->with('status', 'Konto angelegt (Rolle Benutzer). Weitere Rollen jetzt zuweisen.');
    }

    /** Daten eines Kontos für eine Anfrage per Brief (#312, DB-Standard B8); Aufruf im Sicherheitsprotokoll. */
    public function data(Request $request, User $user): JsonResponse
    {
        abort_if($user->isEmergency(), 403, 'Ein Notfallkonto gehört zu keiner Person.');
        Audit::log($this->currentUser($request), $user, 'account.data_exported');

        return response()->json(app(PersonalData::class)->export($user), 200, [
            'Content-Disposition' => 'attachment; filename="glossary-meine-daten-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function show(Request $request, User $user): Response|RedirectResponse
    {
        $actor = $this->currentUser($request);
        if ($user->isEmergency()) {
            return redirect('/admin/benutzer')->with('status', 'Ein Notfallkonto wird nur auf dem Server verwaltet (php artisan eduksx:notfallkonto).');
        }
        if ($user->is_processing_restricted) {
            // Bearbeitung eingeschränkt (#312, DB B13): nicht anzeigen; Auskunft über «Daten exportieren» bleibt
            return redirect('/admin/benutzer')->with('status', 'Die Bearbeitung dieses Kontos ist eingeschränkt (Aufheben: php artisan glossary:einschraenken --aufheben).');
        }
        $assigned = $user->roleKeys();
        $roles = Role::query()->orderBy('sort_order')->get()->map(fn (Role $r): array => [
            'key' => $r->key,
            'name' => $r->name,
            'beschreibung' => $r->description,
            'zugewiesen' => in_array($r->key, $assigned, true),
            // Anzeige: nur innerhalb der eigenen Befugnis änderbar (geprüft wird im RoleManager)
            // Rollenmodell aus Core (#682, S5): nur Anzeige, vergeben wird unter «Rechte»
            'aenderbar' => ! CoreAccess::active() && ($actor->isDeveloper()
                || ($r->key !== Role::DEVELOPER && $actor->id !== $user->id
                    && array_diff($r->permissionKeys(), $actor->permissions()) === [])),
        ])->all();

        $names = User::query()->pluck('name', 'id');
        $roleNames = Role::query()->pluck('name', 'id');
        $audit = UserAudit::query()->where('target_user_id', $user->id)->latest('id')->limit(100)->get()
            ->map(fn (UserAudit $e): array => [
                'id' => $e->id,
                'am' => $e->created_at->toIso8601String(),
                'aktion' => self::ACTIONS[$e->action] ?? $e->action,
                'rolle' => $e->target_role_id !== null ? ($roleNames[$e->target_role_id] ?? null) : null,
                'von' => $e->actor_id !== null ? ($names[$e->actor_id] ?? 'gelöschtes Konto') : ($e->actor_label ?? 'System'),
                'ergebnis' => $e->result,
                'grund' => is_array($e->new_values) && isset($e->new_values['reason']) ? (string) $e->new_values['reason'] : null,
            ])->all();

        return Inertia::render('admin/user-show', [
            'benutzer' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => AccountManager::shownEmail($user),
                'community_name' => $user->community_name,
                'funktion' => $user->function,
                'einrichtung' => $user->institutionLabel(),
                'letzte_anmeldung' => $user->last_login_on?->toDateString(),
                'status' => $user->status,
                'gesperrt_am' => $user->blocked_at?->toIso8601String(),
                'sperrgrund' => AccountManagement::LOCK_REASONS[$user->blocked_reason] ?? null,
                'ident_gesperrt_am' => $user->ident_blocked_at?->toIso8601String(),
                'ident_sperrt' => AccountManager::blockedByIdent($user),
                // Konto aus EduKSX-Ident ohne Schule (#186): ruht bis zu diesem Tag, dann löscht es der tägliche Lauf
                'ruht_bis' => RestingAccounts::rests($user) ? RestingAccounts::until($user)?->toIso8601String() : null,
                // zum Löschen vorgemerkt (#626): vorläufig gelöscht am, endgültig am; wiederherstellen nur Super-Admins
                'geloescht_am' => $user->deletion_scheduled_at?->toIso8601String(),
                'loeschen_am' => AccountManager::deletionDue($user)?->toDateString(),
                'darf_wiederherstellen' => $actor->hasPermission('system') && ! AccountManager::isReplaced($user),
                'zweiter_faktor' => $user->hasTwoFactor(),
                // Zurücksetzen löst die Verknüpfung mit EduKSX-Ident und verlangt den Code der handelnden Person (#828)
                'ident_verknuepft' => AccountManager::hasActiveIdentLink($user),
                'angelegt' => $user->created_at?->toIso8601String(),
                // Alle Angaben lesend (#414), ohne Geheimnisse (Passwort, zweiter Faktor, Tokens) – docs/DATENKLASSEN.md
                'angaben' => [
                    'vorname' => $user->first_name,
                    'nachname' => $user->last_name,
                    'art_einrichtung' => InstitutionKind::tryFrom((string) $user->institution_kind)?->label(),
                    'einrichtung_name' => $user->institution_name,
                    'einheitsgemeinde' => $user->is_unified_municipality,
                    'organisation' => self::memberships($user->id)[$user->id] ?? null,
                    'passwort_gesetzt' => $user->has_password,
                    'zweiter_faktor_seit' => $user->two_factor_confirmed_at?->toIso8601String(),
                    'anmeldedienste' => [
                        ...$user->identities()->orderBy('created_at')->get()->map(fn (UserIdentity $i): array => [
                            'anbieter' => UserIdentity::PROVIDERS[$i->provider] ?? $i->provider,
                            'seit' => $i->created_at?->toDateString(),
                            'zuletzt' => $i->last_used_at?->toDateString(),
                        ])->all(),
                        // Ident: der Zeitpunkt der letzten Anmeldung wird nicht gespeichert (#185)
                        ...array_map(fn (array $l): array => ['anbieter' => $l['anbieter'], 'seit' => $l['seit'], 'zuletzt' => null], IdentLogin::links($user)),
                    ],
                    'datenschutz_version' => $user->privacy_notice_version,
                    'datenschutz_am' => $user->privacy_notice_acknowledged_at?->toIso8601String(),
                    'news' => $user->has_news_opt_in,
                    'news_am' => $user->news_answered_at?->toIso8601String(),
                    'hinweis_inaktiv_am' => $user->inactivity_notice_sent_at?->toIso8601String(),
                ],
                'rechte' => $user->permissions(),
                'selbst' => $actor->id === $user->id,
            ],
            // Verknüpfung mit Ident lösen und freigeben (Core #453); die Kennung bei Ident steht nirgends
            'ident_verknuepfung' => IdentLogin::enabled() ? ['verknuepft' => IdentLogin::current($user) !== null, 'sperre' => IdentLogin::relinkBlock($user), 'moeglich' => AccountManager::mayManage($actor, $user), 'bei_ident' => IdentRoles::session(), 'organisation' => IdentOrganizations::ofSession($actor)?->name, 'bestaetigt' => StepUp::isFresh($request), 'anfrage' => $this->requestResult($request, $user), 'entscheid' => $this->decision($request, $actor, $user)] : null,
            'sicherheit' => AccountManager::mayManage($actor, $user) ? $this->security($request, $actor, $user) : null,
            'rollen' => $roles,
            'rechte_core' => CoreAccess::rightsNotice(),
            'protokoll' => $audit,
            // Verlauf (#417): Änderungen an den Angaben und Aktionen, unten aufklappbar
            'verlauf' => History::forUser($user),
        ]);
    }

    /** Rollen setzen: Unterschiede einzeln über den RoleManager (jede Änderung geprüft und protokolliert). */
    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['rollen' => ['array'], 'rollen.*' => ['string']]);
        $wanted = array_values(array_map('strval', (array) ($data['rollen'] ?? [])));
        $current = $user->roleKeys();
        $actor = $this->currentUser($request);

        try {
            DB::transaction(function () use ($actor, $user, $wanted, $current): void {
                foreach (array_diff($wanted, $current) as $key) {
                    $this->roles->assign($actor, $user, Role::byKey($key));
                }
                foreach (array_diff($current, $wanted) as $key) {
                    $this->roles->revoke($actor, $user, Role::byKey($key));
                }
            });
        } catch (AccessDenied $e) {
            // abgewiesener Versuch bleibt im Protokoll (ausserhalb der zurückgerollten Transaktion)
            Audit::log($actor, $user, 'role.assigned', ['reason' => $e->getMessage(), 'requested' => $wanted], 'denied');

            throw ValidationException::withMessages(['rollen' => $e->getMessage()]);
        }

        return back()->with('status', 'Rollen gespeichert.');
    }

    /** Sperren und Entsperren nach den Regeln des Core (#894): mit Grund und eben bestätigtem eigenem zweitem Faktor. */
    public function block(Request $request, User $user): SymfonyResponse
    {
        $data = $request->validate(['grund' => ['required', 'string', Rule::in(array_keys(AccountManagement::LOCK_REASONS))]]);

        return $this->confirmManager($request, $this->currentUser($request), $user, reuse: true)
            ?? $this->account(fn () => $this->accounts->lock($request, $user, (string) $data['grund']), 'Konto gesperrt – Sitzungen beendet.');
    }

    public function unblock(Request $request, User $user): SymfonyResponse
    {
        $check = self::requestCheck($request);
        if (($confirm = $this->confirmManager($request, $this->currentUser($request), $user, reuse: true)) !== null) {
            return $confirm;
        }
        $stays = $user->blocked_at !== null && AccountManager::blockedByIdent($user);

        return $this->account(fn () => $this->accounts->unlock($request, $user, $check), $stays
            ? 'Sperre der Verwaltung aufgehoben. Die Sperre aus EduKSX-Ident bleibt.' : 'Konto entsperrt.');
    }

    /** Bei einem geschützten Konto steht zuerst fest, wie die Anfrage geprüft wurde (KONZEPT-ANMELDUNG ZF11). */
    public function sendPasswordReset(Request $request, User $user): SymfonyResponse
    {
        $actor = $this->currentUser($request);
        $check = self::requestCheck($request);
        $protected = AccountManager::mayManage($actor, $user) && UserAccounts::isPrivileged($user);
        if ($protected && ($confirm = $this->confirmManager($request, $actor, $user, reuse: true)) !== null) {
            return $confirm;
        }

        return $this->account(function () use ($request, $actor, $user, $check, $protected): void {
            if ($protected) {
                $this->accounts->requestChecked($request, $user, $check);
            }
            $this->accounts->sendPasswordReset($actor, $user);
        }, 'Link zum Zurücksetzen des Passworts gesendet (60 Minuten gültig).');
    }

    /**
     * Zweiten Faktor zurücksetzen nach den Regeln des Core (#894). Endet dabei eine Verknüpfung mit EduKSX-Ident, genügt wie beim Lösen keine
     * frühere Bestätigung (VK14, #828).
     */
    public function resetTwoFactor(Request $request, User $user): SymfonyResponse
    {
        $data = $request->validate(['mit_code' => ['nullable', 'boolean']]);
        $check = self::requestCheck($request);
        if (($confirm = $this->confirmManager($request, $this->currentUser($request), $user, reuse: ! AccountManager::hasIdentLink($user))) !== null) {
            return $confirm;
        }
        $response = $this->account(function () use ($request, $user, $data, $check, &$result): void {
            $result = $this->accounts->resetFactor($request, $user, (bool) ($data['mit_code'] ?? false), $check);
        }, '');
        /** @var array{status: 'pending'|'issued', code: string|null} $result */
        $this->flashCode($request, $user, $result);

        return $response->with('status', $result['status'] === 'pending'
            ? 'Beantragt. Eine zweite Person der Benutzerverwaltung bestätigt innert 7 Tagen. Bis dahin ändert sich nichts.'
            : self::resetDone($result['code'] !== null));
    }

    /** Antrag als zweite Person bestätigen, ablehnen oder als erste zurückziehen (#894, PP6). */
    public function decideReset(Request $request, User $user, string $reset, string $aktion): SymfonyResponse
    {
        abort_unless(FactorReset::query()->whereKey($reset)->where('account_id', (string) $user->id)->exists(), 404);
        if (($confirm = $this->confirmManager($request, $this->currentUser($request), $user, reuse: $aktion === 'ablehnen' || ! AccountManager::hasIdentLink($user))) !== null) {
            return $confirm;
        }
        if ($aktion === 'ablehnen') {
            return $this->account(fn () => app(AccountManagement::class)->rejectReset($request, $reset), 'Antrag erledigt. Der zweite Faktor bleibt, wie er ist.');
        }
        $response = $this->account(function () use ($request, $user, $reset, &$result): void {
            $result = $this->accounts->confirmReset($request, $user, $reset);
        }, '');
        /** @var array{code: string} $result */
        $this->flashCode($request, $user, $result);

        return $response->with('status', self::resetDone(true));
    }

    /** Wie die Anfrage geprüft wurde; feste Liste des Core, kein Freitext. */
    private static function requestCheck(Request $request): ?RequestCheck
    {
        $data = $request->validate(['pruefweg' => ['nullable', 'string', Rule::enum(RequestCheck::class)]]);

        return RequestCheck::tryFrom((string) ($data['pruefweg'] ?? ''));
    }

    private static function resetDone(bool $code): string
    {
        return 'Zweiter Faktor zurückgesetzt, Sitzungen beendet. Die Person erhält einen Link per E-Mail, gültig '.AccountManagement::LINK_MINUTES.' Minuten'
            .($code ? '. Geben Sie ihr den Code unten persönlich.' : ', und richtet den neuen Faktor mit ihrem Passwort ein.');
    }

    /** Konto löschen (#626): sofort gesperrt, endgültig nach der Frist. */
    /** Verknüpfung mit EduKSX-Ident lösen oder eine neue freigeben (Core #453): nur mit eben bestätigtem eigenem zweitem Faktor. */
    public function ident(Request $request, User $user, string $aktion): SymfonyResponse
    {
        abort_unless(IdentLogin::enabled(), 404);
        $data = $request->validate(['ziel_email' => ['nullable', 'string', 'max:190']]);
        $email = strtolower(trim((string) ($data['ziel_email'] ?? '')));
        if (($confirm = $this->confirmManager($request, $this->currentUser($request), $user)) !== null) {
            return $confirm;
        }
        try {
            if ($aktion === 'freigeben' && $email !== '') {
                // irrtümlich mit diesem Konto verknüpft (VK4 d); eine unbekannte Adresse erhält dieselbe Antwort wie ein unzulässiges Konto
                $request->attributes->set(IdentLogin::RELEASING, true);
                LinkManagement::releaseTo($request, (string) $user->id, IdentLogin::PROVIDER, (string) User::query()->where('email', $email)->value('id'));

                return back()->with('status', 'Für das andere Konto freigegeben, 7 Tage gültig. Eine zweite Person muss mit dem Code der betroffenen Person zustimmen.');
            }
            if ($aktion === 'freigeben') {
                LinkManagement::release($request, (string) $user->id, IdentLogin::PROVIDER);

                return back()->with('status', 'Neue Verknüpfung freigegeben, 7 Tage gültig.');
            }
            LinkManagement::unlinkFor($request, IdentLogin::current($user) ?? '');

            return back()->with('status', 'Verknüpfung mit EduKSX-Ident gelöst, Sitzungen darüber beendet.');
        } catch (FederationFailed $e) {
            throw ValidationException::withMessages([$e->reason === 'link_target_refused' ? 'ziel_email' : 'code' => match ($e->reason) {
                'unlink_no_other_login' => 'Dieses Konto hat kein eigenes Passwort und könnte sich danach nicht mehr anmelden. Die Person setzt zuerst eines über «Passwort vergessen». Sperren können Sie das Konto sofort.',
                'link_target_refused' => 'Dieses Konto kommt nicht in Frage. Es muss aktiv sein, ein eigenes Passwort haben, schon einmal benutzt worden sein, Mitglied der Organisation sein, für die Sie über EduKSX-Ident angemeldet sind, und darf nicht Ihr eigenes oder schon mit EduKSX-Ident verknüpft sein.',
                'release_by_other' => 'Diese Freigabe muss eine andere Person der Benutzerverwaltung erteilen.',
                default => 'Das ist für dieses Konto nicht möglich.',
            }]);
        }
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->account(fn () => $this->accounts->scheduleDeletion($this->currentUser($request), $user), '');

        return back()->with('status', 'Konto gelöscht – gesperrt bis zur endgültigen Löschung am '.AccountManager::deletionDue($user)?->format('d.m.Y').'.');
    }

    /** Vorgemerktes Konto wiederherstellen (#626): nur Super-Admins; bleibt gesperrt. */
    public function restore(Request $request, User $user): RedirectResponse
    {
        return $this->account(fn () => $this->accounts->restoreDeletion($this->currentUser($request), $user), 'Konto wiederhergestellt – es bleibt gesperrt, bis es entsperrt wird.');
    }

    // ---------- intern ----------

    /** Ein nötiger Code der Verwaltung gilt nur für diese eine Antwort. */
    private const FACTOR_CODE = 'factor_reset.code';

    /**
     * Sperren und zweiter Faktor (#894), nur für die Anzeige; geprüft wird bei der Aktion.
     *
     * @return array<string, mixed>
     */
    private function security(Request $request, User $actor, User $user): array
    {
        $pending = FactorReset::query()->where('account_id', (string) $user->id)->where('status', 'pending')->where('expires_at', '>', now())->first();
        $code = $request->session()->get(self::FACTOR_CODE);
        if (is_array($code)) {
            Inertia::encryptHistory();   // der Code steht nur in dieser Antwort, nie lesbar im Verlauf des Browsers
        }

        return [
            'gruende' => AccountManagement::LOCK_REASONS,
            'pruefwege' => array_map(fn (RequestCheck $c): array => ['wert' => $c->value, 'text' => $c->label()], RequestCheck::cases()),
            'bestaetigt' => StepUp::isFresh($request),
            'bei_ident' => IdentRoles::session(),
            // Zurücksetzen löst eine Verknüpfung mit EduKSX-Ident (#828)
            'loest_ident' => AccountManager::hasActiveIdentLink($user),
            'war_ident' => AccountManager::hasIdentLink($user),
            'wartet_auf_person' => AccountManager::mustUseLink($user),
            'zweite_person' => UserAccounts::isPrivileged($user),
            'antrag' => $pending !== null ? [
                'id' => $pending->id,
                'am' => $pending->created_at?->toIso8601String(),
                'bis' => $pending->expires_at->toIso8601String(),
                'eigener' => $pending->requested_by_id === (string) $actor->id,
            ] : null,
            'code' => is_array($code) && ($code['konto'] ?? null) === (string) $user->id ? $code['code'] : null,
        ];
    }

    /** @param  array{code: string|null}  $result */
    private function flashCode(Request $request, User $user, array $result): void
    {
        if ($result['code'] !== null) {
            $request->session()->flash(self::FACTOR_CODE, ['konto' => (string) $user->id, 'code' => $result['code']]);
        }
    }

    /**
     * Kann die angemeldete Person über eine Anfrage zu diesem Konto entscheiden (#891, Core #517)? Nur für die Anzeige, geprüft wird
     * beim Entscheid. Wer beteiligt war, sagt die Seite nicht.
     *
     * @return 'moeglich'|'beteiligt'|'unbekannt'|null null ohne gültige Freigabe oder solange die eigene Bestätigung nicht frisch ist
     */
    private function decision(Request $request, User $actor, User $user): ?string
    {
        if (! StepUp::isFresh($request) || ! AccountManager::mayManage($actor, $user) || (IdentLogin::relinkBlock($user)['freigegeben_bis'] ?? null) === null) {
            return null;
        }

        try {
            $may = LinkManagement::mayDecide($request, (string) $user->id, IdentLogin::PROVIDER);
        } catch (FederationFailed) {
            return null;   // Bestätigung eben abgelaufen
        }

        return match (true) {
            $may => 'moeglich',
            IdentLogin::unknownInvolved($user) => 'unbekannt',
            default => 'beteiligt',
        };
    }

    /** @return array<string, mixed>|null Ergebnis der eben geprüften Anfrage, nur bei diesem Konto (#836) */
    private function requestResult(Request $request, User $user): ?array
    {
        $result = $request->session()->get(IdentRequestController::RESULT);

        if (! is_array($result) || ($result['konto'] ?? null) !== (string) $user->id) {
            return null;
        }
        $target = is_string($result['ziel']) ? User::query()->find($result['ziel']) : null;

        return ['ziel' => $target !== null ? ['id' => (string) $target->id, 'name' => $target->name, 'email' => $target->email] : null] + $result;
    }

    private function account(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages(['konto' => $e->getMessage()]);
        } catch (ValidationException $e) {
            // Abweisung des Core (#894): Seine Meldungen zum Konto stehen auf der Seite unter «konto»
            throw ValidationException::withMessages([isset($e->errors()['check']) ? 'pruefweg' : 'konto' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('status', $message);
    }
}
