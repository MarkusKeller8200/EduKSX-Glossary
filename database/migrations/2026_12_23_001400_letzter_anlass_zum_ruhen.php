<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zeitpunkt der letzten Meldung, dass die Person nicht mehr zu einer Schule gehört (EduKSX-Core #495). `ident_ended_at` hält den
 * Beginn und damit die Frist fest; `ident_last_ended_at` sagt, ob der Abgleich mit EduKSX-Ident neuer ist als die letzte Meldung.
 *
 * abwaertskompatibel: nur eine neue, leere Spalte; die Vorversion liest sie nicht. Ohne Wert gilt `ident_ended_at`.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestamp('ident_last_ended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_last_ended_at'));
    }
};
