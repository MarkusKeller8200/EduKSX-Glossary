<?php

namespace App\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Empfänger der Mails an die Benutzerverwaltung (neue Bewerbung, gemeldete Organisation): aktive Konten, deren lokale Rollen
 * das Recht «manage-users» geben. Ruhende Rollen zählen nicht (EduKSX-Architektur KONZEPT-ROLLEN §8h MX14). Wer das Recht nur
 * über EduKSX-Ident hat, ist ohne eigene Sitzung nicht bekannt: Bleibt niemand, geht die Mail an die Adresse des Betriebs.
 */
final class ManagerRecipients
{
    private const PERMISSION = 'manage-users';

    /** @return list<string> E-Mail-Adressen der Konten, die entscheiden dürfen */
    public static function accounts(User $except): array
    {
        return array_values(User::query()->where('status', 'active')->whereKeyNot($except->id)->whereIn('id', self::candidates())->get()
            ->filter(fn (User $user): bool => ! CoreAccess::active() || in_array(self::PERMISSION, CoreAccess::localPermissionsOf($user), true))
            ->map(fn (User $user): string => $user->email)->all());
    }

    /** Adresse des Betriebs (`GLOSSARY_BETRIEB_EMAIL`) als Ersatz; null ohne gültige Adresse, dann steht eine Warnung im Log. */
    public static function fallback(string $subject): ?string
    {
        $address = trim((string) config('glossary.operations_email', ''));
        if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
            return $address;
        }
        Log::warning('Mail «'.$subject.'» nicht versendet: niemand mit lokaler Rolle der Benutzerverwaltung und GLOSSARY_BETRIEB_EMAIL fehlt');

        return null;
    }

    /** @return list<string> */
    private static function candidates(): array
    {
        $ids = CoreAccess::active()
            ? DB::table('access_platform_assignments')->select('subject')->union(DB::table('access_assignments')->select('subject'))->pluck('subject')
            : DB::table('user_roles')->whereIn('role_id', DB::table('role_permissions')->where('permission', self::PERMISSION)->select('role_id'))->distinct()->pluck('user_id');

        return array_values($ids->map(strval(...))->filter(fn (string $id): bool => Str::isUuid($id))->all());
    }
}
