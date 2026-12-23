<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Auflage 75 (#682): Bei eingeschaltetem Rollenmodell aus Core prüft keine Stelle eine Rolle am Gate vorbei. Codesuche:
 * keine Prüfung über einen Rollennamen (`hasRole(`), kein `Gate::before`/`Gate::after`, jede Definition eines Gates
 * entscheidet über `CoreAccess`, und die Rollenschlüssel des Glossary (`roleKeys()`) liest nur, wer in der Liste unten
 * mit Grund steht. Rechte (`hasPermission()`, `permissions()`) laufen über `User::permissions()` und damit über
 * `CoreAccess::permissionsOf()`.
 */
class RechteCodesucheTest extends TestCase
{
    /** Dokumentierte Ausnahmen: lesen die Rollen des Glossary, entscheiden aber kein Recht ausser den Grundrechten. */
    private const ROLE_KEYS_ALLOWED = [
        'app/Access/RoleDisplay.php' => 'Anzeige in Kopfzeile und «Mein Konto»; eingeschaltet aus CoreAccess::rolesInEffect()',
        'app/Access/RoleManager.php' => 'ändert die Rollen selbst; eingeschaltet nur noch Rollen mit Grundrechten',
        'app/Access/RoleRequests.php' => 'Bewerbung als Moderator/in: wer schon die Rolle hat, bewirbt sich nicht',
        'app/Glossary/Journal.php' => 'Art des Akteurs im Journal (Anzeige)',
        'app/Http/Controllers/AccountController.php' => 'Anzeige «Mein Konto»',
        'app/Http/Controllers/Admin/RoleController.php' => 'Anzeige der Rollenseite',
        'app/Http/Controllers/Admin/UserController.php' => 'Anzeige und Rollen setzen über den RoleManager',
        'app/Http/Controllers/PageController.php' => 'Reiter der Hilfe (Anzeige)',
        'app/Models/User.php' => 'Grundrechte aus den Rollen (S4); eingeschaltet übrige Rechte nur aus CoreAccess',
        'app/Organizations/OrganizationService.php' => 'alte Rolle «Organisations-Admin»; eingeschaltet übersprungen',
    ];

    public function test_keine_rollenpruefung_am_gate_vorbei(): void
    {
        $root = dirname(__DIR__, 2);
        $roleKeys = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app')) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = substr($file->getPathname(), strlen($root) + 1);
            $code = (string) file_get_contents($file->getPathname());
            $this->assertStringNotContainsString('hasRole(', $code, $path);
            $this->assertDoesNotMatchRegularExpression('/Gate::(before|after)\s*\(/', $code, $path);
            if (str_contains($code, 'Gate::define(')) {
                $this->assertStringContainsString('CoreAccess', $code, "{$path}: Gate ohne Weg über CoreAccess");
            }
            if (str_contains($code, 'roleKeys()')) {
                $roleKeys[] = $path;
            }
        }
        sort($roleKeys);
        $allowed = array_keys(self::ROLE_KEYS_ALLOWED);
        sort($allowed);
        $this->assertSame([], array_values(array_diff($roleKeys, $allowed)), 'Neue Stelle liest Rollen: Grund in ROLE_KEYS_ALLOWED eintragen oder über das Recht prüfen');
    }

    public function test_rechte_des_kontos_laufen_ueber_core_access(): void
    {
        $user = (string) file_get_contents(dirname(__DIR__, 2).'/app/Models/User.php');
        $this->assertStringContainsString('CoreAccess::permissionsOf($this)', $user);
        $this->assertStringContainsString('CoreAccess::isOperator($this)', $user);
        $provider = (string) file_get_contents(dirname(__DIR__, 2).'/app/Providers/AppServiceProvider.php');
        $this->assertStringContainsString('CoreAccess::allows($user, $permission)', $provider);
    }
}
