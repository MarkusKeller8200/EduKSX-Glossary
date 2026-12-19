<?php

namespace App\Support;

use App\Access\CoreAccess;
use EduKSX\Core\System\SystemCheck;
use EduKSX\Core\System\SystemChecks;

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
}
