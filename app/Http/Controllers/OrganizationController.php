<?php

namespace App\Http\Controllers;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\CoreAccess;
use App\Access\Sso\IdentOrganizations;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationJoinRequest;
use App\Models\OrganizationMember;
use App\Models\OrganizationTermOverride;
use App\Models\Proposal;
use App\Models\ServiceAccount;
use App\Models\Term;
use App\Models\TermUserOverride;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Proposals\ProposalService;
use App\Support\History;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Meine Organisation (#148, DEC-025): gründen, einladen, Mitglieder verwalten, austreten. Regeln und Protokoll im
 * OrganizationService; hier nur Anzeige und Weiterleitung der Meldungen.
 */
class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations) {}

    public function show(Request $request): Response
    {
        $user = $this->currentUser($request);
        $member = $this->organizations->membershipOf($user);
        $organization = $member?->organization;
        $admin = $member !== null && $this->organizations->mayManage($user, $member->organization);

        $props = [
            'organisation' => null,
            'mitglieder' => [],
            'einladungen' => [],
            'anpassungen' => [],
            'servicekonten' => 0,
            'vorschlaege' => [],
            'darstellungen' => [],
            // wer einlädt, ist die Organisation (RO14 SG4); Kennzeichen «nicht verifiziert» (SG6)
            'meine_einladungen' => array_map(fn (OrganizationInvitation $i): array => [
                'id' => $i->id,
                'organisation' => $i->organization->name,
                'organisation_id' => $i->organization_id,
                'verifiziert' => $i->organization->isVerified(),
                'gesperrt' => $i->organization->isLocked(),
                'gueltig_bis' => $i->expires_at->toDateString(),
            ], $this->organizations->invitationsFor($user)),
            'darf_gruenden' => $member === null && $user->hasPermission('create-organization'),
            // Sperrfrist bzw. schon gegründet (RO14 SG2)
            'gruenden_gesperrt' => $member === null && $user->hasPermission('create-organization') ? $this->organizations->foundingBlockedReason($user) : null,
            // Vorschlag über die Domain der bestätigten Adresse (RO14 SG5): die Person fragt an, ein Organisations-Admin
            // bestätigt (P9 Auflage 43)
            'vorschlag' => null,
            'anfragen' => [],
            'meldegruende' => OrganizationService::REPORT_REASONS,
        ];
        $suggestion = $this->organizations->domainSuggestion($user);
        if ($suggestion !== null) {
            $props['vorschlag'] = ['id' => $suggestion->id, 'name' => $suggestion->name, 'verifiziert' => $suggestion->isVerified(),
                'angefragt' => $this->organizations->joinRequestOf($user)?->organization_id === $suggestion->id];
        }
        if ($member === null || $organization === null) {
            return Inertia::render('organization/show', $props);
        }

        $props['organisation'] = [
            'name' => $organization->name,
            'rolle' => $member->roleLabel(),
            'gesperrt' => ! $member->isActive(),
            'admin' => $admin,
            // ruhender Organisations-Admin ohne weitere Mitglieder: Der Austritt löscht die Organisation (#186)
            'austritt_loescht' => $this->organizations->leavingDissolves($member),
            'zwei_faktor' => CoreAccess::hasFactor($user),
            // Zugehörigkeit nur aus dem Token von EduKSX-Ident: kein Austritt, nicht in der Liste (#186)
            'aus_ident' => ! $member->exists,
            'gefuehrt' => IdentOrganizations::leads($organization),
            'gegruendet' => $organization->created_at?->toDateString(),
            // RO14 SG6: Kennzeichen und Sperre durch die Plattform
            'verifiziert' => $organization->isVerified(),
            'plattform_gesperrt' => $organization->isLocked(),
            // Mandant (X3, #284): Microsoft-Tenant und die Tenants, mit denen der Admin selbst verknüpft ist
            'tenant' => $organization->entra_tenant_id,
            'meine_tenants' => $admin ? $this->organizations->tenantsOf($user) : [],
            // Domain (#462): eine je Organisation, aus der bestätigten Adresse des Org-Admins
            'domain' => $admin ? [
                'aktuell' => $organization->email_domain,
                'meine' => OrganizationService::domainOf($user->email),
                'meine_bestaetigt' => $user->email_verified_at !== null,
                'oeffentlich' => in_array(OrganizationService::domainOf($user->email), OrganizationService::PUBLIC_DOMAINS, true),
                // Vorschlag nur nach Opt-in (P9 Auflage 43); keine Zahl der Konten mit dieser Domain (Auflage 55)
                'vorschlag' => $organization->is_domain_suggestion,
            ] : null,
        ];
        if (! $member->isActive()) {
            return Inertia::render('organization/show', $props);
        }

        if ($admin) {
            // Einladungen nachträglich bereinigen (#461): schon Mitglied; aufgenommen wird niemand automatisch (P9 Auflage 44)
            $this->organizations->settleInvitations($organization);
        }
        // In einer Organisation, die Ident führt, sehen sich die eigenen Mitglieder nicht gegenseitig: Die Liste sieht nur der
        // Organisations-Admin; wer sich nur über Ident anmeldet, steht nicht darin (#186)
        $own = ! $admin && IdentOrganizations::leads($organization);
        $props['mitglieder'] = $organization->members()->when($own, fn ($q) => $q->where('user_id', $user->id))->with('user')->orderByRaw("case when role = 'admin' then 0 else 1 end")->get()
            ->sortBy(fn (OrganizationMember $m): string => mb_strtolower($m->user->name))->values()
            ->map(fn (OrganizationMember $m): array => [
                'id' => $m->id,
                'name' => $m->user->name,
                // E-Mail und Status nur für Organisations-Admins
                'email' => $admin ? AccountManager::shownEmail($m->user) : null,
                'rolle' => $m->roleLabel(),
                'admin' => $m->isAdmin(),
                'gesperrt' => ! $m->isActive(),
                'ich' => $m->user_id === $user->id,
                'seit' => $m->created_at?->toDateString(),
                // Zweiten Faktor löschen (#404): nur einfache Mitglieder ohne weitere Rechte, die einen haben
                'zweiter_faktor_loeschbar' => $admin && ! $m->isAdmin() && $m->user_id !== $user->id
                    && $m->user->hasTwoFactor() && ! $m->user->countsAsPrivileged() && ! AccountManager::hasIdentLink($m->user),
            ])->all();
        $props['anpassungen'] = OrganizationTermOverride::query()->where('organization_id', $organization->id)->with('term')->get()
            ->map(fn (OrganizationTermOverride $o): array => [
                'slug' => $o->term->slug,
                'titel' => trim(($o->abbreviation_override ?? '').' '.($o->name_override ?? '')) ?: $o->term->slug,
                'geaendert' => $o->updated_at?->toDateString(),
            ])->sortBy('slug')->values()->all();
        if ($admin) {
            // Verlauf der Organisation (#417): nur für Organisations-Admins
            $props['verlauf'] = History::forOrganization($organization);
            $names = User::query()->whereIn('id', $organization->invitations()->whereNotNull('invited_by_id')->select('invited_by_id'))->pluck('name', 'id');
            $props['einladungen'] = $organization->invitations()->where('expires_at', '>', now())->orderBy('email')->get()
                ->map(fn (OrganizationInvitation $i): array => [
                    'id' => $i->id,
                    'email' => $i->email,
                    'gueltig_bis' => $i->expires_at->toDateString(),
                    'von' => $i->invited_by_id !== null ? ($names[$i->invited_by_id] ?? null) : null,
                ])->all();
            // Beitrittsanfragen nach dem Vorschlag (P9 Auflage 43): Name und Adresse, damit die Admins entscheiden können
            $props['anfragen'] = array_map(fn (OrganizationJoinRequest $r): array => [
                'id' => $r->id,
                'name' => $r->user->name,
                'email' => $r->user->email,
                'gestellt' => $r->created_at?->toDateString(),
                'gueltig_bis' => $r->created_at?->addDays(OrganizationJoinRequest::DAYS)->toDateString(),
            ], $this->organizations->pendingJoinRequests($organization));
            $props['servicekonten'] = ServiceAccount::query()->where('organization_id', $organization->id)->count();
            // Vorschläge der Mitglieder, die auf die Bestätigung warten (#148)
            $props['vorschlaege'] = Proposal::query()->where('organization_id', $organization->id)->where('status', Proposal::ORG_REVIEW)
                ->with('term')->orderBy('id')->get()->map(fn (Proposal $p): array => [
                    'id' => $p->id,
                    'nummer' => $p->number,
                    'art' => $p->proposal_type === 'new' ? 'Neuer Begriff' : 'Korrektur',
                    'titel' => $p->proposal_type === 'new' ? Term::titleFrom($p->changes) : ($p->term?->title() ?? '(Begriff gelöscht)'),
                    'slug' => $p->term?->slug,
                    'von' => $p->author_label,
                    'begruendung' => $p->reason,
                    'aenderungen' => array_map(fn (string $f, mixed $v): array => [
                        'feld' => ProposalService::FIELDS[$f] ?? $f,
                        'wert' => is_array($v) ? implode('; ', array_map('strval', $v)) : (string) $v,
                    ], array_keys($p->changes), array_values($p->changes)),
                    'eingereicht' => $p->created_at?->toDateString(),
                ])->all();
            // persönliche Darstellungen der Mitglieder zur Freigabe (#148)
            $props['darstellungen'] = array_map(fn (TermUserOverride $o): array => [
                'id' => $o->id,
                'von' => $o->user->name,
                'slug' => $o->term->slug,
                'titel' => $o->term->title(),
                'werte' => array_values(array_filter([
                    ['feld' => 'Abkürzung', 'wert' => $o->abbreviation_override],
                    ['feld' => 'Bezeichnung', 'wert' => $o->name_override],
                    ['feld' => 'Kurzbeschreibung', 'wert' => $o->short_description_override],
                    ['feld' => 'Beschreibung', 'wert' => $o->description_override],
                    ['feld' => 'Eigene Schreibweisen', 'wert' => $o->aliases_override === null ? null : implode('; ', $o->aliases_override)],
                ], fn (array $f): bool => $f['wert'] !== null && $f['wert'] !== '')),
                'geaendert' => $o->updated_at?->toDateString(),
            ], $this->organizations->pendingPersonal($organization));
        }

        return Inertia::render('organization/show', $props);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return $this->run(fn () => $this->organizations->create($this->currentUser($request), (string) $data['name']),
            'Organisation gegründet – Sie sind Organisations-Admin. Für die Verwaltung braucht es den zweiten Faktor.', 'name');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $user = $this->currentUser($request);

        return $this->run(fn () => $this->organizations->rename($user, $this->organizationOf($user), (string) $data['name']), 'Name gespeichert.', 'name');
    }

    public function tenant(Request $request): RedirectResponse
    {
        $data = $request->validate(['tenant' => ['nullable', 'string', 'size:36']]);
        $user = $this->currentUser($request);
        $tenant = isset($data['tenant']) ? (string) $data['tenant'] : null;

        return $this->run(fn () => $this->organizations->setTenant($user, $this->organizationOf($user), $tenant),
            $tenant === null ? 'Microsoft-Tenant gelöst.' : 'Microsoft-Tenant gespeichert.', 'tenant');
    }

    /** Domain der Organisation aus der eigenen bestätigten Adresse übernehmen bzw. lösen (#462). */
    public function domain(Request $request): RedirectResponse
    {
        $data = $request->validate(['setzen' => ['required', 'boolean']]);
        $user = $this->currentUser($request);
        $set = (bool) $data['setzen'];

        return $this->run(fn () => $this->organizations->setDomain($user, $this->organizationOf($user), $set),
            $set ? 'Domain gespeichert.' : 'Domain gelöst.', 'domain');
    }

    /**
     * Vorschlag über die Domain ein- bzw. ausschalten (P9 Auflage 43, Opt-in der Organisations-Admins). Ersetzt den
     * Schalter der automatischen Aufnahme (#462), die es seit RO14 SG5 nicht mehr gibt.
     */
    public function domainSuggestion(Request $request): RedirectResponse
    {
        $data = $request->validate(['an' => ['required', 'boolean']]);
        $user = $this->currentUser($request);
        $on = (bool) $data['an'];

        return $this->run(fn () => $this->organizations->setDomainSuggestion($user, $this->organizationOf($user), $on),
            $on ? 'Vorschlag über die Domain eingeschaltet.' : 'Vorschlag über die Domain ausgeschaltet.', 'domain');
    }

    /** Dem Vorschlag über die Domain folgen (RO14 SG5, P9 Auflage 43): Beitritt anfragen. */
    public function joinSuggestion(Request $request, Organization $organization): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->joinBySuggestion($this->currentUser($request), $organization),
            'Anfrage gesendet – Sie werden Mitglied, sobald ein Organisations-Admin bestätigt.');
    }

    /** Beitrittsanfrage bestätigen (P9 Auflage 43). */
    public function confirmJoinRequest(Request $request, OrganizationJoinRequest $joinRequest): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->decideJoinRequest($this->currentUser($request), $joinRequest, true), 'Anfrage bestätigt – die Person ist jetzt Mitglied.');
    }

    /** Beitrittsanfrage ablehnen (P9 Auflage 43). */
    public function rejectJoinRequest(Request $request, OrganizationJoinRequest $joinRequest): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->decideJoinRequest($this->currentUser($request), $joinRequest, false), 'Anfrage abgelehnt.');
    }

    /** Organisation melden (RO14 SG6): Grund als Schlüssel; die Rechteverwaltung der Plattform erhält eine Mail. */
    public function report(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate(['grund' => ['required', 'string', 'in:'.implode(',', array_keys(OrganizationService::REPORT_REASONS))]]);

        return $this->run(fn () => $this->organizations->report($this->currentUser($request), $organization, (string) $data['grund']),
            'Danke – die Meldung ist bei der Verwaltung der Plattform.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        return $this->run(fn () => $this->organizations->delete($user, $this->organizationOf($user)), 'Organisation gelöscht.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate(['adressen' => ['required', 'string', 'max:5000']]);
        $user = $this->currentUser($request);
        $result = null;
        $response = $this->run(function () use ($user, $data, &$result): void {
            $result = $this->organizations->invite($user, $this->organizationOf($user), (string) $data['adressen']);
        }, '', 'adressen');
        if ($result === null) {
            return $response;
        }
        $message = count($result['eingeladen']).' eingeladen';
        if ($result['uebersprungen'] !== []) {
            $message .= ', schon Mitglied: '.implode(', ', $result['uebersprungen']);
        }
        if ($result['ungueltig'] !== []) {
            $message .= ', ungültig: '.implode(', ', $result['ungueltig']);
        }
        if ($result['begrenzt'] !== []) {
            // RO14 SG4: höchstens MAX_OPEN offene Einladungen je Organisation
            $message .= ', nicht eingeladen (höchstens '.OrganizationInvitation::MAX_OPEN.' offene Einladungen): '.implode(', ', $result['begrenzt']);
        }

        return back()->with('status', $message.'.');
    }

    public function revokeInvitation(Request $request, OrganizationInvitation $invitation): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->revokeInvitation($this->currentUser($request), $invitation), 'Einladung zurückgezogen.');
    }

    public function accept(Request $request, OrganizationInvitation $invitation): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->accept($this->currentUser($request), $invitation), 'Willkommen in der Organisation.');
    }

    public function decline(Request $request, OrganizationInvitation $invitation): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->decline($this->currentUser($request), $invitation), 'Einladung abgelehnt.');
    }

    public function block(Request $request, OrganizationMember $member): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->setBlocked($this->currentUser($request), $member, true), 'Mitglied gesperrt.');
    }

    /** Zweiten Faktor eines Mitglieds löschen (#404) */
    public function resetTwoFactor(Request $request, OrganizationMember $member): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->resetTwoFactor($this->currentUser($request), $member), 'Zweiter Faktor gelöscht – das Mitglied richtet ihn bei der nächsten Anmeldung neu ein.');
    }

    public function unblock(Request $request, OrganizationMember $member): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->setBlocked($this->currentUser($request), $member, false), 'Mitglied entsperrt.');
    }

    public function role(Request $request, OrganizationMember $member): RedirectResponse
    {
        $admin = $request->boolean('admin');

        return $this->run(fn () => $this->organizations->setAdmin($this->currentUser($request), $member, $admin),
            $admin ? 'Zum Organisations-Admin ernannt.' : 'Organisations-Admin entzogen.');
    }

    public function remove(Request $request, OrganizationMember $member): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->remove($this->currentUser($request), $member), 'Mitglied aus der Organisation entfernt.');
    }

    public function confirmProposal(Request $request, Proposal $proposal): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->decideProposal($this->currentUser($request), $proposal, true),
            "Vorschlag Nr. {$proposal->number} bestätigt – er geht jetzt in die Moderation.");
    }

    public function rejectProposal(Request $request, Proposal $proposal): RedirectResponse
    {
        $data = $request->validate(['grund' => ['required', 'string', 'max:2000']]);

        return $this->run(fn () => $this->organizations->decideProposal($this->currentUser($request), $proposal, false, (string) $data['grund']),
            "Vorschlag Nr. {$proposal->number} abgelehnt.");
    }

    public function approvePersonal(Request $request, TermUserOverride $override): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->decidePersonal($this->currentUser($request), $override, true), 'Persönliche Darstellung freigegeben.');
    }

    public function rejectPersonal(Request $request, TermUserOverride $override): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->decidePersonal($this->currentUser($request), $override, false), 'Persönliche Darstellung abgelehnt und entfernt.');
    }

    public function leave(Request $request): RedirectResponse
    {
        return $this->run(fn () => $this->organizations->leave($this->currentUser($request)), 'Sie haben die Organisation verlassen.');
    }

    private function organizationOf(User $user): Organization
    {
        $organization = $this->organizations->membershipOf($user)?->organization;
        if ($organization === null) {
            throw new AccessDenied('Sie gehören keiner Organisation an.');
        }

        return $organization;
    }

    /** Aktion ausführen; Abweisungen als Fehlermeldung zurück zur Seite. */
    private function run(Closure $action, string $message, string $field = 'organisation'): RedirectResponse
    {
        try {
            $action();
        } catch (AccessDenied|InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return $message === '' ? back() : back()->with('status', $message);
    }
}
