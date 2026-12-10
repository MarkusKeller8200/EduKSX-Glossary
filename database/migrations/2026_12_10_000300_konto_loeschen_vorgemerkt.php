<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konten durch die Verwaltung löschen (#626, docs/LOESCHKONZEPT.md): vorgemerkte Konten sind sofort gesperrt und
 * werden nach der Frist (`retention.account_deletion_days`) endgültig gelöscht.
 * - `deletion_scheduled_at`: vorläufig gelöscht am; null = nicht vorgemerkt.
 * - `deletion_scheduled_by_id`: wer vorgemerkt hat (null = Server).
 *
 * abwaertskompatibel: nur neue, leere Spalten; die Vorversion liest sie nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue nullable Spalten, nichts umbenannt oder entfernt
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestamp('deletion_scheduled_at')->nullable();
            $t->uuid('deletion_scheduled_by_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['deletion_scheduled_at', 'deletion_scheduled_by_id']);
        });
    }
};
