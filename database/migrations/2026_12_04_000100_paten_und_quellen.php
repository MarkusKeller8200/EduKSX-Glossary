<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Einsammeln Stufe 4 (#438, Konzept Einsammeln P3, E5/P4, O4, O6):
 * - `categories.sponsor_id`: Pate der Kategorie (Konto mit Recht «edit-terms»), erhält einmal im Monat einen Hinweis.
 * - `sources.watch_*`: Quelle beobachten – Prüfsumme des Seiteninhalts, letzte Prüfung, letzte Änderung und Zustand.
 * Redaktionelle Merkmale, nicht im Abbild, nicht in der API.
 *
 * abwaertskompatibel: nur neue, leere Spalten; die Vorversion liest sie nicht und läuft unverändert weiter (U18).
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue nullable Spalten bzw. mit Vorgabe, nichts umbenannt oder entfernt
        StrictSchema::addColumns('categories', function (Blueprint $t) {
            $t->uuid('sponsor_id')->nullable();
            $t->index('sponsor_id', 'categories_sponsor_id_index');
        }, [], ['sponsor_id' => ['users', 'set null']]);

        StrictSchema::addColumns('sources', function (Blueprint $t) {
            $t->boolean('is_watched')->default(false);
            $t->string('watch_hash', 64)->nullable();
            $t->timestamp('watch_checked_at')->nullable();
            $t->timestamp('watch_changed_at')->nullable();
            $t->string('watch_status', 12)->nullable();
        }, [
            // Boolean: in SQLite als 0/1 geprüft, in PostgreSQL ist der Typ selbst die Prüfung
            ...(DB::getDriverName() === 'sqlite' ? ['is_watched' => ['sources_is_watched_check', '"is_watched" in (0, 1)']] : []),
            'watch_status' => ['sources_watch_status_check', '"watch_status" is null or "watch_status" in (\'ok\', \'changed\', \'unreachable\')'],
        ]);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $t) {
            $t->dropIndex('categories_sponsor_id_index');
            $t->dropColumn('sponsor_id');
        });
        Schema::table('sources', function (Blueprint $t) {
            $t->dropColumn(['is_watched', 'watch_hash', 'watch_checked_at', 'watch_changed_at', 'watch_status']);
        });
    }
};
