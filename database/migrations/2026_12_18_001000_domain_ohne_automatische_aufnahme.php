<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Keine automatische Aufnahme über die E-Mail-Domain mehr (#682, Architektur KONZEPT-ROLLEN RO14 SG5, Entscheid
 * 18.12.2026 «Aus, Einladung mit Vorschlag»): Konten mit der Domain sehen die Organisation als Vorschlag und treten
 * selbst bei. Die Spalte `is_domain_auto_join` bleibt, wird aber nicht mehr eingeschaltet.
 *
 * abwaertskompatibel: nur Daten, kein Schema. Die Vorversion liest die Spalte weiter und nimmt bei «aus» niemanden
 * automatisch auf. Nicht umkehrbar (wer eingeschaltet hatte, ist nicht festgehalten).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizations')->where('is_domain_auto_join', true)->update(['is_domain_auto_join' => false]);
    }

    public function down(): void
    {
        // nichts zurückzunehmen
    }
};
