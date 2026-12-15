<?php

namespace App\Access;

use App\Models\Role;
use App\Models\User;

/**
 * Testkonten für die Bildschirmfotos der Anleitung (#671, docs/KONZEPT-DOKU.md E7). Nur wo
 * GLOSSARY_DOKU_LOGIN_TOKEN gesetzt ist (test), sonst gibt es weder Konten noch Anmeldung. Die Konten haben Adressen
 * unter der reservierten Domain doku.example (nie zustellbar), erfundene Namen und einen zweiten Faktor, dessen
 * Schlüssel niemand kennt: anmelden lässt sich nur über POST /doku/anmelden mit dem Token, nie mit Passwort und Code.
 */
final class DokuZugang
{
    public const DOMAIN = 'doku.example';

    /** Rolle in der Anfrage → Rollenschlüssel und Anzeigename des Kontos. */
    public const KONTEN = [
        'benutzer' => [Role::USER, 'Doku Benutzer'],
        'moderator' => [Role::MODERATOR, 'Doku Moderation'],
        'admin' => [Role::ADMIN, 'Doku Administration'],
    ];

    /** Nur mit Token und nie auf dem Master (prod), auch wenn der Token dort versehentlich gesetzt ist. */
    public static function enabled(): bool
    {
        return self::token() !== '' && config('glossary.sync_role') !== 'master';
    }

    public static function token(): string
    {
        return (string) config('glossary.doku_login_token', '');
    }

    public static function email(string $rolle): string
    {
        return "doku-{$rolle}@".self::DOMAIN;
    }

    /** Token prüfen (zeitkonstant); ohne Token nie gültig. */
    public static function check(?string $token): bool
    {
        return self::enabled() && is_string($token) && hash_equals(self::token(), $token);
    }

    /** Testkonto zu einer Rolle, nur aktive Konten unter doku.example. */
    public static function account(string $rolle): ?User
    {
        if (! array_key_exists($rolle, self::KONTEN)) {
            return null;
        }
        $user = User::query()->where('email', self::email($rolle))->first();

        return $user !== null && $user->isActive() && str_ends_with($user->email, '@'.self::DOMAIN) ? $user : null;
    }
}
