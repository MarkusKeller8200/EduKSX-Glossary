<?php

namespace App\Console\Commands;

use App\Access\DokuZugang;
use App\Access\RoleManager;
use App\Models\Role;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Testkonten für die Bildschirmfotos der Anleitung anlegen oder entfernen (#671, E7). Nur mit
 * GLOSSARY_DOKU_LOGIN_TOKEN (test). Passwort und Schlüssel des zweiten Faktors sind zufällig und werden nie
 * ausgegeben; angemeldet wird nur über den Token (DokuZugang).
 */
class DokuKonten extends Command
{
    protected $signature = 'glossary:doku-konten {--entfernen : Testkonten löschen}';

    protected $description = 'Testkonten für die Bildschirmfotos der Anleitung (nur mit GLOSSARY_DOKU_LOGIN_TOKEN)';

    public function handle(RoleManager $roles): int
    {
        if ($this->option('entfernen')) {
            $n = 0;
            foreach (array_keys(DokuZugang::KONTEN) as $rolle) {
                $user = User::query()->where('email', DokuZugang::email($rolle))->first();
                if ($user !== null) {
                    // bewusst ohne Löschregister (P11 Auflage 64): erfundene Testkonten, keine Personendaten
                    $user->delete();
                    $n++;
                }
            }
            $this->info("{$n} Testkonten entfernt.");

            return self::SUCCESS;
        }
        if (! DokuZugang::enabled()) {
            $this->error('GLOSSARY_DOKU_LOGIN_TOKEN ist nicht gesetzt – Testkonten nur auf test.');

            return self::FAILURE;
        }
        foreach (DokuZugang::KONTEN as $rolle => [$key, $name]) {
            $user = User::query()->firstOrNew(['email' => DokuZugang::email($rolle)]);
            [$first, $last] = explode(' ', $name, 2);
            $user->fill(['first_name' => $first, 'last_name' => $last, 'password' => Str::password(40)])->save();
            $user->forceFill([
                'status' => 'active',
                'two_factor_secret' => Totp::secret(),
                'two_factor_confirmed_at' => now(),
                'two_factor_recovery_codes' => null,
                // Dialoge, die sonst auf jedem Bild stünden, als beantwortet
                'privacy_notice_version' => (string) config('glossary.privacy_version'),
                'privacy_notice_acknowledged_at' => now(),
                'news_answered_at' => now(),
                'has_news_opt_in' => false,
            ])->save();
            $roles->assign(null, $user, Role::byKey($key));
            $this->line("{$user->email} ({$key})");
        }
        $this->info('Testkonten bereit.');

        return self::SUCCESS;
    }
}
