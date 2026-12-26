<?php

namespace App\Support;

use App\Access\Audit;
use App\Models\User;
use EduKSX\Core\Settings\Settings as CoreSettings;
use EduKSX\Core\Settings\SettingSource;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Allgemeine Einstellungen (#106, Entscheid 08.11.2026): Werte, die in der Administration einstellbar sind. Vorgabe
 * aus der Konfiguration bzw. .env; gespeichert werden nur Abweichungen (Tabelle settings). Ändern nur mit Recht
 * «settings» (systemkritisch). Geheimnisse, Build-Angaben und die Version der Datenschutzerklärung bleiben ausserhalb.
 *
 * Seit #523 nutzt das Glossary den Baustein von eduksx/core (`EduKSX\Core\Settings\Settings`, KONZEPT-STACK ST5):
 * Vorrang Umgebung → Administration → Vorgabe, Historie in `data_changes`. Diese Klasse bleibt die Schnittstelle im
 * Glossary und schreibt jede Änderung zusätzlich als «settings.changed» ins Audit (Ansicht in der Administration).
 */
final class Settings
{
    /**
     * Schlüssel → Definition (Gruppe, Bezeichnung, Hinweis, Typ, Grenzen) im Format von eduksx/core
     * (`SettingDefinition`); «Besitzer/Repository» ist ein Text mit Muster (#523).
     *
     * `env`: Variable der Umgebung mit Vorrang – ist sie gesetzt, ist die Einstellung in der Administration gesperrt (#366).
     * `input`: Art des Eingabefelds in der Administration, wenn sie sich nicht aus dem Typ ergibt (Datum mit Uhrzeit).
     * Typ `secret`: verschlüsselt gespeichert (APP_KEY), nie angezeigt; setzen nur über setSecret().
     *
     * @var array<string, array{group: string, label: string, hint: string, type: 'int'|'bool'|'url'|'choice'|'secret'|'text'|'email', min?: int, max?: int, unit?: string, options?: array<string, string>, env?: string, pattern?: string, pattern_hint?: string, input?: string}>
     */
    public const DEFINITIONS = [
        'retention.inactive_months' => ['group' => 'Löschfristen', 'label' => 'Inaktive Community-Konten löschen nach', 'hint' => 'Ohne Anmeldung; vorher kommt ein Hinweis per Mail.', 'type' => 'int', 'min' => 6, 'max' => 60, 'unit' => 'Monaten'],
        'retention.notice_days' => ['group' => 'Löschfristen', 'label' => 'Hinweis vor der Löschung', 'hint' => 'Tage zwischen Hinweis und Löschung.', 'type' => 'int', 'min' => 7, 'max' => 90, 'unit' => 'Tage'],
        'retention.account_deletion_days' => ['group' => 'Löschfristen', 'label' => 'Durch die Verwaltung gelöschte Konten endgültig löschen nach', 'hint' => 'Bis dahin gesperrt und durch Super-Admins wiederherstellbar.', 'type' => 'int', 'min' => 7, 'max' => 90, 'unit' => 'Tagen'],
        'retention.audit_years' => ['group' => 'Löschfristen', 'label' => 'Audit-Protokoll aufbewahren', 'hint' => 'Danach werden Einträge gelöscht. Höchstfrist der Plattform: 1 Jahr.', 'type' => 'int', 'min' => 1, 'max' => 1, 'unit' => 'Jahre'],
        'retention.proposal_months' => ['group' => 'Löschfristen', 'label' => 'Vorschläge mit Personenbezug', 'hint' => 'Nach Abschluss; danach ohne Personenbezug («Community»).', 'type' => 'int', 'min' => 6, 'max' => 60, 'unit' => 'Monate'],
        'source_check.months' => ['group' => 'Quellenprüfung', 'label' => 'Wiedervorlage der Herkunft nach', 'hint' => 'Seite «Prüfung»: Herkunft nie oder vor dieser Zeit geprüft.', 'type' => 'int', 'min' => 1, 'max' => 60, 'unit' => 'Monaten'],
        // Passwortregeln aus eduksx/core (#695): Schlüssel von Core, Vorgabe aus (AN5); GLOSSARY_PASSWORD_CHECK_EXTERNAL hat Vorrang
        'auth.password_breach_check' => ['group' => 'Konten', 'label' => 'Passwörter mit bekannten Lecks abgleichen', 'hint' => 'Prüft neue Passwörter beim externen Dienst «Have I Been Pwned» (übermittelt werden nur die ersten 5 Zeichen des SHA-1-Hashes). Vorgabe aus.', 'type' => 'bool', 'env' => 'GLOSSARY_PASSWORD_CHECK_EXTERNAL'],
        // Grundrechte (Architektur RO12 GK8, GK9): für alle Konten abschaltbar, Mengengrenzen je Konto
        'rights.propose' => ['group' => 'Grundrechte', 'label' => 'Vorschläge einreichen', 'hint' => 'Aus = niemand reicht Vorschläge ein, auch keine Servicekonten. Wirkt sofort, auch in laufenden Sitzungen.', 'type' => 'bool'],
        'rights.export' => ['group' => 'Grundrechte', 'label' => 'Exportieren', 'hint' => 'Aus = kein Export veröffentlichter Begriffe für angemeldete Konten (die Redaktion exportiert in der Administration).', 'type' => 'bool'],
        'rights.personal_display' => ['group' => 'Grundrechte', 'label' => 'Eigene Darstellung', 'hint' => 'Aus = keine persönliche Darstellung der Begriffe; gespeicherte Angaben bleiben, werden aber nicht angezeigt.', 'type' => 'bool'],
        'limits.proposals_per_day' => ['group' => 'Grundrechte', 'label' => 'Vorschläge je Konto und Tag', 'hint' => 'Mehr weist das Glossary ab; die erste Überschreitung steht im Sicherheitsprotokoll.', 'type' => 'int', 'min' => 1, 'max' => 500, 'unit' => 'Vorschläge'],
        'limits.exports_per_day' => ['group' => 'Grundrechte', 'label' => 'Exporte je Konto und Tag', 'hint' => 'Mehr weist das Glossary ab; die erste Überschreitung steht im Sicherheitsprotokoll.', 'type' => 'int', 'min' => 1, 'max' => 1000, 'unit' => 'Exporte'],
        'organizations.refound_days' => ['group' => 'Organisationen', 'label' => 'Sperrfrist für eine neue Gründung', 'hint' => 'Wer eine selbst gegründete Organisation gelöscht hat, kann erst nach dieser Frist wieder eine gründen (RO14 SG2). 0 = sofort.', 'type' => 'int', 'min' => 0, 'max' => 365, 'unit' => 'Tage'],
        'registration.open' => ['group' => 'Konten', 'label' => 'Registrierung offen', 'hint' => 'Neue Konten selbst anlegen (mit E-Mail oder Microsoft). Wirkt nur mit eingerichtetem Versand (Systemseite); «Passwort vergessen» und Einladungen gehen unabhängig davon.', 'type' => 'bool'],
        'publish.four_eyes' => ['group' => 'Freigabe', 'label' => 'Vier-Augen-Prinzip', 'hint' => 'Freigeben nicht durch die Person der letzten Änderung. Gilt für «Veröffentlichen»; Zusammenführen und Wiederherstellen sind ausgenommen.', 'type' => 'bool'],
        'privacy.draft_notice' => ['group' => 'Hinweise und Links', 'label' => 'Hinweis «Datenschutzerklärung im Entwurf»', 'hint' => 'Auf /datenschutz, bis die Erklärung juristisch geprüft ist (#66).', 'type' => 'bool'],
        'links.github_repo' => ['group' => 'Hinweise und Links', 'label' => 'GitHub-Repository für «Fehler melden»', 'hint' => 'Form «Besitzer/Repository»; leer blendet den Link aus.', 'type' => 'text', 'max' => 200, 'pattern' => self::REPO_PATTERN, 'pattern_hint' => 'Form «Besitzer/Repository».'],
        'updates.check' => ['group' => 'Updates', 'label' => 'Auf neue Versionen prüfen', 'hint' => 'Nur wirksam, wenn die Instanz mit EDUKSX_UPDATE_CHECK=true eingerichtet ist (Opt-in). Fragt dann höchstens täglich die öffentlichen Releases auf GitHub ab (nur die Versionsnummer; GitHub sieht die Adresse des Servers) und zeigt einen Hinweis in der Administration.', 'type' => 'bool'],
        'updates.policy' => ['group' => 'Updates', 'label' => 'Automatische Updates', 'hint' => 'Nur mit eingerichtetem Update-Dienst. «Nur Korrekturen» spielt X.Y.Z mit gleicher Haupt- und Nebenversion ein; neue Funktionen nie automatisch über eine Hauptversion.', 'type' => 'choice', 'options' => ['aus' => 'aus', 'korrektur' => 'nur Korrekturen', 'funktion' => 'Korrekturen und neue Funktionen']],
        'updates.window' => ['group' => 'Updates', 'label' => 'Zeitfenster für automatische Updates', 'hint' => 'Stunde, ab der automatische Updates laufen dürfen (Ortszeit), z. B. 3 für 03:00–04:00.', 'type' => 'int', 'min' => 0, 'max' => 23, 'unit' => 'Uhr'],
        'links.source_url' => ['group' => 'Hinweise und Links', 'label' => 'Quellcode der laufenden Version', 'hint' => 'Link «Quellcode (AGPL-3.0)» in der Fusszeile; wer den Code ändert, verweist auf das eigene Repository. Mit https://.', 'type' => 'url', 'env' => 'GLOSSARY_SOURCE_URL'],
        'dump.require_password' => ['group' => 'Betrieb', 'label' => 'Vollständige Dumps nur mit Passwort', 'hint' => 'Administration › System und glossary:dump verlangen ein Passwort (AES-256).', 'type' => 'bool', 'env' => 'GLOSSARY_DUMP_REQUIRE_PASSWORD'],
        'metrics.token' => ['group' => 'Betrieb', 'label' => 'Token für die Metriken (/metrics)', 'hint' => 'Prometheus ruft /metrics mit «Authorization: Bearer <Token>» ab. Ohne Token (oder mit weniger als 32 Zeichen) sind die Metriken aus.', 'type' => 'secret', 'env' => 'GLOSSARY_METRICS_TOKEN'],
        'links.pages_url' => ['group' => 'Hinweise und Links', 'label' => 'Adresse der Lesefassung (GitHub Pages)', 'hint' => 'Mit https://; leer blendet den Link aus.', 'type' => 'url'],
        'links.sponsor_url' => ['group' => 'Hinweise und Links', 'label' => 'Adresse zum Unterstützen (Ko-fi)', 'hint' => 'Link «Ko-fi» in der Fusszeile. Mit https://; leer blendet den Link aus.', 'type' => 'url'],
        // Abgleich mit dem Master (#180, docs/KONZEPT-ABGLEICH.md): nur Rolle «Instanz»
        'abgleich.enabled' => ['group' => 'Abgleich mit dem Master', 'label' => 'Abgleich mit dem öffentlichen Glossary', 'hint' => 'Holt stündlich die veröffentlichten Begriffe des Masters (nur mit der Rolle «Instanz»). Übernommene Begriffe sind hier schreibgeschützt; unter «Abgleich» lassen sie sich aus- und einblenden.', 'type' => 'bool'],
        'abgleich.master_url' => ['group' => 'Abgleich mit dem Master', 'label' => 'Adresse des Masters', 'hint' => 'Mit https://, ohne Pfad.', 'type' => 'url'],
        'abgleich.mode' => ['group' => 'Abgleich mit dem Master', 'label' => 'Neue Begriffe aus dem Master', 'hint' => '«Zuerst prüfen»: neue bleiben ausgeblendet, bis sie unter «Abgleich» eingeblendet werden. Änderungen an übernommenen Begriffen kommen immer direkt.', 'type' => 'choice', 'options' => ['review_new' => 'zuerst prüfen', 'show_new' => 'sofort anzeigen']],
        // Entwicklungs-Sync (#478, DEC-041 A12): Rolle dieser Instanz
        'sync.role' => ['group' => 'Betrieb', 'label' => 'Rolle im Entwicklungs-Sync', 'hint' => '«Master» = öffentliches Glossary (prod), «Test» = Testumgebung, «Entwicklung» = dev (nicht mit APP_ENV=production), «Instanz» = selbst gehostet ohne Entwicklungs-Sync.', 'type' => 'choice', 'options' => ['instance' => 'Instanz', 'master' => 'Master', 'test' => 'Test', 'development' => 'Entwicklung'], 'env' => 'GLOSSARY_SYNC_ROLE'],
        // MCP-Server (#261, DEC-029 O2): öffentlich lesen für KI-Assistenten unter /mcp
        'mcp.enabled' => ['group' => 'Schnittstellen', 'label' => 'MCP-Server für KI-Assistenten', 'hint' => 'Assistenten wie Claude, ChatGPT, Copilot oder Rovo lesen veröffentlichte Begriffe unter /mcp (ohne Anmeldung, 60 Anfragen pro Minute und IP-Adresse). Eingaben werden nicht gespeichert.', 'type' => 'bool', 'env' => 'GLOSSARY_MCP'],
        // Melden aus Erweiterung und Einbindung (#480, DEC-042 M4, M7)
        'candidates.anonymous' => ['group' => 'Melden', 'label' => 'Anonymes Melden aus Erweiterung und Einbindung', 'hint' => 'Killswitch: aus = nur angemeldete Personen melden fehlende Begriffe bzw. falsche Erklärungen. Alles landet zuerst bei der Redaktion (Kandidaten).', 'type' => 'bool'],
        'candidates.blocklist' => ['group' => 'Melden', 'label' => 'Gesperrte Wörter', 'hint' => 'Mit Komma getrennt; solche Meldungen werden ohne Fehlermeldung verworfen.', 'type' => 'text', 'max' => 2000],
        'candidates.origins' => ['group' => 'Melden', 'label' => 'Webseiten mit Einbindung, die melden dürfen', 'hint' => 'Ursprünge mit https://, mit Komma getrennt (z. B. https://www.schule.ch). Die Browser-Erweiterung darf immer.', 'type' => 'text', 'max' => 2000],
        // Banner zur Ankündigung einer Wartung (#907): von Hand, geprüft und ausgewertet in Announcement
        'announcement.enabled' => ['group' => 'Ankündigung', 'label' => 'Banner oben auf jeder Seite anzeigen', 'hint' => 'Zum Beispiel vor einer geplanten Wartung. Braucht Text und Ende; danach verschwindet der Banner von selbst.', 'type' => 'bool'],
        'announcement.text' => ['group' => 'Ankündigung', 'label' => 'Text des Banners', 'hint' => 'Öffentlich sichtbar, z. B. «Am Sonntag von 03:00 bis 05:00 Uhr ist das Glossary wegen Wartung nicht erreichbar.»', 'type' => 'text', 'max' => 300],
        'announcement.from' => ['group' => 'Ankündigung', 'label' => 'Banner anzeigen ab', 'hint' => 'Ortszeit; leer = sofort.', 'type' => 'text', 'pattern' => Announcement::PATTERN, 'pattern_hint' => 'Datum und Uhrzeit angeben.', 'input' => 'datetime-local'],
        'announcement.until' => ['group' => 'Ankündigung', 'label' => 'Banner anzeigen bis', 'hint' => 'Ortszeit, z. B. das Ende der Wartung.', 'type' => 'text', 'pattern' => Announcement::PATTERN, 'pattern_hint' => 'Datum und Uhrzeit angeben.', 'input' => 'datetime-local'],
        // Impressum (#411): je Instanz; leer zeigt die Seite einen Hinweis für die Betreiber
        'imprint.operator' => ['group' => 'Impressum', 'label' => 'Betreiber', 'hint' => 'Name der Person oder Organisation, die diese Instanz betreibt, z. B. «Muster Schule, Schulverwaltung».', 'type' => 'text', 'max' => 150, 'env' => 'GLOSSARY_IMPRESSUM_BETREIBER'],
        'imprint.address' => ['group' => 'Impressum', 'label' => 'Postadresse', 'hint' => 'Strasse, PLZ und Ort.', 'type' => 'text', 'max' => 200, 'env' => 'GLOSSARY_IMPRESSUM_ADRESSE'],
        'imprint.email' => ['group' => 'Impressum', 'label' => 'Kontakt (E-Mail)', 'hint' => 'Allgemeine Anfragen.', 'type' => 'email', 'env' => 'GLOSSARY_IMPRESSUM_EMAIL'],
        'imprint.privacy_email' => ['group' => 'Impressum', 'label' => 'Kontakt Datenschutz (E-Mail)', 'hint' => 'Anfragen zu Personendaten; leer = Kontakt oben.', 'type' => 'email', 'env' => 'GLOSSARY_IMPRESSUM_DATENSCHUTZ'],
        'imprint.register' => ['group' => 'Impressum', 'label' => 'Handelsregister / UID', 'hint' => 'Leer, wenn keine vorhanden.', 'type' => 'text', 'max' => 100, 'env' => 'GLOSSARY_IMPRESSUM_UID'],
        'imprint.content' => ['group' => 'Impressum', 'label' => 'Verantwortlich für den Inhalt', 'hint' => 'Z. B. «Die Community des Glossary; verantwortlich für die Veröffentlichung: …».', 'type' => 'text', 'max' => 300, 'env' => 'GLOSSARY_IMPRESSUM_INHALT'],
    ];

    /** Muster für «Besitzer/Repository» (GitHub). */
    public const REPO_PATTERN = '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#';

    /** Vorgabe aus Konfiguration bzw. .env. */
    public static function default(string $key): mixed
    {
        return match ($key) {
            'retention.inactive_months' => (int) config('glossary.retention.inactive_months', 24),
            'retention.notice_days' => (int) config('glossary.retention.notice_days', 30),
            'retention.audit_years' => (int) config('glossary.retention.audit_years', 1),
            'retention.account_deletion_days' => (int) config('glossary.retention.account_deletion_days', 30),
            'retention.proposal_months' => 24,
            'source_check.months' => 12,
            'publish.four_eyes' => false,
            'auth.password_breach_check' => (bool) config('glossary.password_check_external', false),
            'rights.propose', 'rights.export', 'rights.personal_display' => true,
            'limits.proposals_per_day' => 20,
            'limits.exports_per_day' => 100,
            'organizations.refound_days' => 90,
            'registration.open' => (bool) config('glossary.registration_open', false),
            'privacy.draft_notice' => (bool) config('glossary.privacy_draft', false),
            'links.github_repo' => (string) config('glossary.github_repo', ''),
            'links.pages_url' => (string) config('glossary.pages_url', ''),
            'links.sponsor_url' => (string) config('glossary.sponsor_url', ''),
            'updates.check' => true,
            'updates.policy' => 'korrektur',
            'updates.window' => 3,
            'links.source_url' => (string) config('glossary.source_url', ''),
            'dump.require_password' => (bool) config('glossary.dump_require_password', false),
            'metrics.token' => (string) config('glossary.metrics_token', ''),
            'sync.role' => (string) config('glossary.sync_role', 'instance'),
            'abgleich.enabled' => false,
            'abgleich.master_url' => 'https://glossary.eduksx.ch',
            'abgleich.mode' => 'review_new',
            'candidates.anonymous' => true,
            'mcp.enabled' => (bool) config('glossary.mcp_enabled', false),
            'candidates.blocklist' => '',
            'candidates.origins' => '',
            'announcement.enabled' => false,
            'announcement.text', 'announcement.from', 'announcement.until' => '',
            'imprint.operator' => (string) config('glossary.imprint.operator', ''),
            'imprint.address' => (string) config('glossary.imprint.address', ''),
            'imprint.email' => (string) config('glossary.imprint.email', ''),
            'imprint.privacy_email' => (string) config('glossary.imprint.privacy_email', ''),
            'imprint.register' => (string) config('glossary.imprint.register', ''),
            'imprint.content' => (string) config('glossary.imprint.content', ''),
            default => throw new InvalidArgumentException("Unbekannte Einstellung «{$key}»."),
        };
    }

    /** Definitionen beim Core-Baustein anmelden (AppServiceProvider); Vorgaben bleiben dynamisch (Konfiguration). */
    public static function register(CoreSettings $settings): void
    {
        foreach (self::DEFINITIONS as $key => $definition) {
            $settings->define($key, $definition + ['default' => fn (): mixed => self::default($key)]);
        }
    }

    public static function get(string $key): mixed
    {
        self::known($key);
        // gesperrt: Wert wie bisher aus der Konfiguration (liest dieselbe Umgebungsvariable, auch bei config:cache)
        if (self::core()->locked($key) !== null) {
            return self::default($key);
        }

        return self::core()->get($key);
    }

    /** Name der Umgebungsvariable, wenn sie gesetzt ist und die Einstellung sperrt; sonst null (#366). */
    public static function locked(string $key): ?string
    {
        self::known($key);

        return self::core()->locked($key);
    }

    /** Herkunft des geltenden Werts: Umgebung, Administration oder Vorgabe (#366). */
    public static function source(string $key): string
    {
        self::known($key);

        return match (self::core()->source($key)) {
            SettingSource::Environment => 'Umgebung',
            SettingSource::Administration => 'Administration',
            SettingSource::Default => 'Vorgabe',
        };
    }

    /**
     * Geheimnis setzen oder entfernen (null); verschlüsselt mit APP_KEY, im Protokoll nur «gesetzt» bzw. «entfernt».
     */
    public static function setSecret(User $actor, string $key, ?string $value): void
    {
        if ((self::DEFINITIONS[$key]['type'] ?? null) !== 'secret') {
            throw new InvalidArgumentException("Unbekanntes Geheimnis «{$key}».");
        }
        if (self::locked($key) !== null) {
            throw new InvalidArgumentException('Wird in der Umgebung gesetzt ('.self::locked($key).').');
        }
        $had = self::core()->source($key) === SettingSource::Administration;
        DB::transaction(function () use ($actor, $key, $value, $had): void {
            self::core()->setSecret($key, $value, $actor->id);
            Audit::log($actor, null, 'settings.changed', [
                'key' => $key, 'old' => $had ? 'gesetzt' : '–', 'new' => $value === null || $value === '' ? 'entfernt' : ($had ? 'erneuert' : 'gesetzt'),
            ]);
        });
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function bool(string $key): bool
    {
        return (bool) self::get($key);
    }

    public static function string(string $key): string
    {
        return (string) self::get($key);
    }

    /**
     * Mehrere Werte setzen (gleich der Vorgabe = Eintrag entfernen). Ungültige Werte → Ausnahme, nichts gespeichert.
     * Geheimnisse nur über setSecret(); gesperrte Werte kommen aus der Umgebung und werden übergangen.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> geänderte Schlüssel
     */
    public static function set(User $actor, array $values): array
    {
        foreach (array_keys($values) as $key) {
            self::known($key);
        }
        // Rolle «Entwicklung» nie in production (#478, DEC-041 A12)
        if (($values['sync.role'] ?? null) === 'development' && self::locked('sync.role') === null && app()->environment('production')) {
            throw new InvalidArgumentException('«Entwicklung» ist mit APP_ENV=production nicht erlaubt.');
        }

        // Abgleich nur auf einer Instanz (#180, A1): der Master und die eigenen Umgebungen gleichen nie ab
        if (filter_var($values['abgleich.enabled'] ?? false, FILTER_VALIDATE_BOOL) && ($values['sync.role'] ?? self::get('sync.role')) !== 'instance') {
            throw new InvalidArgumentException('Den Abgleich mit dem Master gibt es nur mit der Rolle «Instanz».');
        }

        Announcement::check($values);

        return DB::transaction(function () use ($actor, $values): array {
            $old = [];
            foreach (array_keys($values) as $key) {
                $old[$key] = self::DEFINITIONS[$key]['type'] === 'secret' ? null : self::get($key);
            }
            $changed = self::core()->set($values, $actor->id);
            foreach ($changed as $key) {
                Audit::log($actor, null, 'settings.changed', ['key' => $key, 'old' => $old[$key], 'new' => self::get($key)]);
            }

            return $changed;
        });
    }

    /** Zwischenspeicher leeren (Tests, nach Änderungen). */
    public static function flush(): void
    {
        self::core()->flush();
    }

    private static function core(): CoreSettings
    {
        return app(CoreSettings::class);
    }

    private static function known(string $key): void
    {
        if (! isset(self::DEFINITIONS[$key])) {
            throw new InvalidArgumentException("Unbekannte Einstellung «{$key}».");
        }
    }
}
