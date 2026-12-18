<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * «Angemeldet bleiben» entfällt (#699, KONZEPT-ANMELDUNG AN5): Sitzungen enden nach den Regeln von SessionTimeout
 * (eduksx/core). Gespeicherte Erinnerungs-Tokens werden geleert, damit alte Cookies `remember_web_…` nicht mehr
 * anmelden.
 *
 * abwaertskompatibel: nur Daten, kein Schema. Die Vorversion setzt neue Tokens nur, wenn jemand «Angemeldet bleiben»
 * wählt; bis dahin melden sich alle neu an. Nicht umkehrbar (die Tokens sind weg).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        // nichts zurückzunehmen
    }
};
