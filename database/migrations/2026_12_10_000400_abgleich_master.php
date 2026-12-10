<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Abgleich mit dem Master (#180, docs/KONZEPT-ABGLEICH.md A2, A4, A8):
 * - `terms.origin`: `local` (eigener Begriff) oder `master` (aus dem Master übernommen, schreibgeschützt).
 * - `terms.master_revision`: veröffentlichte Revision im Master; leer = im Master nicht (mehr) veröffentlicht.
 * - `terms.synced_at`: zuletzt vom Abgleich nachgeführt.
 * - `terms.is_hidden`: Master-Begriff in dieser Instanz ausgeblendet (Wahl der Instanz, ändert der Abgleich nie).
 * - `categories.origin`, `sources.origin`: Listeneintrag aus dem Master bzw. eigener.
 *
 * abwaertskompatibel: nur neue Spalten mit Vorgabe; die Vorversion liest sie nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue Spalten mit Vorgabe bzw. nullable, nichts umbenannt oder entfernt
        StrictSchema::addColumns('terms', function (Blueprint $t) {
            $t->string('origin', 10)->default('local');
            $t->unsignedInteger('master_revision')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->boolean('is_hidden')->default(false);
        });
        foreach (['categories', 'sources'] as $table) {
            StrictSchema::addColumns($table, function (Blueprint $t) {
                $t->string('origin', 10)->default('local');
            });
        }
    }

    public function down(): void
    {
        Schema::table('terms', function (Blueprint $t) {
            $t->dropColumn(['origin', 'master_revision', 'synced_at', 'is_hidden']);
        });
        foreach (['categories', 'sources'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('origin');
            });
        }
    }
};
