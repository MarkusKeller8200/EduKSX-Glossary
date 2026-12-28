<?php

namespace App\Support;

use App\Access\CoreAccess;
use App\Access\ProcessingRestriction;
use App\Access\Sso\IdentHeld;
use App\Access\Sso\IdentLogin;
use App\Access\Sso\IdentRoles;
use App\Access\Sso\NewAccount;
use App\Models\Category;
use App\Models\Organization;
use App\Models\User;
use EduKSX\Core\Access\AccessState;
use EduKSX\Core\Access\IdentTransitions;
use EduKSX\Core\Events\IdentAccountEvents;
use EduKSX\Core\Events\IdentReconciliation;
use EduKSX\Core\Federation\Federation;
use EduKSX\Core\Federation\ProfileClaims;
use EduKSX\Core\Service\IdentServiceTokens;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\System\SystemChecks;
use Illuminate\Support\Facades\DB;

/**
 * Prüfungen nur des Glossary für die Systemseite und `glossary:pruefen` (#740). Die gemeinsamen Prüfungen (Schlüssel,
 * Fehleranzeige, Adresse, Cookies, Datenbank, Speicher, Mail, Warteschlange, Sicherung, Löschregister) kommen aus
 * eduksx/core ({@see SystemChecks}); hier nur, was das Glossary zusätzlich kennt. Hinweise sind feste Texte und nennen
 * nie den Wert eines Geheimnisses.
 */
final class GlossarySystemChecks
{
    public static function register(): void
    {
        SystemChecks::register('glossary', fn (): array => self::run());
    }

    /** @return list<SystemCheck> */
    public static function run(): array
    {
        $production = config('app.env') === 'production';
        $checks = [];

        // Adresse passt zu GLOSSARY_HOST (#196, Compose bildet APP_URL daraus)
        $expected = (string) (getenv('GLOSSARY_HOST') ?: '');
        if ($expected !== '') {
            $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?? '');
            $checks[] = strcasecmp($expected, $host) === 0
                ? SystemCheck::ok('Anwendung', 'Adresse passt zu GLOSSARY_HOST', $host)
                : SystemCheck::error('Anwendung', 'Adresse passt zu GLOSSARY_HOST', "APP_URL zeigt auf «{$host}», GLOSSARY_HOST ist «{$expected}».");
        }

        // Sicherung beim Start des Containers (docker/entrypoint.sh)
        if (in_array(config('database.default'), ['sqlite', 'pgsql'], true)) {
            $backups = glob(storage_path('app/backups/'.(config('database.default') === 'pgsql' ? 'vor-update-*.zip' : '*.sqlite'))) ?: [];
            $latest = $backups === [] ? null : max(array_map(fn (string $f): int => (int) filemtime($f), $backups));
            $checks[] = $latest === null && $production
                ? SystemCheck::warning('Daten', 'Sicherung vor dem Start', 'Noch keine Sicherung in storage/app/backups (entsteht beim nächsten Start des Containers).')
                : SystemCheck::ok('Daten', 'Sicherung vor dem Start', $latest === null ? '' : 'zuletzt '.date('d.m.Y H:i', $latest));
        }

        // Sicherung ausser Haus (#197): Stand des Dienstes «backup»
        $offsite = storage_path('app/backups/sicherung.json');
        if (is_file($offsite)) {
            $o = json_decode((string) file_get_contents($offsite), true);
            $am = is_array($o) ? strtotime((string) ($o['am'] ?? '')) : false;
            $failed = ! is_array($o) || ($o['ergebnis'] ?? '') !== 'ok';
            $stale = $am === false || time() - $am > 2 * 86400;
            $checks[] = match (true) {
                $failed => SystemCheck::error('Daten', 'Sicherung ausser Haus', 'Letzte Sicherung fehlgeschlagen; Einzelheiten im Protokoll des Dienstes «backup».'),
                $stale => SystemCheck::warning('Daten', 'Sicherung ausser Haus', 'Letzte Sicherung älter als zwei Tage.'),
                default => SystemCheck::ok('Daten', 'Sicherung ausser Haus', 'zuletzt '.date('d.m.Y H:i', (int) $am)),
            };
        } else {
            $checks[] = SystemCheck::ok('Daten', 'Sicherung ausser Haus', 'nicht über den Dienst «backup» eingerichtet (z. B. Sicherung durch den Betrieb)');
        }

        // Paare: beide oder keiner
        foreach ([
            'Spam-Schutz (Turnstile)' => ['eduksx.spam.turnstile.site_key', 'eduksx.spam.turnstile.secret'],
            'Anmeldung mit Microsoft' => ['services.microsoft.client_id', 'services.microsoft.client_secret'],
        ] as $label => [$a, $b]) {
            $hasA = (string) config($a) !== '';
            $hasB = (string) config($b) !== '';
            $checks[] = $hasA === $hasB
                ? SystemCheck::ok('Dienste', $label, $hasA ? 'eingeschaltet' : 'aus')
                : SystemCheck::warning('Dienste', $label, 'Nur einer der beiden Werte ist gesetzt – der Dienst bleibt aus.');
        }

        array_push($checks, ...self::ident());

        // Zurücksetzen des zweiten Faktors durch die Verwaltung (#894, ZF7): ohne Funktionsadresse nur auf dem Server
        $contact = filter_var(config('eduksx.account_management.contact'), FILTER_VALIDATE_EMAIL) !== false;
        $checks[] = $contact
            ? SystemCheck::ok('Dienste', 'Zweiten Faktor zurücksetzen', 'Funktionsadresse gesetzt')
            : SystemCheck::warning('Dienste', 'Zweiten Faktor zurücksetzen', 'EDUKSX_ACCOUNT_CONTACT fehlt: Unter «Benutzer» lässt sich kein zweiter Faktor zurücksetzen, nur auf dem Server. Überfällige Überprüfungen einer eingeschränkten Bearbeitung meldet niemand.');

        // Testkonten der Anleitung (#671): nur auf test, nie auf dem Master (prod)
        $token = (string) config('glossary.doku_login_token');
        $name = 'Testkonten Anleitung (GLOSSARY_DOKU_LOGIN_TOKEN)';
        $checks[] = match (true) {
            $token === '' => SystemCheck::ok('Dienste', $name, 'aus'),
            config('glossary.sync_role') === 'master' => SystemCheck::error('Dienste', $name, 'Nur auf test setzen – auf dem Master ist die Anmeldung gesperrt.'),
            strlen($token) < 32 => SystemCheck::warning('Dienste', $name, 'Mindestens 32 zufällige Zeichen verwenden.'),
            default => SystemCheck::ok('Dienste', $name, 'eingeschaltet'),
        };

        // Rechte (#682): Rollenmodell, Rückweg (Auflage 69), lokaler Betrieb in Produktion
        foreach (CoreAccess::checks() as $check) {
            $checks[] = match ($check['status']) {
                'fehler' => SystemCheck::error('Rechte', $check['pruefung'], $check['hinweis']),
                'warnung' => SystemCheck::warning('Rechte', $check['pruefung'], $check['hinweis']),
                default => SystemCheck::ok('Rechte', $check['pruefung'], $check['hinweis']),
            };
        }

        return $checks;
    }

    /**
     * Rollen aus EduKSX-Ident (#186): Was fehlt, damit der Schalter wirkt, und was der Core im Betrieb noch verlangt.
     *
     * @return list<SystemCheck>
     */
    private static function identRoles(): array
    {
        $name = 'Rollen aus EduKSX-Ident';
        if (! config('glossary.ident.roles')) {
            return [SystemCheck::ok('Dienste', $name, 'aus')];
        }
        if (! IdentRoles::enabled()) {
            $missing = array_keys(array_filter([
                'die Anmeldung mit EduKSX-Ident' => ! Federation::enabled(),
                'GLOSSARY_ACCESS_CORE' => ! CoreAccess::requested(),
                'EDUKSX_IDENT_URL (https-Adresse)' => ! str_starts_with((string) config('glossary.ident.url'), 'https://'),
                'EDUKSX_IDENT_TOKEN' => ! config('glossary.ident.has_token'),
            ]));

            return [SystemCheck::error('Dienste', $name, 'GLOSSARY_IDENT_ROLLEN ist gesetzt, wirkt aber nicht. Es fehlt: '.($missing !== [] ? implode(', ', $missing) : 'eine gültige Einrichtung des Anmeldedienstes').'.')];
        }
        $checks = [AccessState::besideRefused()
            ? SystemCheck::error('Dienste', $name, 'Lokale Rollen gelten nicht, solange für den Betrieb etwas fehlt: '.implode('; ', AccessState::besideProblems()).'.')
            : SystemCheck::ok('Dienste', $name, 'eingeschaltet')];
        $claims = ProfileClaims::misconfiguration(Federation::provider(IdentLogin::PROVIDER));
        if ($claims !== null) {
            $checks[] = SystemCheck::error('Dienste', $name, 'Niemand kann sich über EduKSX-Ident anmelden. '.$claims);
        }
        $waiting = Organization::query()->whereNotNull('platform_id')->pluck('id')->filter(fn ($id): bool => IdentTransitions::ledSince((string) $id) === null)->count();
        if ($waiting > 0) {
            $checks[] = SystemCheck::warning('Dienste', 'Zuordnung zu EduKSX-Ident unvollständig', $waiting.': vor dem Einschalten zugeordnet. `glossary:plattform-id` für diese Organisationen nochmals ausführen, damit eigene Aufgaben dort ruhen.');
        }
        $orphaned = Organization::query()->whereNull('platform_id')->whereDoesntHave('members', fn ($q) => $q->effectiveAdmins())->count();
        if ($orphaned > 0) {
            $checks[] = SystemCheck::warning('Dienste', 'Organisationen ohne Organisations-Admin', $orphaned.': Die Organisations-Admins sind mit EduKSX-Ident verknüpft, ihre Aufgabe im Glossary ruht. Die Organisation lässt sich zurzeit nicht verwalten.');
        }

        $unknown = Category::query()->whereNotNull('sponsor_id')->distinct()->pluck('sponsor_id')
            ->filter(fn ($id): bool => ($sponsor = User::query()->find((string) $id)) !== null && IdentRoles::linked($sponsor))->count();
        if ($unknown > 0) {
            $checks[] = SystemCheck::warning('Dienste', 'Patenschaften verknüpfter Konten', $unknown.': Ob diese Paten Begriffe bearbeiten dürfen, ist nur in ihrer Sitzung über EduKSX-Ident bekannt. Sie erhalten keine Hinweise auf fällige Prüfungen.');
        }
        if (trim((string) config('glossary.operations_email', '')) === '') {
            $checks[] = SystemCheck::warning('Dienste', 'Postfach des Plattformbetriebs', 'GLOSSARY_BETRIEB_EMAIL fehlt. Meldungen zu Servicekonten ohne verantwortliche Person erreichen sonst nur Konten mit lokaler Betriebsrolle.');
        }

        return $checks;
    }

    /** Dienste mit Zugriffstoken von EduKSX-Ident (#188): was fehlt, damit der Schalter wirkt. */
    private static function identServices(): SystemCheck
    {
        $name = 'Dienste mit Token von EduKSX-Ident';
        if (! IdentServiceTokens::enabled()) {
            return SystemCheck::ok('Dienste', $name, 'aus');
        }
        $problem = IdentServiceTokens::misconfiguration();

        return $problem === null ? SystemCheck::ok('Dienste', $name, 'eingeschaltet') : SystemCheck::error('Dienste', $name, $problem);
    }

    /**
     * Bestandsabgleich mit EduKSX-Ident (#820), Befunde aus dem Core; ohne Befund die Zeit des letzten Laufs in Ortszeit.
     *
     * @return list<SystemCheck>
     */
    private static function reconciliation(): array
    {
        $name = 'Abgleich der Konten mit EduKSX-Ident';
        $last = IdentReconciliation::lastSuccess()?->setTimezone((string) config('app.timezone'))->format('d.m.Y H:i');

        return array_map(fn (array $row): SystemCheck => new SystemCheck('Dienste', $name, $row[0], $row[0] === SystemCheck::OK && $last !== null ? 'Letzter Lauf '.$last.'.' : $row[1]), IdentReconciliation::health());
    }

    /**
     * Anbindung an EduKSX-Ident (#185, #202): Anmeldung, Ereignisse und zurückgehaltene Meldungen, ohne Werte.
     *
     * @return list<SystemCheck>
     */
    private static function ident(): array
    {
        $login = 'Anmeldung mit EduKSX-Ident';
        $events = 'Sperren und Löschungen aus EduKSX-Ident';
        $on = Federation::enabled();
        $missing = [];
        foreach (['EDUKSX_IDENT_ISSUER' => config('glossary.ident.issuer'), 'EDUKSX_IDENT_CLIENT_ID' => config('glossary.ident.client_id')] as $name => $value) {
            if ((string) $value === '') {
                $missing[] = $name;
            }
        }
        if ($on && (string) app(Settings::class)->get('federation.'.IdentLogin::PROVIDER.'.client_secret') === '') {
            $missing[] = 'EDUKSX_FEDERATION_IDENT_SECRET';
        }
        $wrong = $on ? IdentAccountEvents::misconfiguration() : null;
        $checks = [match (true) {
            ! $on && count($missing) === 2 => SystemCheck::ok('Dienste', $login, 'aus'),
            $missing !== [] => SystemCheck::warning('Dienste', $login, 'Es fehlt: '.implode(', ', $missing).'.'),
            $wrong !== null => SystemCheck::error('Dienste', $login, 'Ungültig eingerichtet: Aussteller (https-Adresse) und Client-ID prüfen.'),
            default => SystemCheck::ok('Dienste', $login, 'eingeschaltet'),
        }];

        $links = DB::table(Federation::TABLE)->exists();
        $receiving = config('eduksx.events.keys', []) !== [] && config('eduksx.events.sources', []) !== [];
        $checks[] = match (true) {
            ! $on && $links => SystemCheck::error('Dienste', $events, 'Es bestehen Verknüpfungen, aber die Anmeldung mit EduKSX-Ident ist aus: Sperren und Löschungen werden abgewiesen.'),
            ! $on => SystemCheck::ok('Dienste', $events, 'aus'),
            ! $receiving => SystemCheck::warning('Dienste', $events, 'Kommen nicht an: EDUKSX_EVENTS_KEYS und EDUKSX_EVENTS_SOURCES setzen.'),
            default => SystemCheck::ok('Dienste', $events, 'eingeschaltet'),
        };
        $issuer = rtrim(trim((string) config('glossary.ident.issuer')), '/');
        if ($on && DB::table(Federation::TABLE)->where('issuer', '!=', $issuer)->exists()) {
            $checks[] = SystemCheck::error('Dienste', 'Verknüpfungen mit EduKSX-Ident', 'Es bestehen Verknüpfungen mit einem anderen Aussteller: Für diese Konten wirken Sperren und Löschungen nicht. EDUKSX_IDENT_ISSUER prüfen.');
        }
        if (config('glossary.ident.trial')) {
            $checks[] = IdentLogin::trial()
                ? SystemCheck::warning('Dienste', 'Erprobung mit EduKSX-Ident', 'Eingeschaltet: Ident belegt den zweiten Faktor und gibt ein Refresh-Token aus. Nur auf test und nur mit erfundenen Personen.')
                : SystemCheck::error('Dienste', 'Erprobung mit EduKSX-Ident', 'EDUKSX_IDENT_ERPROBUNG ist gesetzt, wirkt aber nur auf test (Anmeldedienst von test und GLOSSARY_SYNC_ROLE=test). Bitte entfernen.');
        }
        array_push($checks, ...self::reconciliation(), ...self::identRoles());
        $checks[] = self::identServices();
        $refused = IdentRoles::enabled() ? DB::table('security_events')->where('action', 'login.failed')->where('occurred_at', '>=', now('UTC')->subDays(30)->toDateTimeString())
            ->whereLike('details', '%"'.NewAccount::NO_EMAIL_REASON.'"%')->count() : 0;
        if ($refused > 0) {
            $checks[] = SystemCheck::warning('Dienste', 'Erste Anmeldungen ohne Konto', $refused.' in den letzten 30 Tagen, meist weil EduKSX-Ident keine bestätigte E-Mail-Adresse nennt. Bitte mit der Schule bzw. dem Betrieb von EduKSX-Ident klären.');
        }
        $reviews = ProcessingRestriction::reviewsDue()->count();
        if ($reviews > 0) {
            $text = $reviews.' Überprüfung(en) fällig. Aufheben oder ein neues Datum setzen: php artisan glossary:einschraenken. Die Konten sind unter «Benutzer» gekennzeichnet.';
            $checks[] = ProcessingRestriction::reviewsDue(ProcessingRestriction::OVERDUE_DAYS)->exists()
                ? SystemCheck::error('Dienste', 'Eingeschränkte Bearbeitung', $text.' Mindestens eine ist seit über '.ProcessingRestriction::OVERDUE_DAYS.' Tagen überfällig.')
                : SystemCheck::warning('Dienste', 'Eingeschränkte Bearbeitung', $text);
        }
        $held = count(IdentHeld::open());
        if ($held > 0) {
            $checks[] = SystemCheck::error('Dienste', 'Zurückgehaltene Meldungen aus EduKSX-Ident', $held.' Konto bzw. Konten: Eine Schutzregel verhindert die Sperre oder Löschung. Die Konten sind unter «Benutzer» gekennzeichnet.');
        }

        return $checks;
    }
}
