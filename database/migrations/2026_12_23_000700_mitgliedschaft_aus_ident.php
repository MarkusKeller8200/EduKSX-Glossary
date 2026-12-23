<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;

/**
 * Herkunft einer Mitgliedschaft (#186, Auflage 133): `ident`, wenn sie aus einer Anmeldung mit EduKSX-Ident stammt.
 *
 * abwaertskompatibel: erlaubt nur einen Wert mehr; die Vorversion schreibt ihn nie und liest ihn wie jeden anderen.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::replaceChecks('organization_members', [
            'organization_members_joined_via_check' => "\"joined_via\" is null or \"joined_via\" in ('invitation', 'registration', 'domain', 'founded', 'admin', 'ident')",
        ]);
    }

    public function down(): void
    {
        // Zeilen mit `ident` bleiben gültig: Die Regel bleibt.
    }
};
