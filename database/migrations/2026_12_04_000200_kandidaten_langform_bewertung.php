<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kandidaten (#603, #604, #605):
 * - `long_form`, `evidence`: Langform und Fundstellen (Adresse, Satz) – nur aus öffentlichen, beobachteten Quellen.
 * - `channels`: alle Kanäle, aus denen das Wort kam (für die Punktzahl); `channel` bleibt der erste Kanal.
 * - `researched_at`: zuletzt von der KI-Recherche bearbeitet (nicht wiederholen).
 *
 * abwaertskompatibel: nur neue, leere Spalten; die Vorversion liest sie nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue nullable Spalten, nichts umbenannt oder entfernt
        StrictSchema::addColumns('term_candidates', function (Blueprint $t) {
            $t->string('long_form', 200)->nullable();
            $t->json('evidence')->nullable();
            $t->json('channels')->nullable();
            $t->timestamp('researched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('term_candidates', function (Blueprint $t) {
            $t->dropColumn(['long_form', 'evidence', 'channels', 'researched_at']);
        });
    }
};
