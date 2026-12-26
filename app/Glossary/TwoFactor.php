<?php

namespace App\Glossary;

use App\Access\Audit;
use App\Models\User;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\Totp;

/**
 * Zweiter Faktor für lokale Konten (#11): einrichten, bestätigen, prüfen, Wiederherstellungscodes, zurücksetzen.
 * Schlüssel verschlüsselt (Model-Cast), Wiederherstellungscodes nur als Hash, jeder Code nur einmal gültig.
 * Codes und Wiederherstellungscodes kommen aus Core (`Auth\Totp`, `Auth\RecoveryCodes`, #692); der Ablauf mit
 * Speichern und Protokoll bleibt hier.
 */
final class TwoFactor
{
    /** Neuen (noch unbestätigten) Schlüssel erzeugen; ersetzt einen früheren unbestätigten. */
    public function start(User $user): string
    {
        $secret = Totp::secret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
        ])->save();

        return $secret;
    }

    /**
     * Ersten Code prüfen und bestätigen; gibt die Wiederherstellungscodes im Klartext zurück (nur dieses eine Mal).
     *
     * @return list<string>|null null = Code falsch
     */
    public function confirm(User $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $this->verifyTotp($user, $code) === false) {
            return null;
        }
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->newRecoveryCodes($user);
    }

    /**
     * Neuen Schlüssel mit seinem ersten Code übernehmen, für die Seite hinter dem Link nach dem Zurücksetzen (#894). Bei falschem Code bleibt
     * nichts gespeichert, wenn die aufrufende Transaktion abbricht.
     *
     * @return list<string>|null null = Code falsch
     */
    public function confirmSecret(User $user, #[\SensitiveParameter] string $secret, string $code): ?array
    {
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();

        return $this->confirm($user, $code);
    }

    /** Code aus der App oder Wiederherstellungscode prüfen (Wiederherstellungscode wird verbraucht). */
    public function check(User $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }
        if ($this->verifyTotp($user, $code)) {
            return true;
        }

        $remaining = RecoveryCodes::use($code, $user->two_factor_recovery_codes ?? []);
        if ($remaining === null) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $remaining])->save();
        Audit::log($user, $user, 'mfa.recovery_used', ['remaining' => count($remaining)]);

        return true;
    }

    /**
     * Neue Wiederherstellungscodes (alte werden ungültig).
     *
     * @return list<string>
     */
    public function newRecoveryCodes(User $user): array
    {
        ['plain' => $plain, 'hashes' => $hashes] = RecoveryCodes::generate();
        $user->forceFill(['two_factor_recovery_codes' => $hashes])->save();

        return $plain;
    }

    /** Zweiten Faktor entfernen (z. B. Handy verloren); beim nächsten Login wird er neu eingerichtet. */
    public function reset(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    private function verifyTotp(User $user, string $code): bool
    {
        $step = Totp::verify((string) $user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }
}
