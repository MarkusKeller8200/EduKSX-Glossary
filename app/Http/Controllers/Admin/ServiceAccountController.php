<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccessDenied;
use App\Access\Service\ServiceAccessView;
use App\Access\Service\ServiceAccountManager;
use App\Http\Controllers\Controller;
use App\Models\ServiceAccount;
use App\Models\ServiceAccountAudit;
use App\Models\ServiceAccountToken;
use App\Models\User;
use EduKSX\Core\Service\ServiceAccessLog;
use EduKSX\Core\Service\ServiceAccountToken as CoreServiceAccountToken;
use EduKSX\Core\Service\ServiceResponsibles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Servicekonten und Token (#47, Recht «service-tokens»): eigene Konten, mit «manage-users» alle. */
class ServiceAccountController extends Controller
{
    private const ACTIONS = [
        'service.created' => 'Servicekonto angelegt',
        'service.enabled' => 'Servicekonto entsperrt',
        'service.disabled' => 'Servicekonto gesperrt',
        'service.scopes' => 'Scopes geändert',
        'service.responsible_proposed' => 'Verantwortliche Person vorgeschlagen',
        'service.responsible_accepted' => 'Verantwortung angenommen',
        'service.responsible_lost' => 'Verantwortliche Person ohne Zugang',
        'service.responsible_restored' => 'Verantwortliche Person wieder mit Zugang',
        'service.responsible_suspended' => 'Gesperrt: ohne verantwortliche Person',
        'token.created' => 'Token erstellt',
        'token.revoked' => 'Token widerrufen',
        'token.used' => 'Zugriff mit Token',
        ServiceAccessLog::ACCESS => 'Zugriff',
        'sync.items' => 'Entwicklungs-Sync: Datensätze gelesen',
        'sync.dump' => 'Entwicklungs-Sync: Dump geholt',
        'sync.upload' => 'Entwicklungs-Sync: Datensätze geschrieben',
        // MCP Phase 2 (#491)
        'mcp.propose_term' => 'MCP: Begriff vorgeschlagen',
        'mcp.propose_term_change' => 'MCP: Änderung vorgeschlagen',
        'mcp.get_proposal_status' => 'MCP: Stand eines Vorschlags',
        'mcp.get_draft' => 'MCP: Arbeitsstand gelesen',
        'mcp.get_term_for_organization' => 'MCP: Begriff der Organisation gelesen',
        'mcp.list_candidates' => 'MCP: Kandidaten aufgelistet',
    ];

    public function __construct(private readonly ServiceAccountManager $manager, private readonly ServiceAccessView $accesses) {}

    public function index(Request $request): Response
    {
        $accounts = $this->manager->visibleFor($this->currentUser($request))->with(['responsible', 'organization'])->withCount([
            'tokens as aktive_token' => fn ($q) => $q->whereNull('revoked_at')->where('expires_at', '>', now()),
        ])->orderBy('name')->get()->map(fn (ServiceAccount $a): array => [
            'id' => $a->id,
            'name' => $a->name,
            'zweck' => $a->purpose,
            'verantwortlich' => self::responsible($a),
            'status' => $a->status,
            'scopes' => ServiceAccountManager::current($a->scopes),
            'aktive_token' => (int) $a->getAttribute('aktive_token'),
        ])->all();

        return Inertia::render('admin/service-accounts', [
            'konten' => $accounts, 'scopes' => ServiceAccountManager::SCOPES,
            // Vorschläge an die angemeldete Person (#821)
            'vorschlaege' => $this->manager->proposedTo($this->currentUser($request))->map(fn (ServiceAccount $a): array => [
                'id' => $a->id, 'name' => $a->name, 'zweck' => $a->purpose, 'scopes' => ServiceAccountManager::current($a->scopes),
                'bis' => self::proposalEnds($a),
            ])->all(),
            'dienste' => $this->accesses->visible($this->currentUser($request)),
        ]);
    }

    /** Zugriffe der Dienste mit Token von EduKSX-Ident (#852): der Betrieb alle, Organisations-Admins jene ihrer Organisation. */
    public function services(Request $request): Response
    {
        $actor = $this->currentUser($request);
        abort_unless($this->accesses->visible($actor), 404);

        return Inertia::render('admin/service-accesses', [
            'alle' => $this->accesses->all($actor),
            'uebersicht' => $this->accesses->summary($actor),
            'eintraege' => $this->accesses->latest($actor),
            'tage' => ServiceAccessView::DAYS,
            'hoechstens' => ServiceAccessView::LIMIT,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'zweck' => ['required', 'string', 'max:255'],
            'scopes' => ['array'],
            'scopes.*' => ['string'],
        ]);
        try {
            $account = $this->manager->create($this->currentUser($request), (string) $data['name'], (string) $data['zweck'],
                array_values(array_map('strval', (array) ($data['scopes'] ?? []))));
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages(['scopes' => $e->getMessage()]);
        }

        return redirect("/admin/servicekonten/{$account->id}")->with('status', 'Servicekonto angelegt – jetzt ein Token erstellen.');
    }

    public function show(Request $request, ServiceAccount $account): Response
    {
        $actor = $this->currentUser($request);
        abort_unless($this->manager->canManage($actor, $account), 403);

        // Zugriffe getrennt: Seit #852 steht jeder einzeln im Protokoll und verdrängte sonst die Änderungen
        // Vorschläge fehlen hier: Ihr Ergebnis verriete, ob es zu einer Adresse ein geeignetes Konto gibt (P47 Auflage 243)
        $changes = ServiceAccessView::accountLog($account->id, true)->where('action', '!=', 'service.responsible_proposed')->latest('id')->limit(50)->get();
        $accesses = ServiceAccessView::accountLog($account->id, false)->latest('id')->limit(50)->get();
        $names = User::query()->whereIn('id', $changes->concat($accesses)->pluck('actor_id')->filter()->unique())->pluck('name', 'id');
        $entry = fn (ServiceAccountAudit $e): array => [
            // Namen einmal laden statt je Eintrag (#137)
            'am' => $e->created_at->toIso8601String(),
            'aktion' => self::ACTIONS[$e->action] ?? $e->action,
            'von' => $e->actor_id !== null ? (string) ($names[$e->actor_id] ?? '(gelöscht)') : $e->actor_label,
            'ergebnis' => $e->result,
            // nur, was die Seite zeigt; Kennungen von Personen bleiben im Protokoll (P47 Auflage 245)
            'details' => $e->details === null ? null : array_intersect_key($e->details, ['scopes' => true, 'reason' => true]),
        ];

        return Inertia::render('admin/service-account-show', [
            'konto' => [
                'id' => $account->id,
                'name' => $account->name,
                'zweck' => $account->purpose,
                'verantwortlich' => self::responsible($account),
                // Frist nach MX15 (#821)
                'ohne_zugang_seit' => $account->responsible_lost_at?->toDateString(),
                'status' => $account->status,
                'scopes' => ServiceAccountManager::current($account->scopes),
                'angelegt' => $account->created_at?->toDateString(),
            ],
            'token' => $account->tokens()->latest('created_at')->get()->map(fn (CoreServiceAccountToken $t): array => [
                'id' => $t->id,
                'name' => $t->name,
                'praefix' => str_starts_with($t->prefix, ServiceAccountManager::LEGACY_PREFIX) ? $t->prefix : ServiceAccountManager::PREFIX.$t->prefix,
                'bis' => $t->expires_at->toDateString(),
                'zuletzt' => $t->last_used_at?->toIso8601String(),
                'widerrufen' => $t->revoked_at?->toDateString(),
                'gueltig' => $t->isUsable(),
            ])->all(),
            // Klartext nur direkt nach dem Erstellen (Flash, einmalig)
            'neuesToken' => $request->session()->get('neues_token'),
            'protokoll' => $changes->map($entry)->all(),
            'zugriffe' => $accesses->map($entry)->all(),
            'scopeNamen' => ServiceAccountManager::SCOPES,
            'maxTage' => ServiceAccountManager::MAX_DAYS,
        ]);
    }

    public function createToken(Request $request, ServiceAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'tage' => ['required', 'integer', 'min:1', 'max:'.ServiceAccountManager::MAX_DAYS],
        ]);
        try {
            ['plain' => $plain] = $this->manager->createToken($this->currentUser($request), $account, (string) $data['name'], (int) $data['tage']);
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages(['name' => $e->getMessage()]);
        }

        return back()->with('neues_token', $plain)->with('status', 'Token erstellt – jetzt kopieren, es wird nur einmal angezeigt.');
    }

    /** Scopes nachträglich ändern (#554), Token bleiben gültig. */
    public function updateScopes(Request $request, ServiceAccount $account): RedirectResponse
    {
        $data = $request->validate(['scopes' => ['array'], 'scopes.*' => ['string']]);
        try {
            $this->manager->updateScopes($this->currentUser($request), $account, array_values(array_map('strval', (array) ($data['scopes'] ?? []))));
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages(['scopes' => $e->getMessage()]);
        }

        return back()->with('status', 'Scopes gespeichert – bestehende Token gelten mit den neuen Rechten.');
    }

    public function revokeToken(Request $request, ServiceAccountToken $token): RedirectResponse
    {
        try {
            $this->manager->revokeToken($this->currentUser($request), $token);
        } catch (AccessDenied) {
            abort(403);
        }

        return back()->with('status', 'Token widerrufen.');
    }

    public function status(Request $request, ServiceAccount $account): RedirectResponse
    {
        $active = $request->boolean('aktiv');
        try {
            $this->manager->setStatus($this->currentUser($request), $account, $active);
        } catch (AccessDenied) {
            abort(403);
        }

        return back()->with('status', $active ? 'Servicekonto entsperrt.' : 'Servicekonto gesperrt – Token gelten nicht mehr.');
    }

    /** Neue verantwortliche Person vorschlagen (#821). */
    public function proposeResponsible(Request $request, ServiceAccount $account): RedirectResponse
    {
        abort_unless($this->manager->canManage($this->currentUser($request), $account), 403);
        $data = $request->validate(['email' => ['required', 'string', 'max:190']]);
        try {
            $this->manager->proposeResponsible($this->currentUser($request), $account, (string) $data['email']);
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        return back()->with('status', 'Vorschlag erfasst. Falls die Person das Servicekonto übernehmen darf, erhält sie eine E-Mail. Er wirkt erst, wenn sie ihn unter «Servicekonten» annimmt.');
    }

    /** Verantwortung annehmen: nur die vorgeschlagene Person selbst (#821). */
    public function acceptResponsibility(Request $request, ServiceAccount $account): RedirectResponse
    {
        try {
            $this->manager->acceptResponsibility($this->currentUser($request), $account);
        } catch (AccessDenied $e) {
            throw ValidationException::withMessages(['verantwortung' => $e->getMessage()]);
        }

        return redirect("/admin/servicekonten/{$account->id}")->with('status', 'Sie sind jetzt verantwortlich. Bisherige Token sind widerrufen; erstellen Sie bei Bedarf ein neues.');
    }

    /** Letzter Tag, an dem sich ein offener Vorschlag annehmen lässt; null ohne gültigen. */
    private static function proposalEnds(ServiceAccount $account): ?string
    {
        $end = $account->responsible_proposed_at?->addDays(ServiceResponsibles::PROPOSAL_DAYS);

        return $end !== null && $end->isFuture() ? $end->toDateString() : null;
    }

    /** Verantwortliche Person, bei Servicekonten einer Organisation mit deren Namen (#148). */
    private static function responsible(ServiceAccount $account): ?string
    {
        $organization = $account->organization?->name;
        if ($organization === null) {
            return $account->responsible?->name;
        }

        return trim(($account->responsible->name ?? '').' (Organisation «'.$organization.'»)');
    }
}
