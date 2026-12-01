<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prüfintervall (#436, Konzept Einsammeln P2): `terms.review_due_at` ist die nächste fällige Prüfung, gesetzt von
 * «geprüft, unverändert» und von jeder neuen Revision. `categories.review_interval_months` übersteuert die Vorgabe von
 * 24 Monaten; hat ein Begriff mehrere Kategorien, gilt das kürzeste Intervall. Redaktionelle Merkmale, nicht im Abbild.
 *
 * abwaertskompatibel: nur neue, leere Spalten; die Vorversion liest sie nicht und läuft unverändert weiter (U18).
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue nullable Spalten, nichts umbenannt oder entfernt
        StrictSchema::addColumns('terms', function (Blueprint $t) {
            $t->date('review_due_at')->nullable()->index();
        });
        StrictSchema::addColumns('categories', function (Blueprint $t) {
            $t->unsignedSmallInteger('review_interval_months')->nullable();
        }, [
            'review_interval_months' => ['categories_review_interval_months_check', '"review_interval_months" is null or "review_interval_months" between 1 and 120'],
        ]);
    }

    public function down(): void
    {
        Schema::table('terms', function (Blueprint $t) {
            $t->dropIndex(['review_due_at']);
            $t->dropColumn('review_due_at');
        });
        Schema::table('categories', function (Blueprint $t) {
            $t->dropColumn('review_interval_months');
        });
    }
};
