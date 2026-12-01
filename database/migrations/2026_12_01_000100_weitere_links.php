<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Weitere Links je Begriff (#536): «URL» bleibt der Hauptlink, dazu beliebig viele weitere Links mit optionalem
 * Titel und Reihenfolge. Teil der Revision wie Schreibweisen und Übersetzungen.
 *
 * abwaertskompatibel: nur eine neue Tabelle; die Vorversion kennt sie nicht und läuft unverändert weiter (U18).
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue Tabelle, nichts umbenannt oder entfernt
        Schema::create('term_links', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('term_id')->index()->constrained()->cascadeOnDelete();
            $t->string('url', 500);
            $t->string('title', 120)->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
        });
        StrictSchema::harden('term_links', [
            'term_links_sort_order_check' => '"sort_order" >= 0',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('term_links');
    }
};
