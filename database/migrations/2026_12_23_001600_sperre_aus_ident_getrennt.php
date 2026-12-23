<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Von EduKSX-Ident gemeldete Sperre, getrennt von der Sperre der Verwaltung (`blocked_at`): Jede gilt für sich
 * (EduKSX-Architektur KONZEPT-ROLLEN §8h MX13).
 *
 * abwaertskompatibel: nur eine neue, leere Spalte; die Vorversion liest sie nicht und sperrt weiter nach `status`. Nach einem Rückweg
 * kennt sie den Grund nicht: Die Verwaltung kann entsperren, und ein ruhendes Konto lässt sich trotz Sperre aus Ident übernehmen.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestamp('ident_blocked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ident_blocked_at'));
    }
};
