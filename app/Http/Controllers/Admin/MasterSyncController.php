<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Term;
use App\Support\Settings;
use App\Sync\MasterSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Abgleich (#180, docs/KONZEPT-ABGLEICH.md): Stand des Abgleichs mit dem Master, «Jetzt abgleichen»
 * (Recht «settings») und Master-Begriffe ein- bzw. ausblenden (Recht «edit-terms»).
 */
class MasterSyncController extends Controller
{
    public function __construct(private readonly MasterSync $sync) {}

    public function index(): Response
    {
        $state = MasterSync::state();
        $terms = Term::query()->where('origin', 'master')->current()->get()
            ->sortBy(fn (Term $t): string => mb_strtolower($t->displayAbbreviation() ?: $t->displayName()))
            ->values()
            ->map(fn (Term $t): array => [
                'id' => $t->id,
                'abkuerzung' => $t->displayAbbreviation(),
                'bezeichnung' => $t->displayName(),
                'kurz' => (string) $t->short_description,
                'ausgeblendet' => $t->is_hidden,
                // im Master zurückgezogen: hier ebenfalls nicht öffentlich, auch wenn eingeblendet
                'im_master' => $t->master_revision !== null,
                'abgeglichen' => $t->synced_at?->toIso8601String(),
                'uebernommen' => $t->created_at?->toIso8601String(),
            ])->all();

        return Inertia::render('admin/master-sync', [
            'verfuegbar' => MasterSync::available(),
            'eingeschaltet' => MasterSync::enabled(),
            'master' => Settings::string('abgleich.master_url'),
            'modus' => Settings::string('abgleich.mode'),
            'stand' => $state,
            'begriffe' => $terms,
            'darfEinstellen' => Gate::allows('settings'),
        ]);
    }

    /** «Jetzt abgleichen» (A10). */
    public function run(Request $request): RedirectResponse
    {
        if (! MasterSync::enabled()) {
            return back()->withErrors(['abgleich' => 'Der Abgleich ist ausgeschaltet oder auf dieser Instanz nicht möglich.']);
        }
        $result = $this->sync->run($this->currentUser($request));

        return $result['ok']
            ? back()->with('status', 'Abgleich: '.$result['message'])
            : back()->withErrors(['abgleich' => $result['message']]);
    }

    /** Ausgewählte Master-Begriffe ein- bzw. ausblenden (A4). */
    public function visibility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:5000'],
            'ids.*' => ['string', 'uuid'],
            'ausblenden' => ['required', 'boolean'],
        ]);
        $hide = (bool) $data['ausblenden'];
        $count = $this->sync->setHidden(Term::query()->whereIn('id', $data['ids'])->get(), $hide, $this->currentUser($request));

        return back()->with('status', $count.' Begriffe '.($hide ? 'ausgeblendet.' : 'eingeblendet.'));
    }
}
