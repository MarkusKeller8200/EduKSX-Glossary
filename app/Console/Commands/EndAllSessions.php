<?php

namespace App\Console\Commands;

use App\Access\RoleManager;
use App\Access\SecurityEvents;
use App\Access\Sso\IdentSessions;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Notfall (#774): alle Sitzungen dieser Instanz beenden, damit sich alle neu anmelden, z. B. nach einer befristeten
 * Umleitung über einen externen Schutzdienst (MarKusSX-Operation, KONZEPT-PLATTFORM E40). Ohne `--ausfuehren` nur
 * Vorschau. Ausgabe und Protokoll nennen nur Anzahlen, keine Konten. Ablauf: DEPLOY.md «Alle Sitzungen beenden».
 */
class EndAllSessions extends Command
{
    private const REVOKE_SECONDS = 120;

    protected $signature = 'glossary:sitzungen-beenden
        {--ausfuehren : Sitzungen beenden (ohne: nur Vorschau)}
        {--grund= : Begründung für das Protokoll, z. B. Vorfallnummer (keine Namen oder Adressen)}';

    protected $description = 'Notfall: alle Sitzungen beenden, alle melden sich neu an (Vorschau, dann ausführen)';

    public function handle(): int
    {
        if (config('session.driver') !== 'database') {
            $this->error('Geht nur mit Sitzungen in der Datenbank (SESSION_DRIVER=database). Es wurde nichts beendet.');

            return self::FAILURE;
        }

        if (! $this->option('ausfuehren')) {
            $total = $this->sessions()->count();
            $signedIn = $this->sessions()->whereNotNull('user_id')->count();
            $this->line("{$total} Sitzungen, davon {$signedIn} angemeldet.");
            $this->line('Vorschau ohne Änderung. Ausführen mit --ausfuehren --grund="…".');

            return self::SUCCESS;
        }
        $reason = trim((string) $this->option('grund'));
        if ($reason === '') {
            $this->error('Bitte --grund angeben (z. B. Vorfallnummer, keine Namen oder Adressen).');

            return self::FAILURE;
        }

        // auch Sitzungen ohne Konto: darin kann eine Anmeldung vor dem zweiten Faktor stehen. Zuerst beenden, dann
        // protokollieren: Scheitert das Protokoll, sind die Sitzungen trotzdem weg.
        ['ended' => $ended, 'handles' => $handles] = IdentSessions::endAll();
        User::query()->whereNotNull('remember_token')->toBase()->update(['remember_token' => null]);
        // offene Passwort-Links ebenso: Ein mitgelesener Link gäbe sonst bis zu 60 Minuten lang Zugang (Auflage 88)
        DB::table((string) config('auth.passwords.users.table', 'password_reset_tokens'))->delete();
        SecurityEvents::record(null, null, 'system.sessions_ended', ['count' => $ended], 'ok', RoleManager::SERVER.': '.mb_substr($reason, 0, 100));
        $this->info("{$ended} Sitzungen beendet, offene Passwort-Links ungültig. Alle müssen sich neu anmelden.");
        if ($handles !== []) {
            // zuletzt: Antwortet Ident nicht, ist hier schon alles beendet (Auflagen 88, 132)
            $left = IdentSessions::revokeAll($handles, self::REVOKE_SECONDS);
            $left === 0
                ? $this->line('Token bei EduKSX-Ident widerrufen.')
                : $this->warn("{$left} Token bei EduKSX-Ident nicht mehr widerrufen (Zeit abgelaufen); sie laufen dort von selbst ab.");
        }

        return self::SUCCESS;
    }

    private function sessions(): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));
    }
}
