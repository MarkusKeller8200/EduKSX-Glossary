<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Eingeschränkte Bearbeitung mit Geschäftsnummer, Datum der Überprüfung und Nachfrist (#872, DB-Standard B13 EB6).
 *
 * Bestehende Einschränkungen erhalten eine Sammelnummer und eine Überprüfung in 90 Tagen (EB6 g).
 *
 * abwaertskompatibel: nur neue, leere Spalten; die Vorversion liest sie nicht und hält die Löschung weiter nur während der
 * Einschränkung auf. Nach einem Rückweg gilt eine laufende Nachfrist nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->string('restriction_case_ref', 100)->nullable();
            $t->timestamp('restriction_started_at')->nullable();
            $t->date('restriction_review_on')->nullable();
            $t->timestamp('restriction_grace_until')->nullable();
            $t->unsignedSmallInteger('restriction_grace_left_days')->nullable();
        });
        DB::table('users')->where('is_processing_restricted', true)->update([
            'restriction_case_ref' => 'ALTBESTAND-872',
            'restriction_review_on' => now()->addDays(90)->toDateString(),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn([
            'restriction_case_ref', 'restriction_started_at', 'restriction_review_on', 'restriction_grace_until', 'restriction_grace_left_days',
        ]));
    }
};
