<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nummer des Notfallkontos (1 oder 2, #893, KONZEPT-ANMELDUNG NK1), null für jedes Konto einer Person.
 *
 * abwaertskompatibel: nur eine neue, leere Spalte; die Vorversion liest sie nicht. Sie schützt ein Notfallkonto dann aber nicht vor
 * Änderungen; vor einem Rückweg die Notfallkonten entfernen (`eduksx:notfallkonto entfernen`).
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->unsignedSmallInteger('emergency_number')->nullable();
            $t->unique('emergency_number');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['emergency_number']);
            $t->dropColumn('emergency_number');
        });
    }
};
