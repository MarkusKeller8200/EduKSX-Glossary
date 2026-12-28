<?php

namespace App\Organizations;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Audit;
use App\Access\CoreAccess;
use App\Access\ManagerRecipients;
use App\Access\RoleManager;
use App\Access\Schema2\Manifest;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentOrganizations;
use App\Access\Sso\IdentRoles;
use App\Access\UserAccounts;
use App\Enums\MemberRole;
use App\Enums\MemberStatus;
use App\Glossary\TwoFactor;
use App\Mail\JoinRequested;
use App\Mail\OrganizationChangedByPlatform;
use App\Mail\OrganizationInvitationMail;
use App\Mail\OrganizationReported;
use App\Mail\TwoFactorRemoved;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationJoinRequest;
use App\Models\OrganizationMember;
use App\Models\OrganizationTermOverride;
use App\Models\Proposal;
use App\Models\Role;
use App\Models\ServiceAccount;
use App\Models\Term;
use App\Models\TermUserOverride;
use App\Models\User;
use App\Models\UserIdentity;
use App\Proposals\ProposalService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Einzige Stelle, die Organisationen ändert (#148, DEC-025, docs/KONZEPT-ORGANISATION.md).
 *
 * - Gründen ab Recht «create-organization» (Benutzer); die gründende Person wird Organisations-Admin (nur die Rolle
 *   «Organisations-Admin», keine Fachrechte). Selbstgründung nach Architektur KONZEPT-ROLLEN RO14 (SG1–SG7):
 *   höchstens eine gegründete Organisation je Konto, Sperrfrist nach dem Löschen (Einstellung
 *   «organizations.refound_days», am Konto), Einladungen begrenzt und 14 Tage gültig, keine automatische Aufnahme
 *   über die Domain (Vorschlag nur nach Opt-in der Organisation, die Person fragt an, ein Organisations-Admin
 *   bestätigt), Kennzeichen «nicht verifiziert», Meldemöglichkeit, Umbenennen, Sperren und Verifizieren durch die
 *   Rechteverwaltung der Plattform (mit Mail an die Organisations-Admins), Gründer bei Kontolöschung anonymisiert.
 *   Auflagen der Datenschutzprüfung P9 (docs/DATENSCHUTZ-AUFLAGEN.md, Nr. 43 bis 55).
 * - Höchstens eine Organisation je Konto.
 * - Verwalten (Name, Einladungen, Mitglieder, Darstellung) nur aktive Organisations-Admins dieser Organisation mit
 *   bestätigtem zweitem Faktor.
 * - Es bleibt immer mindestens ein Organisations-Admin, solange die Organisation Mitglieder hat.
 * - Einladungen nimmt die eingeladene Person aktiv an (bestätigt 08.11.2026), auch nach einer neuen Registrierung mit
 *   der eingeladenen Adresse (P9 Auflage 44); nach dem Entfernen ist eine neue Einladung möglich.
 * - Vorschläge von Mitgliedern bestätigt ein Organisations-Admin, bevor sie in die Moderation gehen.
 * - Die persönliche Darstellung der Mitglieder gibt ein Organisations-Admin frei (eigene Texte ohne Freigabe).
 * - Wer Organisations-Admin wird, erhält die globale Rolle «Organisations-Admin» (Servicekonten, zweiter Faktor);
 *   beim Entzug wird sie nur entfernt, wenn die Organisation sie vergeben hat.
 *
 * Jede Änderung und jeder abgewiesene Versuch landet im Audit-Protokoll (Aktionen «organization.*»), mit der Kennung
 * der Organisation statt ihres Namens (P9 Auflage 49).
 */
final class OrganizationService
{
    /** Bezeichnung im Rollen-Protokoll, wenn die Organisation die Rolle vergibt oder entzieht. */
    public const LABEL = 'Organisation';

    /** Gründe für «Organisation melden» (RO14 SG6): Schlüssel → Bezeichnung; im Protokoll nur der Schlüssel. */
    public const REPORT_REASONS = [
        'taeuschung' => 'täuscht eine Schule oder Behörde vor',
        'name' => 'unangemessener Name',
        'anderes' => 'anderes',
    ];

    public function __construct(private readonly RoleManager $roles) {}

    /**
     * Mitgliedschaft eines Kontos (auch gesperrt). In einer Sitzung über EduKSX-Ident gilt die Organisation des Tokens (#186,
     * R5, OA9): Ohne eigene Mitgliedschaft darin entsteht sie nur für diese Anfrage und wird nie gespeichert (GR6).
     */
    public function membershipOf(User $user): ?OrganizationMember
    {
        $organization = IdentOrganizations::ofSession($user);

        return $organization === null ? $this->ownMembershipOf($user)
            : $this->ownMembershipOf($user, $organization) ?? OrganizationMember::fromIdent($user, $organization);
    }

    /** Eigene, gespeicherte Mitgliedschaft, unabhängig von der Sitzung. */
    private function ownMembershipOf(User $user, ?Organization $in = null): ?OrganizationMember
    {
        return $user->isEmergency() ? null : OrganizationMember::query()->where('user_id', $user->id)->when($in !== null, fn ($q) => $q->where('organization_id', $in?->id))->with('organization')->first();
    }

    /** Organisation, deren Darstellung für das Konto gilt: nur aktive Mitglieder eines aktiven Kontos. */
    public function activeOrganizationOf(?User $user): ?Organization
    {
        if ($user === null || ! $user->isActive()) {
            return null;
        }
        $member = $this->membershipOf($user);

        return $member !== null && $member->isActive() ? $member->organization : null;
    }

    /**
     * Persönliche Darstellung nur mit eigener Mitgliedschaft: Sie braucht die Freigabe der Organisation, und dafür müsste das
     * Glossary festhalten, wer zu ihr gehört (GR6).
     */
    public function personalDisplayIn(User $user): ?Organization
    {
        $member = $this->membershipOf($user);

        return $member !== null && $member->exists ? $this->activeOrganizationOf($user) : null;
    }

    /**
     * Hat das Konto das Recht «Organisation verwalten» (`organizations.manage`) in dieser Organisation (#765)? Einzige Prüfung
     * für alle Aufgaben der Organisations-Admins. Das Recht kommt aus der Rolle in der Mitgliedschaft ({@see MemberRole::abilities()}),
     * in einer von EduKSX-Ident geführten Organisation nur aus der Modulrolle der Sitzung.
     */
    public function mayManage(User $user, Organization $organization): bool
    {
        $member = $this->membershipOf($user);

        return $member !== null && $member->organization_id === $organization->id && $member->isActive()
            && (in_array(Manifest::ORGANIZATION_ABILITY, $member->abilities(), true) && ! IdentRoles::linked($user)
                || IdentOrganizations::administers($user, $organization));
    }

    public function create(User $actor, string $name): Organization
    {
        $name = trim($name);
        $this->guard($actor, null, 'organization.created', function () use ($actor, $name): void {
            if (! $actor->isActive() || ! $actor->hasPermission('create-organization')) {
                throw new AccessDenied('Dafür fehlt das Recht «Organisation gründen».');
            }
            if ($this->membershipOf($actor) !== null) {
                throw new AccessDenied('Ein Konto gehört höchstens einer Organisation an.');
            }
            $blocked = $this->foundingBlockedReason($actor);
            if ($blocked !== null) {
                throw new AccessDenied($blocked);
            }
            $this->requireFreeName($name);
        }, [], false);

        $organization = DB::transaction(function () use ($actor, $name): Organization {
            $organization = Organization::query()->create(['name' => $name, 'created_by_id' => $actor->id]);
            $member = $organization->members()->create(['user_id' => $actor->id, 'role' => OrganizationMember::ADMIN, 'status' => 'active']);
            $this->grantRole($member);

            return $organization;
        });
        // erst nach dem Anlegen: Kennung statt Name (P9 Auflage 49)
        Audit::log($actor, null, 'organization.created', ['organization_id' => $organization->id]);

        return $organization;
    }

    /**
     * Grund, warum das Konto keine Organisation gründen kann (RO14 SG2), sonst null: höchstens eine selbst gegründete
     * Organisation je Konto; nach dem Löschen einer selbst gegründeten Organisation gilt die Sperrfrist
     * «organizations.refound_days» (ab dem Löschen). Die Frist steht am Konto (`organization_founding_blocked_until`,
     * P9 Auflage 50) und geht mit ihm, nicht im Papierkorb.
     */
    public function foundingBlockedReason(User $user): ?string
    {
        if (IdentRoles::linked($user)) {
            return 'Ihr Konto ist mit EduKSX-Ident verknüpft. Ihre Organisation legt dort die Verwaltung an.';
        }
        if (Organization::query()->where('created_by_id', $user->id)->exists()) {
            return 'Ein Konto gründet höchstens eine Organisation.';
        }
        $until = User::query()->whereKey($user->id)->value('organization_founding_blocked_until');
        if ($until !== null) {
            $until = CarbonImmutable::parse((string) $until);
            if ($until->isFuture()) {
                return 'Nach dem Löschen einer selbst gegründeten Organisation ist eine neue Gründung erst ab dem '.$until->format('d.m.Y').' möglich.';
            }
        }

        return null;
    }

    public function rename(User $actor, Organization $organization, string $name): void
    {
        $name = trim($name);
        $this->guard($actor, null, 'organization.renamed', function () use ($actor, $organization, $name): void {
            $this->requireAdmin($actor, $organization);
            if ($name !== $organization->name) {
                $this->requireFreeName($name);
            }
        }, ['organization_id' => $organization->id]);
        $organization->forceFill(['name' => $name])->save();
    }

    /**
     * Microsoft-Tenant der Organisation setzen oder lösen (X3, #284). Nur ein Tenant, mit dem der Organisations-Admin
     * selbst mit Microsoft verknüpft ist (Nachweis), nie der Tenant privater Konten; je Tenant eine Organisation.
     */
    public function setTenant(User $actor, Organization $organization, ?string $tenant): void
    {
        $tenant = $tenant !== null && trim($tenant) !== '' ? mb_strtolower(trim($tenant)) : null;
        $this->guard($actor, null, 'organization.tenant', function () use ($actor, $organization, $tenant): void {
            $this->requireAdmin($actor, $organization);
            if ($tenant === null) {
                return;
            }
            if ($tenant === UserIdentity::MICROSOFT_CONSUMER_TENANT || ! in_array($tenant, $this->tenantsOf($actor), true)) {
                throw new AccessDenied('Nur ein Tenant, mit dem Sie selbst über Microsoft angemeldet sind (Geschäfts- oder Schulkonto).');
            }
            if (Organization::query()->where('entra_tenant_id', $tenant)->whereKeyNot($organization->id)->exists()) {
                throw new AccessDenied('Dieser Tenant gehört schon zu einer anderen Organisation.');
            }
        }, ['organization_id' => $organization->id, 'tenant' => $tenant]);
        $organization->forceFill(['entra_tenant_id' => $tenant])->save();
    }

    /** Öffentliche Mail-Anbieter: nie als Domain einer Organisation (#462) */
    public const PUBLIC_DOMAINS = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'outlook.de', 'hotmail.com', 'hotmail.ch', 'hotmail.de', 'live.com',
        'live.de', 'msn.com', 'icloud.com', 'me.com', 'mac.com', 'yahoo.com', 'yahoo.de', 'yahoo.fr', 'gmx.ch', 'gmx.net',
        'gmx.de', 'gmx.at', 'web.de', 'bluewin.ch', 'sunrise.ch', 'hispeed.ch', 'swissonline.ch', 'bluemail.ch',
        'protonmail.com', 'proton.me', 'pm.me', 'tutanota.com', 'tuta.io', 'aol.com', 'mail.ch', 'hey.com', 'zoho.com',
    ];

    /** Domain einer Adresse in Kleinbuchstaben */
    public static function domainOf(string $email): string
    {
        return mb_strtolower(trim((string) substr((string) strrchr($email, '@'), 1)));
    }

    /**
     * Domain der Organisation setzen bzw. lösen (#462). Gilt als bestätigt, wenn der Org-Admin eine bestätigte Adresse
     * mit genau dieser Domain hat (Entscheid 15.11.2026); öffentliche Anbieter gesperrt; eine Domain je Organisation.
     * Jede Änderung der Domain schaltet den Vorschlag aus; die Organisations-Admins schalten ihn bewusst wieder ein.
     */
    public function setDomain(User $actor, Organization $organization, bool $set): void
    {
        $domain = $set ? self::domainOf($actor->email) : null;
        $this->guard($actor, null, 'organization.domain', function () use ($actor, $organization, $domain): void {
            $this->requireAdmin($actor, $organization);
            if ($domain === null) {
                return;
            }
            if ($actor->email_verified_at === null) {
                throw new AccessDenied('Zuerst die eigene E-Mail-Adresse bestätigen.');
            }
            if ($domain === '' || in_array($domain, self::PUBLIC_DOMAINS, true)) {
                throw new AccessDenied('Öffentliche Mail-Anbieter können nicht als Domain einer Organisation dienen.');
            }
            if (Organization::query()->where('email_domain', $domain)->whereKeyNot($organization->id)->exists()) {
                throw new AccessDenied('Diese Domain gehört schon zu einer anderen Organisation.');
            }
        }, ['organization_id' => $organization->id, 'domain' => $domain]);
        $changed = $domain !== $organization->email_domain;
        $organization->forceFill(['email_domain' => $domain, 'is_domain_auto_join' => false]
            + ($changed ? ['is_domain_suggestion' => false] : []))->save();
        if ($changed) {
            // offene Anfragen galten der bisherigen Domain
            OrganizationJoinRequest::query()->where('organization_id', $organization->id)->delete();
        }
    }

    /** Domain lösen durch die Administration (#462), z. B. bei zu Unrecht beanspruchter Domain. */
    public function clearDomainByAdmin(User $actor, Organization $organization): void
    {
        Audit::log($actor, null, 'organization.domain_cleared', ['organization_id' => $organization->id, 'domain' => $organization->email_domain]);
        $organization->forceFill(['email_domain' => null, 'is_domain_auto_join' => false, 'is_domain_suggestion' => false])->save();
        OrganizationJoinRequest::query()->where('organization_id', $organization->id)->delete();
    }

    /**
     * Vorschlag über die Domain ein- bzw. ausschalten (P9 Auflage 43, Variante «Opt-in, Admin bestätigt»): Nur
     * Organisations-Admins; eingeschaltet sehen Konten mit einer bestätigten Adresse der Domain die Organisation als
     * Vorschlag und fragen den Beitritt an. Ausschalten verwirft die offenen Anfragen.
     */
    public function setDomainSuggestion(User $actor, Organization $organization, bool $on): void
    {
        $this->guard($actor, null, 'organization.domain_suggestion', function () use ($actor, $organization, $on): void {
            $this->requireAdmin($actor, $organization);
            if ($on && $organization->email_domain === null) {
                throw new AccessDenied('Zuerst eine Domain hinterlegen.');
            }
        }, ['organization_id' => $organization->id, 'an' => $on]);
        $organization->forceFill(['is_domain_suggestion' => $on, 'is_domain_auto_join' => false])->save();
        if (! $on) {
            OrganizationJoinRequest::query()->where('organization_id', $organization->id)->delete();
        }
    }

    /**
     * Vorschlag (RO14 SG5, P9 Auflage 43): Organisation mit der Domain der bestätigten Adresse, wenn ihre
     * Organisations-Admins den Vorschlag eingeschaltet haben, solange das Konto aktiv ist und keiner Organisation
     * angehört. Öffentliche Mail-Anbieter und gesperrte Organisationen nie.
     */
    public function domainSuggestion(User $user): ?Organization
    {
        if (! $user->isActive() || $user->email_verified_at === null || $this->membershipOf($user) !== null) {
            return null;
        }
        $domain = self::domainOf($user->email);
        if ($domain === '' || in_array($domain, self::PUBLIC_DOMAINS, true)) {
            return null;
        }

        return Organization::query()->where('email_domain', $domain)->where('is_domain_suggestion', true)->whereNull('locked_at')->first();
    }

    /** Offene, nicht verfallene Beitrittsanfrage des Kontos (P9 Auflage 43). */
    public function joinRequestOf(User $user): ?OrganizationJoinRequest
    {
        return OrganizationJoinRequest::query()->where('user_id', $user->id)
            ->where('created_at', '>', now()->subDays(OrganizationJoinRequest::DAYS))->first();
    }

    /**
     * Dem Vorschlag folgen (RO14 SG5, P9 Auflage 43): Die Person fragt den Beitritt an; Mitglied wird sie erst, wenn
     * ein Organisations-Admin bestätigt. Die Organisations-Admins erhalten eine Mail mit dem Namen der Person.
     */
    public function joinBySuggestion(User $user, Organization $organization): OrganizationJoinRequest
    {
        $this->guard($user, $user, 'organization.join_requested', function () use ($user, $organization): void {
            if ($organization->isLocked()) {
                throw new AccessDenied('Diese Organisation ist gesperrt.');
            }
            if ($this->membershipOf($user) !== null) {
                throw new AccessDenied('Zuerst die bisherige Organisation verlassen.');
            }
            if ($this->domainSuggestion($user)?->id !== $organization->id) {
                throw new AccessDenied('Diese Organisation ist für Ihr Konto nicht vorgeschlagen.');
            }
            if ($this->joinRequestOf($user) !== null) {
                throw new AccessDenied('Ihre Anfrage ist schon gestellt; ein Organisations-Admin entscheidet.');
            }
        }, ['organization_id' => $organization->id]);
        // verfallene Anfrage des Kontos zuerst entfernen (höchstens eine je Konto)
        OrganizationJoinRequest::query()->where('user_id', $user->id)->delete();
        $request = OrganizationJoinRequest::query()->create(['organization_id' => $organization->id, 'user_id' => $user->id]);
        $this->notifyAdminsOfJoinRequest($organization, $user);

        return $request;
    }

    /**
     * Offene Beitrittsanfragen an die Organisation, älteste zuerst; verfallene werden dabei gelöscht.
     *
     * @return list<OrganizationJoinRequest>
     */
    public function pendingJoinRequests(Organization $organization): array
    {
        OrganizationJoinRequest::purgeExpired();

        return array_values(OrganizationJoinRequest::query()->where('organization_id', $organization->id)
            ->with('user')->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /**
     * Beitrittsanfrage bestätigen (→ aktives Mitglied) oder ablehnen (P9 Auflage 43). Nur aktive Organisations-Admins
     * dieser Organisation mit zweitem Faktor; im Protokoll nur Kennungen. Die Anfrage entfällt in beiden Fällen.
     */
    public function decideJoinRequest(User $actor, OrganizationJoinRequest $request, bool $confirm): void
    {
        $organization = $request->organization;
        $user = $request->user;
        $this->guard($actor, $user, $confirm ? 'organization.join_confirmed' : 'organization.join_rejected', function () use ($actor, $request, $organization, $user, $confirm): void {
            $this->requireAdmin($actor, $organization);
            if (! $request->isValid()) {
                throw new AccessDenied('Die Anfrage ist verfallen.');
            }
            if ($confirm && (! $user->isActive() || $this->membershipOf($user) !== null)) {
                throw new AccessDenied('Das Konto kann nicht mehr beitreten (nicht aktiv oder schon in einer Organisation).');
            }
        }, ['organization_id' => $organization->id]);
        DB::transaction(function () use ($request, $user, $confirm): void {
            if ($confirm) {
                OrganizationMember::query()->forceCreate([
                    'organization_id' => $request->organization_id, 'user_id' => $user->id,
                    'role' => OrganizationMember::MEMBER, 'status' => 'active', 'joined_via' => 'domain',
                ]);
            }
            $request->delete();
        });
    }

    /** Mail an die aktiven Organisations-Admins: neue Beitrittsanfrage, mit dem Namen der Person. */
    private function notifyAdminsOfJoinRequest(Organization $organization, User $user): void
    {
        if (! MailConnections::configured()) {
            return;
        }
        foreach ($this->activeAdmins($organization) as $admin) {
            try {
                Mail::to($admin->email)->send(new JoinRequested($organization->name, $user->name, OrganizationJoinRequest::DAYS));
            } catch (Throwable $e) {
                Log::warning('Mail «Beitrittsanfrage» fehlgeschlagen', ['exception' => $e::class]);
            }
        }
    }

    /** @return list<User> aktive Konten der aktiven Organisations-Admins */
    private function activeAdmins(Organization $organization): array
    {
        return array_values($organization->members()->effectiveAdmins()->with('user')->get()
            ->map(fn (OrganizationMember $m): User => $m->user)->filter(fn (User $u): bool => $u->isActive())->all());
    }

    /**
     * Hinweis nach der Anmeldung (#462): «Ihre Beitrittsanfrage bei … wurde bestätigt» – einmal je Mitgliedschaft über
     * die Domain.
     */
    public function pendingDomainNotice(User $user): ?string
    {
        $member = OrganizationMember::query()->where('user_id', $user->id)->where('joined_via', 'domain')->whereNull('notice_shown_at')->with('organization')->first();
        if ($member === null) {
            return null;
        }
        $member->forceFill(['notice_shown_at' => now()])->save();

        return $member->organization->name;
    }

    /**
     * Microsoft-Tenants der verknüpften Identitäten (ohne private Konten).
     *
     * @return list<string>
     */
    public function tenantsOf(User $user): array
    {
        return array_values(array_unique(array_map('strval', $user->identities()->where('provider', 'microsoft')->whereNotNull('entra_tenant_id')
            ->where('entra_tenant_id', '!=', UserIdentity::MICROSOFT_CONSUMER_TENANT)->pluck('entra_tenant_id')->all())));
    }

    /**
     * Bei der Microsoft-Anmeldung (X3, #284): Gehört der Tenant zu einer Organisation und ist das Konto in keiner,
     * entsteht eine Einladung – die Person entscheidet selbst (keine automatische Mitgliedschaft, keine Rechte).
     */
    public function inviteByTenant(User $user, ?string $tenant): void
    {
        if ($tenant === null || $tenant === UserIdentity::MICROSOFT_CONSUMER_TENANT || $this->membershipOf($user) !== null) {
            return;
        }
        $organization = Organization::query()->where('entra_tenant_id', mb_strtolower($tenant))->first();
        if ($organization === null || $organization->isLocked()) {
            return;
        }
        $invitation = OrganizationInvitation::query()->firstOrNew(['organization_id' => $organization->id, 'email' => mb_strtolower($user->email)]);
        if (! $invitation->exists || $invitation->expires_at->isPast()) {
            $invitation->forceFill(['invited_by_id' => null, 'expires_at' => now()->addDays(OrganizationInvitation::DAYS)])->save();
            Audit::log(null, $user, 'organization.invited_by_tenant', ['organization_id' => $organization->id]);
        }
    }

    /** Organisation mit Darstellung, Einladungen und Servicekonten löschen; Konten bleiben bestehen. */
    public function delete(User $actor, Organization $organization): void
    {
        $this->guard($actor, null, 'organization.deleted', function () use ($actor, $organization): void {
            $this->requireAdmin($actor, $organization);
            if (IdentOrganizations::leads($organization)) {
                throw new AccessDenied('Diese Organisation führt EduKSX-Ident. Löschen kann sie nur die Schule dort.');
            }
        }, ['organization_id' => $organization->id]);
        $this->dissolve($organization);
    }

    /**
     * Einladen: Adressen getrennt mit «;», «,», Leerzeichen oder Zeilenumbruch. Bestehende Einladungen werden
     * verlängert; Mitglieder dieser Organisation übersprungen.
     *
     * Höchstens OrganizationInvitation::MAX_OPEN offene Einladungen je Organisation (RO14 SG4); weitere Adressen kommen
     * unter «begrenzt» zurück, ohne Einladung. Verlängern einer offenen Einladung zählt nicht neu.
     *
     * @return array{eingeladen: list<string>, uebersprungen: list<string>, ungueltig: list<string>, begrenzt: list<string>}
     */
    public function invite(User $actor, Organization $organization, string $addresses): array
    {
        $this->guard($actor, null, 'organization.invited', fn () => $this->requireAdmin($actor, $organization), ['organization_id' => $organization->id]);

        $result = ['eingeladen' => [], 'uebersprungen' => [], 'ungueltig' => [], 'begrenzt' => []];
        $open = $organization->invitations()->where('expires_at', '>', now())->count();
        $parts = preg_split('/[\s;,]+/', $addresses) ?: [];
        foreach (array_unique(array_map(fn (string $a): string => mb_strtolower(trim($a)), $parts)) as $email) {
            if ($email === '') {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
                $result['ungueltig'][] = $email;

                continue;
            }
            $isMember = OrganizationMember::query()->where('organization_id', $organization->id)
                ->whereIn('user_id', User::query()->whereRaw('lower(email) = ?', [$email])->select('id'))->exists();
            if ($isMember) {
                $result['uebersprungen'][] = $email;

                continue;
            }
            $renewal = $organization->invitations()->where('email', $email)->where('expires_at', '>', now())->exists();
            if (! $renewal && $open >= OrganizationInvitation::MAX_OPEN) {
                $result['begrenzt'][] = $email;

                continue;
            }
            $expires = now()->addDays(OrganizationInvitation::DAYS);
            OrganizationInvitation::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'email' => $email],
                ['invited_by_id' => $actor->id, 'expires_at' => $expires],
            );
            if (! $renewal) {
                $open++;
            }
            if (MailConnections::configured()) {
                Mail::to($email)->send(new OrganizationInvitationMail($organization->name, $actor->name, $expires->format('d.m.Y'), $organization->isVerified()));
            }
            $result['eingeladen'][] = $email;
        }
        Audit::log($actor, null, 'organization.invitations', ['organization_id' => $organization->id, 'count' => count($result['eingeladen'])]);
        if ($result['begrenzt'] !== []) {
            // Grenze überschritten (GK9-Muster): nur Kennung und Anzahl, keine Adressen
            Audit::log($actor, null, 'organization.invitations', ['organization_id' => $organization->id, 'reason' => 'Grenze offener Einladungen', 'count' => count($result['begrenzt'])], 'denied');
        }

        return $result;
    }

    public function revokeInvitation(User $actor, OrganizationInvitation $invitation): void
    {
        $organization = $invitation->organization;
        $this->guard($actor, null, 'organization.invitation_revoked', fn () => $this->requireAdmin($actor, $organization), ['organization_id' => $organization->id]);
        $invitation->delete();
    }

    /**
     * Bei der Anmeldung: abgelaufene Einladungen löschen; gibt die Namen der Organisationen zurück, deren Einladung
     * das Konto annehmen kann (nur ohne Mitgliedschaft). Beitreten erst nach Bestätigung unter «Meine Organisation».
     *
     * @return list<string>
     */
    public function pendingInvitationNames(User $user): array
    {
        OrganizationInvitation::query()->where('expires_at', '<=', now())->delete();
        if (! $user->isActive() || $this->membershipOf($user) !== null) {
            return [];
        }

        return array_map(fn (OrganizationInvitation $i): string => $i->organization->name, $this->invitationsFor($user));
    }

    /**
     * Gültige Einladungen an die Adresse des Kontos, älteste zuerst.
     *
     * @return list<OrganizationInvitation>
     */
    public function invitationsFor(User $user): array
    {
        return array_values(OrganizationInvitation::query()->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])
            ->where('expires_at', '>', now())->with('organization')->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /** Einladung ausdrücklich annehmen (nur ohne andere Mitgliedschaft). */
    public function accept(User $user, OrganizationInvitation $invitation): void
    {
        $this->guard($user, $user, 'organization.joined', function () use ($user, $invitation): void {
            $this->requireOwnInvitation($user, $invitation);
            if ($invitation->organization->isLocked()) {
                throw new AccessDenied('Diese Organisation ist gesperrt.');
            }
            if ($this->membershipOf($user) !== null) {
                throw new AccessDenied('Zuerst die bisherige Organisation verlassen.');
            }
        }, ['organization_id' => $invitation->organization_id]);
        DB::transaction(function () use ($user, $invitation): void {
            OrganizationMember::query()->create([
                'organization_id' => $invitation->organization_id, 'user_id' => $user->id,
                'role' => OrganizationMember::MEMBER, 'status' => 'active', 'joined_via' => 'invitation',
            ]);
            $invitation->delete();
        });
    }

    /**
     * Offene Einladungen nachträglich bereinigen (#461), beim Laden der Organisation: Ist die eingeladene Person schon
     * Mitglied dieser Organisation, entfällt die Einladung. Aufgenommen wird niemand automatisch, auch nicht nach einer
     * Registrierung mit der eingeladenen Adresse: Die Person nimmt die Einladung unter «Meine Organisation» selbst an
     * (P9 Auflage 44, Variante «selbst annehmen»). Liefert die Anzahl entfernter Einladungen.
     */
    public function settleInvitations(Organization $organization): int
    {
        $removed = 0;
        $open = $organization->invitations()->where('expires_at', '>', now())->get();
        foreach ($open as $invitation) {
            $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($invitation->email)])->first();
            if ($user !== null && $this->membershipOf($user)?->organization_id === $organization->id) {
                $invitation->delete();   // schon Mitglied: Einladung erledigt
                $removed++;
            }
        }

        return $removed;
    }

    public function decline(User $user, OrganizationInvitation $invitation): void
    {
        $this->guard($user, $user, 'organization.declined', fn () => $this->requireOwnInvitation($user, $invitation), ['organization_id' => $invitation->organization_id]);
        $invitation->delete();
    }

    public function setBlocked(User $actor, OrganizationMember $member, bool $blocked): void
    {
        $this->guard($actor, $member->user, $blocked ? 'organization.member_blocked' : 'organization.member_unblocked', function () use ($actor, $member, $blocked): void {
            $this->requireAdmin($actor, $member->organization);
            $this->requireNotSelf($actor, $member);
            if ($blocked && $member->isAdmin() && ! $this->otherAdminRemains($member)) {
                throw new AccessDenied('Der letzte Organisations-Admin kann nicht gesperrt werden.');
            }
        }, ['organization_id' => $member->organization_id]);

        $member->forceFill(['status' => $blocked ? 'blocked' : 'active'])->save();
        // Gesperrte Organisations-Admins verlieren die Verwaltung und damit die globale Rolle
        if ($member->isAdmin()) {
            $blocked ? $this->revokeRole($member) : $this->grantRole($member);
        }
    }

    /**
     * Zweiten Faktor eines Mitglieds löschen (#404), z. B. nach Verlust des Handys. Nur einfache Mitglieder: andere
     * Organisations-Admins und Konten, die den zweiten Faktor für eigene Rechte brauchen (ab Moderator), nur über die
     * Administration (Entscheid 15.11.2026). Sitzungen enden, das Konto erhält eine Mail.
     */
    public function resetTwoFactor(User $actor, OrganizationMember $member): void
    {
        $target = $member->user;
        $this->guard($actor, $target, 'mfa.reset', function () use ($actor, $member, $target): void {
            $this->requireAdmin($actor, $member->organization);
            $this->requireNotSelf($actor, $member);
            if ($member->isAdmin()) {
                throw new AccessDenied('Den zweiten Faktor von Organisations-Admins setzt die Administration zurück.');
            }
            // auch bis 7 Tage nach dem Ende erhöhter Rechte: Sonst genügte es, jemanden vorher zurückzustufen (#894)
            if ($target->countsAsPrivileged() || UserAccounts::wasPrivileged($target)) {
                throw new AccessDenied('Dieses Konto braucht den zweiten Faktor für weitere Rechte – zurücksetzen nur über die Administration.');
            }
            if (AccountManager::hasIdentLink($target)) {
                // Dabei endet auch die Verknüpfung (VK14); das kann nur die Administration (P47 Auflage 247)
                throw new AccessDenied('Den zweiten Faktor dieses Kontos setzt die Administration zurück.');
            }
            if (UserAccounts::selfResetFrom($target) !== null) {
                // sonst genügte nach «Passwort vergessen» der Zugriff auf das Postfach und eine Anfrage beim Organisations-Admin (Auflage 283)
                throw new AccessDenied('Das Passwort dieses Kontos wurde vor weniger als 7 Tagen über «Passwort vergessen» geändert. So lange setzt nur die Administration den zweiten Faktor zurück.');
            }
            if (! $target->hasTwoFactor()) {
                throw new AccessDenied('Für dieses Konto ist kein zweiter Faktor eingerichtet.');
            }
        }, ['organization_id' => $member->organization_id, 'durch' => 'Organisations-Admin']);

        app(TwoFactor::class)->reset($target);
        app(AccountManager::class)->endSessions($target);
        if (MailConnections::configured()) {
            Mail::to($target->email)->send(new TwoFactorRemoved('durch einen Organisations-Admin von «'.$member->organization->name.'»'));
        }
    }

    /** Mitglied aus der Organisation entfernen; das Konto bleibt bestehen. */
    public function remove(User $actor, OrganizationMember $member): void
    {
        $this->guard($actor, $member->user, 'organization.member_removed', function () use ($actor, $member): void {
            $this->requireAdmin($actor, $member->organization);
            $this->requireNotSelf($actor, $member);
            if ($member->isAdmin() && ! $this->otherAdminRemains($member)) {
                throw new AccessDenied('Der letzte Organisations-Admin kann nicht entfernt werden.');
            }
        }, ['organization_id' => $member->organization_id]);
        $this->drop($member);
    }

    /** Organisations-Admin ernennen oder entziehen (auch sich selbst, wenn ein anderer Admin bleibt). */
    public function setAdmin(User $actor, OrganizationMember $member, bool $admin): void
    {
        $this->guard($actor, $member->user, $admin ? 'organization.admin_granted' : 'organization.admin_revoked', function () use ($actor, $member, $admin): void {
            $this->requireAdmin($actor, $member->organization);
            if ($admin && IdentOrganizations::leads($member->organization)) {
                throw new AccessDenied('Diese Organisation führt EduKSX-Ident. Organisations-Admins ernennt die Schule dort.');   // MX9
            }
            if ($admin && IdentRoles::linked($member->user)) {
                throw new AccessDenied('Dieses Konto ist mit EduKSX-Ident verknüpft und kann hier nicht Organisations-Admin werden.');
            }
            if ($admin && ! $member->isActive()) {
                throw new AccessDenied('Gesperrte Mitglieder können nicht Organisations-Admin werden.');
            }
            if (! $admin && $member->isAdmin() && ! $this->otherAdminRemains($member)) {
                throw new AccessDenied('Es braucht mindestens einen Organisations-Admin.');
            }
        }, ['organization_id' => $member->organization_id]);

        if ($admin === $member->isAdmin() && ! $member->isDormantAdmin()) {
            return;
        }
        $member->forceFill(['role' => $admin ? OrganizationMember::ADMIN : OrganizationMember::MEMBER, 'admin_dormant_at' => null])->save();
        $admin ? $this->grantRole($member) : $this->revokeRole($member);
    }

    /**
     * EduKSX-Ident meldet die Organisation als gelöscht: Bleibt niemand mit eigener Mitgliedschaft, kommt sie in den
     * Papierkorb; sonst besteht sie ohne Zuordnung weiter. Sitzungen für sie verlieren im Core das Token und
     * damit alle Rollen.
     */
    public function removeIdent(string $identId): void
    {
        $organization = Organization::query()->where('platform_id', strtolower($identId))->first();
        if ($organization === null) {
            return;
        }
        DB::transaction(function () use ($organization): void {
            $organization->forceFill(['platform_id' => null])->save();
            if (! $organization->members()->exists()) {
                Audit::log(null, null, 'organization.deleted', ['organization_id' => $organization->id], 'ok', IdentLogin::LABEL);
                $this->dissolve($organization);
            }
        });
    }

    /** Selbst austreten; der letzte Organisations-Admin nur, wenn kein anderes Mitglied bleibt (dann löschen). */
    public function leave(User $user): void
    {
        $member = $this->membershipOf($user);
        if ($member === null) {
            return;
        }
        $this->guard($user, $user, 'organization.left', function () use ($member): void {
            if (! $member->exists) {
                throw new AccessDenied('Die Zugehörigkeit kommt von EduKSX-Ident. Beenden kann sie Ihre Schule.');
            }
            if ($member->isAdmin() && ! $this->otherAdminRemains($member)) {
                $others = OrganizationMember::query()->where('organization_id', $member->organization_id)->whereKeyNot($member->id)->exists();
                throw new AccessDenied($others
                    ? 'Zuerst ein anderes Mitglied zum Organisations-Admin ernennen.'
                    : 'Als einziges Mitglied die Organisation löschen statt austreten.');
            }
        }, ['organization_id' => $member->organization_id]);
        if ($this->leavingDissolves($member)) {
            Audit::log($user, null, 'organization.deleted', ['organization_id' => $member->organization_id]);
            $this->dissolve($member->organization);

            return;
        }
        $this->drop($member);
    }

    /** Ein ruhender Organisations-Admin ohne weitere Mitglieder nimmt die Organisation mit: Niemand könnte sie mehr löschen (#186). */
    public function leavingDissolves(OrganizationMember $member): bool
    {
        return $member->isDormantAdmin() && ! IdentOrganizations::leads($member->organization) && ! OrganizationMember::query()->where('organization_id', $member->organization_id)->whereKeyNot($member->id)->exists();
    }

    /**
     * Darstellung eines Begriffs für die Organisation setzen; leere Werte entfernen die Anpassung.
     *
     * @param  array<string, string|list<string>|null>  $values
     */
    public function setDisplay(User $actor, Organization $organization, Term $term, array $values): ?OrganizationTermOverride
    {
        $this->guard($actor, null, 'organization.display', fn () => $this->requireAdmin($actor, $organization), ['organization_id' => $organization->id, 'term' => $term->slug]);

        $override = OrganizationTermOverride::query()->where('organization_id', $organization->id)->where('term_id', $term->id)->first()
            ?? new OrganizationTermOverride;
        $override->organization_id = $organization->id;
        $override->term_id = $term->id;
        $override->updated_by_id = $actor->id;
        $override->fill($values);
        if ($override->isEmpty()) {
            if ($override->exists) {
                $override->delete();
            }

            return null;
        }
        $override->save();

        return $override;
    }

    /**
     * Kontolöschung (jeder Weg): Ist das Konto der letzte Organisations-Admin, übernimmt das am längsten aktive
     * Mitglied; ohne weitere Mitglieder wird die Organisation gelöscht.
     */
    public static function forget(User $user): void
    {
        // Angabe, wer gegründet hat, anonymisieren (RO14 SG7), auch im Papierkorb
        Organization::withTrashed()->where('created_by_id', $user->id)->update(['created_by_id' => null]);
        // offene Beitrittsanfrage geht mit dem Konto (P9 Auflage 43)
        OrganizationJoinRequest::query()->where('user_id', $user->id)->delete();
        $member = OrganizationMember::query()->where('user_id', $user->id)->with('organization')->first();
        if ($member === null) {
            return;
        }
        $service = app(self::class);
        if ($service->leavingDissolves($member)) {
            $service->dissolve($member->organization);

            return;
        }
        if ($member->isAdmin() && ! $service->otherAdminRemains($member)) {
            $others = OrganizationMember::query()->where('organization_id', $member->organization_id)->whereKeyNot($member->id)->with('user')
                ->orderByRaw("case when status = 'active' then 0 else 1 end")->orderBy('created_at')->orderBy('id')->get();
            // ein mit Ident verknüpftes Konto oder ein ruhender Organisations-Admin rückt nicht nach (#186, MX6)
            $successor = $others->first(fn (OrganizationMember $m): bool => ! $m->isDormantAdmin() && ! IdentRoles::linked($m->user));
            if ($successor === null && ($others->isNotEmpty() || IdentOrganizations::leads($member->organization))) {
                $member->delete();   // die Systemseite nennt Organisationen ohne wirksamen Admin

                return;
            }
            if ($successor === null) {
                $service->dissolve($member->organization);

                return;
            }
            $successor->forceFill(['role' => OrganizationMember::ADMIN, 'status' => 'active'])->save();
            $service->grantRole($successor);
            Audit::log(null, $successor->user, 'organization.admin_granted', ['organization_id' => $member->organization_id, 'reason' => 'Kontolöschung'], 'ok', self::LABEL);
        }
        $member->delete();
    }

    /**
     * Vorschlag eines Mitglieds bestätigen (→ Moderation) oder mit Begründung ablehnen.
     */
    public function decideProposal(User $actor, Proposal $proposal, bool $confirm, ?string $reason = null): void
    {
        $organization = $proposal->organization;
        $this->guard($actor, null, $confirm ? 'organization.proposal_confirmed' : 'organization.proposal_rejected', function () use ($actor, $organization): void {
            if ($organization === null) {
                throw new AccessDenied('Dieser Vorschlag gehört zu keiner Organisation.');
            }
            $this->requireAdmin($actor, $organization);
        }, ['organization_id' => $organization?->id, 'proposal' => $proposal->id]);
        app(ProposalService::class)->decideForOrganization($proposal, $actor, $confirm, $reason);
    }

    /**
     * Persönliche Darstellungen der aktiven Mitglieder, die auf die Freigabe warten.
     *
     * @return list<TermUserOverride>
     */
    public function pendingPersonal(Organization $organization): array
    {
        $members = OrganizationMember::query()->where('organization_id', $organization->id)->where('status', 'active')->select('user_id');

        return array_values(TermUserOverride::query()->whereIn('user_id', $members)
            ->where(fn ($q) => $q->whereNull('approved_organization_id')->orWhere('approved_organization_id', '!=', $organization->id))
            ->with(['user', 'term'])->orderBy('updated_at')->get()->all());
    }

    /** Persönliche Darstellung eines Mitglieds freigeben oder ablehnen (ablehnen löscht sie). */
    public function decidePersonal(User $actor, TermUserOverride $override, bool $approve): void
    {
        $member = $this->membershipOf($override->user);
        $organization = $member?->organization;
        $this->guard($actor, $override->user, $approve ? 'organization.personal_approved' : 'organization.personal_rejected', function () use ($actor, $member, $organization): void {
            if ($member === null || $organization === null || ! $member->isActive()) {
                throw new AccessDenied('Die Person ist kein aktives Mitglied einer Organisation.');
            }
            $this->requireAdmin($actor, $organization);
        }, ['organization_id' => $organization?->id, 'term' => $override->term->slug]);

        if (! $approve) {
            $override->delete();

            return;
        }
        $override->forceFill(['approved_organization_id' => $organization?->id, 'approved_by_id' => $actor->id, 'approved_at' => now()])->save();
    }

    // ---------- Rechteverwaltung der Plattform (RO14 SG6) ----------

    /**
     * Organisation melden (RO14 SG6), z. B. wenn sie eine Schule oder Behörde vortäuscht. Nur eine Organisation, die das
     * Konto sieht (eigene, Vorschlag oder offene Einladung). Im Protokoll Kennung und Grund-Schlüssel; die handelnde
     * Person bleibt als Akteur im Protokoll der Plattform (P9 Auflage 46, Variante «Nur die Plattform»), die
     * Organisation erfährt nie, wer gemeldet hat (nicht in ihrem Verlauf). Die Mail an die Rechteverwaltung nennt die
     * meldende Person nicht und geht höchstens einmal je Organisation und Tag.
     */
    public function report(User $user, Organization $organization, string $reason): void
    {
        $this->guard($user, null, 'organization.reported', function () use ($user, $organization, $reason): void {
            if (! $user->isActive()) {
                throw new AccessDenied('Melden können nur aktive Konten.');
            }
            if (! array_key_exists($reason, self::REPORT_REASONS)) {
                throw new AccessDenied('Bitte einen Grund auswählen.');
            }
            if (! $this->canSee($user, $organization)) {
                throw new AccessDenied('Diese Organisation ist für Ihr Konto nicht sichtbar.');
            }
        }, ['organization_id' => $organization->id, 'grund' => array_key_exists($reason, self::REPORT_REASONS) ? $reason : 'ungueltig']);
        $this->notifyPlatform($user, $organization, $reason);
    }

    /** Umbenennen durch die Rechteverwaltung der Plattform (Recht «manage-users», zweiter Faktor). */
    public function renameByPlatform(User $actor, Organization $organization, string $name): void
    {
        $name = trim($name);
        $this->guard($actor, null, 'organization.renamed_by_platform', function () use ($actor, $organization, $name): void {
            $this->requirePlatform($actor);
            if ($name !== $organization->name) {
                $this->requireFreeName($name);
            }
        }, ['organization_id' => $organization->id]);
        if ($name === $organization->name) {
            return;
        }
        PlatformChange::run($actor, fn () => $organization->forceFill(['name' => $name])->save());
        $this->notifyAdminsOfPlatformChange($organization, 'renamed');
    }

    /**
     * Sperren bzw. entsperren durch die Rechteverwaltung der Plattform (Recht «manage-users», zweiter Faktor). Die
     * Organisations-Admins erhalten eine Mail (P9 Auflage 47).
     */
    public function lockByPlatform(User $actor, Organization $organization, bool $lock): void
    {
        $this->guard($actor, null, $lock ? 'organization.locked' : 'organization.unlocked', fn () => $this->requirePlatform($actor), ['organization_id' => $organization->id]);
        if ($lock === $organization->isLocked()) {
            return;
        }
        PlatformChange::run($actor, fn () => $organization->forceFill(['locked_at' => $lock ? now() : null])->save());
        $this->notifyAdminsOfPlatformChange($organization, $lock ? 'locked' : 'unlocked');
    }

    /** Als verifiziert markieren durch die Rechteverwaltung der Plattform (Recht «manage-users», zweiter Faktor). */
    public function verify(User $actor, Organization $organization): void
    {
        $this->guard($actor, null, 'organization.verified', function () use ($actor, $organization): void {
            $this->requirePlatform($actor);
            if ($organization->isVerified()) {
                throw new AccessDenied('Die Organisation ist schon verifiziert.');
            }
        }, ['organization_id' => $organization->id]);
        PlatformChange::run($actor, fn () => $organization->forceFill(['verified_at' => now()])->save());
    }

    /**
     * Warum die Plattform für diese Organisation keinen Organisations-Admin ernennen kann (#821), sonst null. Nur, wenn niemand sie
     * wirksam verwaltet: Die Plattform mischt sich nicht in eine Organisation ein, die sich selbst verwaltet.
     */
    public function appointingBlockedReason(Organization $organization): ?string
    {
        return match (true) {
            IdentOrganizations::leads($organization) => 'Diese Organisation führt EduKSX-Ident. Organisations-Admins ernennt die Schule dort.',   // MX9
            $this->activeAdmins($organization) !== [] => 'Die Organisation hat einen wirksamen Organisations-Admin. Weitere ernennt dieser selbst.',
            default => null,
        };
    }

    /** Kommt das Mitglied als neuer Organisations-Admin in Frage (#821)? Nie ein verknüpftes, gesperrtes oder eingeschränktes Konto. */
    public function appointable(OrganizationMember $member): bool
    {
        return $member->isActive() && ! $member->isDormantAdmin() && $member->user->maySignIn()
            && ! $member->user->is_processing_restricted && ! IdentRoles::linked($member->user);
    }

    /**
     * Die Rechteverwaltung der Plattform ernennt ein Mitglied zum Organisations-Admin, wenn die Organisation keinen wirksamen hat (#821,
     * Auflage 148). Nie sich selbst. Die ernannte Person erhält eine Mail; der Eintrag steht im Sicherheitsprotokoll.
     */
    public function appointAdminByPlatform(User $actor, Organization $organization, OrganizationMember $member): void
    {
        $details = ['organization_id' => $organization->id, 'durch' => 'Plattform'];
        // Prüfen und Ändern unter einer Sperre: Von zwei gleichzeitigen Ernennungen gilt nur eine. Die Abweisung steht ausserhalb im Protokoll
        $this->guard($actor, $member->user, 'organization.admin_granted', fn () => DB::transaction(function () use ($actor, $organization, $member, $details): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
            $this->requirePlatform($actor);
            if ($member->organization_id !== $organization->id) {
                throw new AccessDenied('Dieses Konto ist kein Mitglied der Organisation.');
            }
            if ($member->user_id === $actor->id) {
                throw new AccessDenied('Sich selbst kann niemand ernennen. Das macht eine andere Person der Rechteverwaltung.');
            }
            $blocked = $this->appointingBlockedReason($organization);
            if ($blocked !== null) {
                throw new AccessDenied($blocked);
            }
            if (! $this->appointable($member)) {
                throw new AccessDenied('Dieses Mitglied kann nicht Organisations-Admin werden (gesperrt, eingeschränkt oder mit EduKSX-Ident verknüpft).');
            }
            PlatformChange::run($actor, function () use ($member): void {
                $member->forceFill(['role' => OrganizationMember::ADMIN])->save();
                $this->grantRole($member);
            });
            Audit::log($actor, $member->user, 'organization.admin_granted', $details);
        }), $details, false);
        $this->notifyAdminsOfPlatformChange($organization, 'admin_appointed');
    }

    /** Mail an die Organisations-Admins: Art der Änderung durch die Plattform, ohne handelnde Person (P9 Auflage 47). */
    private function notifyAdminsOfPlatformChange(Organization $organization, string $change): void
    {
        if (! MailConnections::configured()) {
            return;
        }
        foreach ($this->activeAdmins($organization) as $admin) {
            try {
                Mail::to($admin->email)->send(new OrganizationChangedByPlatform($organization->name, $change));
            } catch (Throwable $e) {
                Log::warning('Mail «Organisation durch die Plattform geändert» fehlgeschlagen', ['exception' => $e::class]);
            }
        }
    }

    /** Sieht das Konto diese Organisation? Eigene Mitgliedschaft, Vorschlag oder gültige Einladung. */
    public function canSee(User $user, Organization $organization): bool
    {
        if ($this->membershipOf($user)?->organization_id === $organization->id || $this->domainSuggestion($user)?->id === $organization->id) {
            return true;
        }

        return $organization->invitations()->whereRaw('lower(email) = ?', [mb_strtolower($user->email)])->where('expires_at', '>', now())->exists();
    }

    /**
     * Mail an alle aktiven Konten mit «manage-users» (Muster RoleRequests), ohne die meldende Person zu nennen;
     * höchstens eine je Organisation und Tag (P9 Auflage 46), weitere Meldungen stehen nur im Protokoll.
     */
    private function notifyPlatform(User $reporter, Organization $organization, string $reason): void
    {
        if (! MailConnections::configured()) {
            return;
        }
        $key = 'org-report-mail:'.hash_hmac('sha256', $organization->id, (string) config('app.key'));
        if (! Cache::add($key, true, 86400)) {
            return;
        }
        $addresses = ManagerRecipients::accounts($reporter) ?: array_filter([ManagerRecipients::fallback('Organisation gemeldet')]);
        foreach ($addresses as $address) {
            try {
                Mail::to($address)->send(new OrganizationReported($organization->id, $organization->name, self::REPORT_REASONS[$reason]));
            } catch (Throwable $e) {
                Log::warning('Mail «Organisation gemeldet» fehlgeschlagen', ['exception' => $e::class]);
            }
        }
    }

    private function requirePlatform(User $actor): void
    {
        if (! $actor->isActive() || ! $actor->hasPermission('manage-users')) {
            throw new AccessDenied('Das darf nur die Rechteverwaltung der Plattform (Recht «Benutzer und Rollen verwalten»).');
        }
        if (! CoreAccess::hasFactor($actor)) {
            throw new AccessDenied('Dafür zuerst den zweiten Faktor einrichten.');
        }
    }

    // ---------- intern ----------

    private function drop(OrganizationMember $member): void
    {
        if ($member->isAdmin()) {
            $this->revokeRole($member);
        }
        // ohne Organisation gilt der normale Weg: offene Vorschläge direkt in die Moderation
        $this->forwardProposals($member->organization_id, $member->user_id, 'Nicht mehr Mitglied der Organisation');
        $member->delete();
    }

    /** EduKSX-Ident führt die Organisation ab jetzt: Offene Vorschläge gehen in die Moderation, hier bestätigt sie niemand mehr. */
    public function handOverToIdent(Organization $organization): void
    {
        $this->forwardProposals($organization->id, null, 'EduKSX-Ident führt die Organisation');
    }

    private function forwardProposals(string $organizationId, ?string $userId, string $reason): void
    {
        $ids = Proposal::query()->where('organization_id', $organizationId)->where('status', Proposal::ORG_REVIEW)
            ->when($userId !== null, fn ($q) => $q->where('author_id', $userId))->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();
        ProposalService::forwardFromOrganization($ids, $reason);
    }

    private function dissolve(Organization $organization): void
    {
        DB::transaction(function () use ($organization): void {
            foreach ($organization->members()->with('user')->get() as $member) {
                if ($member->isAdmin()) {
                    $this->revokeRole($member);
                }
            }
            $this->forwardProposals($organization->id, null, 'Organisation gelöscht');
            // Papierkorb (#286): Mitgliedschaften, Einladungen und Servicekonten enden sofort (Konten sind frei, Token
            // ungültig); Name und Darstellung der Organisation bleiben bis zur endgültigen Löschung wiederherstellbar.
            foreach ($organization->members()->get() as $member) {
                $member->delete();
            }
            foreach ($organization->invitations()->get() as $invitation) {
                $invitation->delete();
            }
            foreach (ServiceAccount::query()->where('organization_id', $organization->id)->get() as $account) {
                $account->delete();
            }
            OrganizationJoinRequest::query()->where('organization_id', $organization->id)->delete();
            // Sperrfrist für eine neue Gründung am Konto der gründenden Person (RO14 SG2, P9 Auflage 50)
            $days = Settings::int('organizations.refound_days');
            if ($organization->created_by_id !== null && $days > 0) {
                User::query()->whereKey($organization->created_by_id)->update(['organization_founding_blocked_until' => now()->addDays($days)]);
            }
            $organization->forceFill(['entra_tenant_id' => null])->save();
            $organization->delete();
        });
    }

    /**
     * Aus dem Papierkorb wiederherstellen (#286, nur Developer): mit Darstellung, ohne Mitglieder; wer gelöscht hat,
     * wird wieder Organisations-Admin, sofern er keiner anderen Organisation angehört.
     */
    public function restore(User $actor, Organization $organization): void
    {
        $this->guard($actor, null, 'organization.restored', function () use ($actor, $organization): void {
            if (! $actor->isDeveloper()) {
                throw new AccessDenied('Wiederherstellen dürfen nur Developer.');
            }
            if (Organization::query()->whereRaw('lower(name) = ?', [mb_strtolower($organization->name)])->exists()) {
                throw new AccessDenied('Eine andere Organisation trägt inzwischen diesen Namen.');
            }
        }, ['organization_id' => $organization->id]);
        DB::transaction(function () use ($organization): void {
            $by = $organization->deleted_by_id !== null ? User::query()->find($organization->deleted_by_id) : null;
            $organization->restoreFromTrash();
            if ($by !== null && $this->membershipOf($by) === null) {
                $member = OrganizationMember::query()->create([
                    'organization_id' => $organization->id, 'user_id' => $by->id, 'role' => MemberRole::Admin->value, 'status' => MemberStatus::Active->value,
                ]);
                if (IdentRoles::linked($by)) {
                    $member->forceFill(['admin_dormant_at' => now()])->save();
                }
                $this->grantRole($member);
            }
        });
    }

    /** Globale Rolle «Organisations-Admin» vergeben, falls das Konto sie noch nicht hat. */
    private function grantRole(OrganizationMember $member): void
    {
        $user = $member->user;
        // Rollenmodell aus Core (#682): Rechte der Organisation kommen aus Zuweisungen unter «Rechte»; die alte Rolle gibt
        // dann nichts mehr frei und wird weder vergeben noch entzogen. Die Mitgliedschaft wirkt über den Claim.
        if (CoreAccess::active() || in_array(Role::ORG_ADMIN, $user->roleKeys(), true)) {
            return;
        }
        $this->roles->assign(null, $user, Role::byKey(Role::ORG_ADMIN), self::LABEL);
        $member->forceFill(['is_role_granted' => true])->save();
    }

    /** Globale Rolle nur entziehen, wenn die Organisation sie vergeben hat. */
    private function revokeRole(OrganizationMember $member): void
    {
        if (! $member->is_role_granted || CoreAccess::active()) {
            return;
        }
        $this->roles->revoke(null, $member->user, Role::byKey(Role::ORG_ADMIN), self::LABEL);
        $member->forceFill(['is_role_granted' => false])->save();
    }

    private function otherAdminRemains(OrganizationMember $member): bool
    {
        return OrganizationMember::query()->effectiveAdmins()->where('organization_id', $member->organization_id)->whereKeyNot($member->id)->exists();
    }

    private function requireAdmin(User $actor, Organization $organization): void
    {
        if (! $actor->isActive() || ! $this->mayManage($actor, $organization)) {
            throw new AccessDenied('Das dürfen nur Organisations-Admins dieser Organisation.');
        }
        if ($organization->isLocked()) {
            throw new AccessDenied('Die Organisation ist durch die Plattform gesperrt; Verwaltung, Einladungen und Beitritte sind nicht möglich.');
        }
        if (! CoreAccess::hasFactor($actor)) {
            throw new AccessDenied('Für die Verwaltung der Organisation zuerst den zweiten Faktor einrichten.');
        }
        if (IdentRoles::session($actor)) {
            Gate::forUser($actor)->authorize(Manifest::ORGANIZATION_ABILITY);   // führt bei abgelaufener Bestätigung zu Ident
        }
    }

    private function requireNotSelf(User $actor, OrganizationMember $member): void
    {
        if ($member->user_id === $actor->id) {
            throw new AccessDenied('Für das eigene Konto «Austreten» verwenden.');
        }
    }

    private function requireOwnInvitation(User $user, OrganizationInvitation $invitation): void
    {
        if (mb_strtolower($invitation->email) !== mb_strtolower($user->email) || ! $invitation->isValid()) {
            throw new AccessDenied('Diese Einladung gilt nicht für dieses Konto.');
        }
    }

    private function requireFreeName(string $name): void
    {
        if ($name === '' || mb_strlen($name) > 120) {
            throw new AccessDenied('Name mit 1 bis 120 Zeichen angeben.');
        }
        if (Organization::query()->withTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            throw new AccessDenied('Diesen Namen verwendet schon eine Organisation (auch im Papierkorb).');
        }
    }

    /**
     * Regeln prüfen und protokollieren; mit $logOk = false schreibt der Aufrufer den Eintrag «ok» selbst (z. B. erst
     * nach dem Anlegen, wenn die Kennung feststeht).
     *
     * @param  callable(): void  $rules
     * @param  array<mixed>  $details
     */
    private function guard(User $actor, ?User $target, string $action, callable $rules, array $details, bool $logOk = true): void
    {
        try {
            $rules();
        } catch (AccessDenied $e) {
            Audit::log($actor, $target, $action, ['reason' => $e->getMessage()] + $details, 'denied');

            throw $e;
        }
        if ($logOk) {
            Audit::log($actor, $target, $action, $details);
        }
    }
}
