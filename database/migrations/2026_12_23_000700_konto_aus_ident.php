<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konto aus der ersten Anmeldung mit EduKSX-Ident und sein Ende (#185, #186; EduKSX-Architektur KONZEPT-ROLLEN §8j GR8).
 * - `is_from_ident`: Das Konto entstand bei der ersten Anmeldung über Ident; false = eigenes Konto der Person.
 * - `ident_ended_at`: Ident meldet, dass die Person nicht mehr zur Schule gehört; null = keine Meldung offen.
 *
 * abwaertskompatibel: nur neue Spalten, leer bzw. mit Vorgabe; die Vorversion liest sie nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->boolean('is_from_ident')->default(false);
            $t->timestamp('ident_ended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['is_from_ident', 'ident_ended_at']);
        });
    }
};
