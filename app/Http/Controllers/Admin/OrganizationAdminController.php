<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\Service\ServiceAccountManager;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\ServiceAccount;
use App\Models\User;
use App\Organizations\OrganizationService;
use App\Support\History;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organisationen in der Administration (#413, #414): Liste neben «Benutzer» und Detail. Ändern bleibt bei den
 * Organisations-Admins («Meine Organisation»); die Rechteverwaltung der Plattform kann umbenennen, sperren und als
 * verifiziert markieren (RO14 SG6, Recht «manage-users», zweiter Faktor). Token und Geheimnisse der Servicekonten
 * erscheinen nie.
 */
class OrganizationAdminController extends Controller
{
    public function index(): Response
    {
        $organizations = Organization::query()->withCount([
            'members as mitglieder' => fn ($q) => $q->where('status', 'active'),
            'invitations as einladungen' => fn ($q) => $q->where('expires_at', '>', now()),
        ])->with(['members' => fn ($q) => $q->effectiveAdmins()->with('user:id,first_name,last_name,name')])
            ->orderBy('name')->get()
            ->map(fn (Organization $o): array => [
                'id' => $o->id,
                'name' => $o->name,
                'mitglieder' => (int) $o->getAttribute('mitglieder'),
                'einladungen' => (int) $o->getAttribute('einladungen'),
                'admins' => $o->members->map(fn (OrganizationMember $m): string => $m->user->name)->filter()->values()->all(),
                'microsoft' => $o->entra_tenant_id !== null,
                'verifiziert' => $o->isVerified(),
                'gesperrt' => $o->isLocked(),
                'angelegt' => $o->created_at?->toDateString(),
            ])->all();

        return Inertia::render('admin/organizations', ['organisationen' => $organizations]);
    }

    public function show(Request $request, Organization $organization, OrganizationService $organizations): Response
    {
        $actor = $this->currentUser($request);
        $appointing = $organizations->appointingBlockedReason($organization) === null;   // ohne wirksamen Organisations-Admin (#821)
        $creator = $organization->created_by_id !== null ? User::query()->find($organization->created_by_id) : null;

        return Inertia::render('admin/organization-show', [
            'organisation' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'ohne_admin' => $appointing,
                'plattform_id' => $organization->platform_id,
                'microsoft_tenant' => $organization->entra_tenant_id,
                'domain' => $organization->email_domain,
                // RO14 SG6
                'verifiziert' => $organization->verified_at?->toIso8601String(),
                'gesperrt' => $organization->locked_at?->toIso8601String(),
                'angelegt' => $organization->created_at?->toIso8601String(),
                'angelegt_von' => $creator?->name,
                'mitglieder' => $organization->members()->with('user')->orderBy('created_at')->get()
                    ->map(fn (OrganizationMember $m): array => [
                        'id' => $m->id,
                        'user_id' => $m->user_id,
                        'ernennbar' => $appointing && $m->user_id !== $actor->id && $organizations->appointable($m),
                        'name' => $m->user->is_processing_restricted ? 'Bearbeitung eingeschränkt' : $m->user->name,
                        'email' => $m->user->is_processing_restricted ? '' : AccountManager::shownEmail($m->user),
                        'rolle' => $m->roleLabel(),
                        'status' => $m->status,
                        'zweiter_faktor' => $m->user->hasTwoFactor(),
                        'seit' => $m->created_at?->toDateString(),
                    ])->all(),
                'einladungen' => $organization->invitations()->orderBy('created_at')->get()
                    ->map(fn (OrganizationInvitation $i): array => [
                        'email' => $i->email,
                        'gueltig_bis' => $i->expires_at->toDateString(),
                        'abgelaufen' => $i->expires_at->isPast(),
                    ])->all(),
                'servicekonten' => ServiceAccount::query()->where('organization_id', $organization->id)->orderBy('name')->get()
                    ->map(fn (ServiceAccount $a): array => [
                        'id' => $a->id,
                        'name' => $a->name,
                        'zweck' => $a->purpose,
                        'status' => $a->status,
                        'scopes' => ServiceAccountManager::current($a->scopes),
                    ])->all(),
            ],
            // Verlauf (#417)
            'verlauf' => History::forOrganization($organization),
        ]);
    }

    /** Domain einer Organisation lösen (#462), z. B. wenn sie zu Unrecht beansprucht wurde. */
    public function clearDomain(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        $organizations->clearDomainByAdmin($this->currentUser($request), $organization);

        return back()->with('status', 'Domain gelöst; Konten dieser Domain sehen die Organisation nicht mehr als Vorschlag.');
    }

    /** Umbenennen durch die Rechteverwaltung der Plattform (RO14 SG6). */
    public function rename(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return $this->run(fn () => $organizations->renameByPlatform($this->currentUser($request), $organization, (string) $data['name']), 'Organisation umbenannt.', 'name');
    }

    /** Sperren (RO14 SG6): keine Einladungen, kein Beitritt, keine Verwaltung durch die Organisations-Admins. */
    public function lock(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        return $this->run(fn () => $organizations->lockByPlatform($this->currentUser($request), $organization, true), 'Organisation gesperrt.');
    }

    public function unlock(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        return $this->run(fn () => $organizations->lockByPlatform($this->currentUser($request), $organization, false), 'Organisation entsperrt.');
    }

    /** Organisations-Admin ernennen, wenn die Organisation keinen wirksamen hat (#821). */
    public function appointAdmin(Request $request, Organization $organization, OrganizationMember $member, OrganizationService $organizations): RedirectResponse
    {
        return $this->run(fn () => $organizations->appointAdminByPlatform($this->currentUser($request), $organization, $member), 'Organisations-Admin ernannt.', 'mitglied');
    }

    /** Als verifiziert markieren (RO14 SG6). */
    public function verify(Request $request, Organization $organization, OrganizationService $organizations): RedirectResponse
    {
        return $this->run(fn () => $organizations->verify($this->currentUser($request), $organization), 'Organisation als verifiziert markiert.');
    }

    /** Aktion ausführen; Abweisungen als Fehlermeldung zurück zur Seite. */
    private function run(Closure $action, string $message, string $field = 'organisation'): RedirectResponse
    {
        try {
            $action();
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }
}
