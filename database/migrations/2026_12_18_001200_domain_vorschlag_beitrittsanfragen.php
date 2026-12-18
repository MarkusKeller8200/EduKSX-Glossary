<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vorschlag über die Domain nur mit Bestätigung (#682, Datenschutzprüfung P9 Auflage 43, Architektur KONZEPT-ROLLEN
 * RO14 SG5):
 * - organizations.is_domain_suggestion: Die Organisations-Admins schalten den Vorschlag selbst ein (Opt-in); bestehende
 *   Organisationen stehen auf «aus».
 * - organization_join_requests: Beitrittsanfrage nach dem Vorschlag; ein Organisations-Admin bestätigt oder lehnt ab,
 *   erst dann entsteht die Mitgliedschaft. Höchstens eine offene Anfrage je Konto, verfällt nach 14 Tagen, geht mit
 *   dem Konto bzw. der Organisation.
 *
 * Eigene Tabelle statt eines weiteren Status in organization_members: Die Spalte `status` ist per Check-Constraint auf
 * «active» und «blocked» begrenzt, und eine Anfrage ist keine Mitgliedschaft (höchstens eine je Konto).
 *
 * abwaertskompatibel: nur eine neue Spalte mit Vorgabe und eine neue Tabelle; die Vorversion kennt beide nicht und
 * läuft unverändert weiter (U18).
 */
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('organizations', function (Blueprint $t) {
            $t->boolean('is_domain_suggestion')->default(false);
        });

        Schema::create('organization_join_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('organization_id')->index()->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        StrictSchema::harden('organization_join_requests', []);
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_join_requests');
        Schema::table('organizations', fn (Blueprint $t) => $t->dropColumn('is_domain_suggestion'));
    }
};
