<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grund einer Sperre durch die Verwaltung (#894): fester Schlüssel aus `AccountManagement::LOCK_REASONS`, nie Freitext. Leer bei allen
 * bisherigen Sperren; mit dem Entsperren wird er gelöscht.
 *
 * abwaertskompatibel: nur eine neue, leere Spalte; die Vorversion liest sie nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->string('blocked_reason', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('blocked_reason'));
    }
};
