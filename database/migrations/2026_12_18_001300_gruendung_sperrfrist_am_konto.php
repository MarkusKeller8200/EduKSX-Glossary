<?php

use App\Support\Settings;
use Carbon\CarbonImmutable;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sperrfrist für eine neue Gründung am Konto (#682, Datenschutzprüfung P9 Auflage 50, Architektur KONZEPT-ROLLEN
 * RO14 SG2): `users.organization_founding_blocked_until` wird beim Löschen einer selbst gegründeten Organisation gesetzt
 * (jetzt + «organizations.refound_days») und geht mit dem Konto. Bisher las die Prüfung den Papierkorb über
 * `organizations.created_by_id`; der Bezug im Papierkorb ist dafür nicht mehr nötig.
 *
 * Übernahme: Für Organisationen, die schon im Papierkorb liegen, wird die Frist aus dem Löschzeitpunkt gesetzt, sofern
 * sie noch läuft.
 *
 * abwaertskompatibel: nur eine neue Spalte, nullable; die Vorversion liest weiter den Papierkorb (U18).
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('users', function (Blueprint $t) {
            $t->timestamp('organization_founding_blocked_until')->nullable();
        });

        // gespeicherter Wert der Einstellung, sonst die Vorgabe (ohne Settings: keine Abhängigkeit vom Laufzeitstand)
        $stored = DB::table('settings')->where('key', 'organizations.refound_days')->value('value');
        $days = $stored !== null ? (int) json_decode((string) $stored, true) : (int) Settings::default('organizations.refound_days');
        if ($days <= 0) {
            return;
        }
        $rows = DB::table('organizations')->whereNotNull('deleted_at')->whereNotNull('created_by_id')
            ->groupBy('created_by_id')->selectRaw('created_by_id, max(deleted_at) as deleted_at')->get();
        foreach ($rows as $row) {
            $until = CarbonImmutable::parse((string) $row->deleted_at)->addDays($days);
            if ($until->isFuture()) {
                DB::table('users')->where('id', $row->created_by_id)->update(['organization_founding_blocked_until' => $until]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('organization_founding_blocked_until'));
    }
};
