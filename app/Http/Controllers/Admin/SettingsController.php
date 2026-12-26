<?php

namespace App\Http\Controllers\Admin;

use App\Access\Permission;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserAudit;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use EduKSX\Core\System\EnvironmentOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Allgemeine Einstellungen (#106, Recht «settings»): anzeigen, speichern, Protokoll der Änderungen. */
class SettingsController extends Controller
{
    public function index(): Response
    {
        $items = [];
        foreach (Settings::DEFINITIONS as $key => $def) {
            $secret = $def['type'] === 'secret';
            $items[] = $def + [
                'key' => $key,
                // Geheimnisse nie ausgeben, nur ob gesetzt
                'wert' => $secret ? '' : Settings::get($key),
                'vorgabe' => $secret ? '' : Settings::default($key),
                'gesetzt' => $secret ? Settings::string($key) !== '' : null,
                'gesperrt' => Settings::locked($key),
                'herkunft' => Settings::source($key),
            ];
        }
        // Namen nur mit eigenem Recht (#766); ohne das Recht werden sie nicht geladen
        $names = Gate::allows(Permission::LOG_PERSONS) ? User::query()->pluck('name', 'id') : null;

        return Inertia::render('admin/settings', [
            'einstellungen' => $items,
            // einmal angezeigt nach «Token erzeugen» (#366)
            'neuesGeheimnis' => session('neues_geheimnis'),
            // Umgebung nur für Developer (Recht «system»): Infrastruktur, Geheimnisse nur gesetzt / nicht gesetzt
            'umgebung' => Gate::allows('system') ? EnvironmentOverview::items() : null,
            'ordner' => Gate::allows('system') ? self::directory() : null,
            'protokoll' => self::changes($names),
        ]);
    }

    /**
     * Letzte 50 Änderungen: aus dem Änderungsverlauf des Core (`data_changes`, seit #736) und aus dem Altbestand in
     * `user_audit` (läuft mit der Frist aus, Plan Sicherheitsprotokoll Abschnitt 6, Variante A).
     *
     * @param  Collection<array-key, mixed>|null  $names  null: Personen ausblenden
     * @return list<array{am: string, von: string|null, key: string, alt: mixed, neu: mixed}>
     */
    private static function changes(?Collection $names): array
    {
        $von = fn (?string $id, ?string $label): ?string => $names === null && ($id ?? $label) !== null ? null : ($id !== null ? (string) ($names[$id] ?? '(gelöscht)') : (string) $label);
        $neu = DB::table('data_changes')->where('subject_type', 'settings')->orderByDesc('id')->limit(50)->get()
            ->map(function (object $e) use ($von): array {
                $changes = json_decode((string) $e->changes, true);
                $value = is_array($changes) && is_array($changes['value'] ?? null) ? $changes['value'] : [];

                return ['am' => CarbonImmutable::parse((string) $e->occurred_at)->toIso8601String(), 'von' => $von($e->actor_id, $e->actor_label),
                    'key' => (string) $e->subject_id, 'alt' => $value['old'] ?? null, 'neu' => $value['new'] ?? null];
            });
        $alt = UserAudit::query()->where('action', 'settings.changed')->latest('id')->limit(50)->get()
            ->map(fn (UserAudit $e): array => [
                'am' => $e->created_at->toIso8601String(),
                'von' => $von($e->actor_id, $e->actor_label),
                'key' => (string) ($e->new_values['key'] ?? ''),
                'alt' => $e->new_values['old'] ?? null,
                'neu' => $e->new_values['new'] ?? null,
            ]);

        return array_values($neu->concat($alt)->sortByDesc('am')->take(50)->values()->all());
    }

    /** Geheimnis erzeugen bzw. erneuern oder entfernen (#366); der neue Wert wird genau einmal angezeigt. */
    public function secret(Request $request, string $key): RedirectResponse
    {
        $data = $request->validate(['aktion' => ['required', 'in:erzeugen,entfernen']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $value = $data['aktion'] === 'erzeugen' ? bin2hex(random_bytes(24)) : null;
        try {
            Settings::setSecret($user, $key, $value);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['werte' => $e->getMessage()]);
        }

        return $value === null
            ? back()->with('status', 'Entfernt.')
            : back()->with('status', 'Neu erzeugt – jetzt kopieren, es wird nicht mehr angezeigt.')->with('neues_geheimnis', ['key' => $key, 'wert' => $value]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['werte' => ['required', 'array']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        try {
            $changed = Settings::set($user, (array) $data['werte']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['werte' => $e->getMessage()]);
        }

        return back()->with('status', $changed === [] ? 'Keine Änderung.' : count($changed).' Einstellung(en) gespeichert.');
    }

    /** Ordner der Installation für den Hinweis «so ändern» */
    private static function directory(): string
    {
        $dir = getenv('GLOSSARY_DIR');

        return is_string($dir) && $dir !== '' ? $dir : '/docker/glossary';
    }
}
