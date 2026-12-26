<?php

namespace App\Http\Controllers\Admin;

use App\Access\Audit;
use App\Access\Permission;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AppVersion;
use App\Support\DatabaseDump;
use App\Support\DevBackups;
use App\Support\UpdateJobs;
use EduKSX\Core\Mail\MailConnections;
use EduKSX\Core\Mail\MailLog;
use EduKSX\Core\Mail\TestMail;
use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\System\SystemChecks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Systemseite (#40, Recht «system»): Stand des E-Mail-Versands und Testmail; keine Zugangsdaten anzeigen. */
class SystemController extends Controller
{
    public function index(): Response
    {
        // Felder mit Personendaten nur mit eigenem Recht (#766); ohne das Recht gehen sie nicht an den Browser
        $persons = Gate::allows(Permission::LOG_PERSONS);
        $mails = MailLog::overview();
        if (! $persons) {
            $mails['versendet'] = array_map(fn (array $m): array => ['an' => null] + $m, $mails['versendet']);
        }
        $pending = UpdateJobs::pending();

        return Inertia::render('admin/system', [
            // Versand über den Core-Baustein (#657); Verbindungen lädt die Seite über dessen Endpunkte
            'mail' => self::mailInfo(),
            // Mail-Protokoll (#463): ohne Inhalt, Adressen maskiert
            'mails' => $mails,
            'warteschlange' => [
                'offen' => DB::table('jobs')->count(),
                'fehlgeschlagen' => DB::table('failed_jobs')->count(),
            ],
            'version' => AppVersion::info()['version'],
            // Prüfung der Konfiguration (#196, aus Core seit #740), ohne Werte von Geheimnissen
            'pruefung' => array_map(fn (SystemCheck $c): array => $c->toArray(), SystemChecks::run()),
            // Hinweis auf neue Versionen (#176) und Update-Dienst (#177)
            'update' => UpdateJobs::status() + [
                'dienst' => UpdateJobs::serviceActive(),
                'stand' => UpdateJobs::state(),
                'auftrag' => $persons || $pending === null ? $pending : UpdateJobs::withoutPerson($pending),
                'protokoll' => $persons ? UpdateJobs::history(10) : array_map(UpdateJobs::withoutPerson(...), UpdateJobs::history(10)),
                'schluessel' => (string) config('glossary.update_key') !== '',
            ],
            // Vollständiger Dump (#268)
            'dump' => ['passwortPflicht' => DatabaseDump::passwordRequired(), 'download' => DatabaseDump::downloadAllowed()],
            // Sicherungen mit Wiederherstellung, nur auf dev (#355)
            'sicherungen' => DevBackups::enabled() ? DevBackups::list() : null,
        ]);
    }

    /** Fehlgeschlagene Mail erneut versuchen (#463). */
    public function retryMail(Request $request, string $uuid): RedirectResponse
    {
        abort_unless(MailLog::isFailedMail($uuid), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        Audit::log($this->currentUser($request), null, 'system.mail_retry');

        return back()->with('status', 'Die Mail ist wieder in der Warteschlange.');
    }

    /** Fehlgeschlagene Mail verwerfen (#463). */
    public function forgetMail(Request $request, string $uuid): RedirectResponse
    {
        abort_unless(MailLog::isFailedMail($uuid), 404);
        Artisan::call('queue:forget', ['id' => $uuid]);
        Audit::log($this->currentUser($request), null, 'system.mail_forget');

        return back()->with('status', 'Die fehlgeschlagene Mail wurde verworfen.');
    }

    /**
     * Update aus der Administration anstossen (#177): legt einen Auftrag für den Update-Dienst ab. Nur Recht
     * «system» mit zweitem Faktor; ist GLOSSARY_UPDATE_KEY gesetzt, zusätzlich dieser Schlüssel (Entscheid 12.11.2026).
     */
    public function requestUpdate(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validate([
            'ziel' => ['required', 'string', 'regex:/^\d+\.\d+\.\d+$/'],
            'schluessel' => ['nullable', 'string', 'max:200'],
        ]);
        $key = (string) config('glossary.update_key');
        if ($key !== '' && ! hash_equals($key, (string) ($data['schluessel'] ?? ''))) {
            Audit::log($user, null, 'system.update.requested', ['ziel' => $data['ziel']], 'failed');

            throw ValidationException::withMessages(['schluessel' => 'Der Update-Schlüssel stimmt nicht.']);
        }
        if (! UpdateJobs::serviceActive()) {
            throw ValidationException::withMessages(['ziel' => 'Kein Update-Dienst aktiv. Auf dem Server: docker compose up -d updater (Anleitung «Selbst hosten»).']);
        }
        if (! version_compare((string) $data['ziel'], (string) config('glossary.version'), '>')) {
            throw ValidationException::withMessages(['ziel' => 'Die Zielversion muss neuer sein als die installierte.']);
        }
        try {
            UpdateJobs::request($user, (string) $data['ziel'], 'Administration');
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['ziel' => $e->getMessage()]);
        }

        return back()->with('status', "Auftrag für {$data['ziel']} abgelegt – der Update-Dienst übernimmt ihn innert einer Minute.");
    }

    /**
     * Vollständiger Dump zum Herunterladen (#268): Recht «system» mit zweitem Faktor; Passwort optional, solange nicht
     * vorgeschrieben. Wird protokolliert; die Datei liegt nur bis zum Versand auf dem Server.
     */
    public function dump(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        // auf test und produktion kein Download in der Oberfläche (#734)
        abort_unless(DatabaseDump::downloadAllowed(), 404);
        $data = $request->validate([
            'passwort' => [DatabaseDump::passwordRequired() ? 'required' : 'nullable', 'string', 'min:12', 'max:200', 'confirmed'],
        ]);
        $password = (string) ($data['passwort'] ?? '');
        $file = storage_path('app/private/dump-'.bin2hex(random_bytes(8)).'.zip');
        if (! is_dir(dirname($file))) {
            mkdir(dirname($file), 0700, true);
        }
        try {
            $manifest = DatabaseDump::create($file, $password);
        } catch (RuntimeException $e) {
            @unlink($file);
            // fester Grund statt Meldungstext (#733): die Meldung kann Pfade oder Werte enthalten
            Audit::log($user, null, 'system.dump', ['reason' => 'dump_failed'], 'failed');

            throw ValidationException::withMessages(['passwort' => $e->getMessage()]);
        }
        Audit::log($user, null, 'system.dump', [
            'verschluesselt' => $manifest['encrypted'],
            'tabellen' => count($manifest['tables']),
            'zeilen' => array_sum($manifest['tables']),
        ]);
        $name = 'glossary-dump-'.now()->format('Y-m-d-His').'.zip';

        return response()->download($file, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * Stand des Versands für die Systemseite, ohne Zugangsdaten (#40, #657).
     *
     * @return array{locked: bool, configured: bool, versandweg: string, from: string, from_name: string, queue: string}
     */
    private static function mailInfo(): array
    {
        $configured = MailConnections::configured();   // übernimmt die Verbindungen in die Konfiguration

        return [
            'locked' => MailConnections::locked(),
            'configured' => $configured,
            'versandweg' => MailConnections::labelForMailer((string) config('mail.default')),
            'from' => (string) config('mail.from.address'),
            'from_name' => (string) config('mail.from.name'),
            'queue' => (string) config('queue.default'),
        ];
    }

    /**
     * Testmail über den wirksamen Versand (Umgebung bzw. Standard-Verbindung); je Verbindung testet der Core-Baustein.
     * Seit #694 die Testmail von eduksx/core: sofort und ohne Warteschlange, damit ein Fehler gleich hier erscheint.
     */
    public function testMail(Request $request): RedirectResponse
    {
        $data = $request->validate(['an' => ['required', 'email', 'max:190']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            Mail::to((string) $data['an'])->send(new TestMail(MailConnections::labelForMailer((string) config('mail.default'))));
        } catch (Throwable $e) {
            // sicheres Fehlerverhalten: keine Zugangsdaten oder Stacktraces anzeigen
            Log::warning('Testmail fehlgeschlagen', ['exception' => $e::class, 'message' => $e->getMessage()]);
            Audit::log($user, $user, 'system.testmail', ['mailer' => config('mail.default')], 'failed');

            throw ValidationException::withMessages(['an' => 'Versand fehlgeschlagen ('.class_basename($e).'). Details im Server-Log.']);
        }
        Audit::log($user, $user, 'system.testmail', ['mailer' => config('mail.default')]);

        return back()->with('status', 'Testmail versendet (bzw. ins Log geschrieben, falls MAIL_MAILER=log).');
    }
}
