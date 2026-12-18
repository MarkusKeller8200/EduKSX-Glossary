<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Selbst gegründete Organisationen (#682, Architektur KONZEPT-ROLLEN RO14 SG6):
 * - organizations.verified_at: durch die Rechteverwaltung der Plattform als verifiziert markiert; bis dahin «nicht
 *   verifiziert»
 * - organizations.locked_at: durch die Rechteverwaltung der Plattform gesperrt (keine Einladungen, kein Beitritt,
 *   keine Verwaltung durch die Organisations-Admins)
 *
 * abwaertskompatibel: nur neue Spalten, nullable; die Vorversion läuft unverändert weiter (U18).
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('organizations', function (Blueprint $t) {
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn(['verified_at', 'locked_at']));
    }
};
