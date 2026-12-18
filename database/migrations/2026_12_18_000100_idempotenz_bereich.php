<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bereich eines Idempotency-Key nach API-Standard B3 (API-E22, #701): Organisation + Identität + Methode und
 * Pfad-Vorlage. Neue Spalte `scope` («POST api/v1/proposals»); der eindeutige Index umfasst sie, damit derselbe
 * Schlüssel auf einem anderen Endpunkt ein neuer Auftrag ist.
 *
 * abwaertskompatibel: neue Spalte mit Vorgabe '' und ein weiterer eindeutiger Index. Der alte Index
 * (Servicekonto + Schlüssel) entfällt; die Vorversion schreibt `scope` nicht (Vorgabe ''), ihre Einträge bleiben
 * über den neuen Index trotzdem je Servicekonto und Schlüssel eindeutig. Gespeicherte Einträge laufen nach 24 Stunden ab.
 * Solange beide Versionen laufen, erkennt die neue einen Eintrag der alten (`scope` leer) nicht: eine Wiederholung
 * in diesem kurzen Fenster wird einmal neu ausgeführt (Vorschlag landet in der Moderation, dort sichtbar).
 */
return new class extends Migration
{
    public function up(): void
    {
        // abwaertskompatibel: neue Spalte mit Vorgabe, Index erweitert (siehe oben)
        StrictSchema::addColumns('api_idempotency_keys', function (Blueprint $t) {
            $t->string('scope', 150)->default('');
        });
        Schema::table('api_idempotency_keys', function (Blueprint $t) {
            $t->unique(['service_account_id', 'scope', 'idempotency_key'], 'api_idempotency_keys_scope_unique');
        });
        Schema::table('api_idempotency_keys', function (Blueprint $t) {
            $t->dropUnique(['service_account_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        // Einträge gelten nur 24 Stunden; leeren, damit der alte eindeutige Index ohne Doppel angelegt werden kann
        DB::table('api_idempotency_keys')->delete();
        Schema::table('api_idempotency_keys', function (Blueprint $t) {
            $t->unique(['service_account_id', 'idempotency_key']);
        });
        Schema::table('api_idempotency_keys', function (Blueprint $t) {
            $t->dropUnique('api_idempotency_keys_scope_unique');
            $t->dropColumn('scope');
        });
    }
};
