<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Organisations-Admin ruht, seit das Konto mit EduKSX-Ident verknüpft ist (#186, EduKSX-Architektur KONZEPT-ROLLEN §8h
 * MX5, MX6). Der Vermerk bleibt nach dem Lösen; nur ein anderer Organisations-Admin hebt ihn auf.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organization_members', 'admin_dormant_at')) {
            StrictSchema::addColumns('organization_members', function (Blueprint $t): void {
                $t->timestamp('admin_dormant_at')->nullable();
            }, []);
        }
    }

    public function down(): void
    {
        // Ein ruhender Organisations-Admin darf mit einem Rückbau nicht wieder wirken: Die Spalte bleibt.
    }
};
