<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Änderungen eines Servicekontos schnell finden, auch wenn jeder Zugriff einzeln im Protokoll steht (#852). */
return new class extends Migration
{
    private const INDEX = 'service_account_audit_account_action_index';

    public function up(): void
    {
        if (! Schema::hasIndex('service_account_audit', self::INDEX)) {
            Schema::table('service_account_audit', fn (Blueprint $t) => $t->index(['service_account_id', 'action'], self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('service_account_audit', self::INDEX)) {
            Schema::table('service_account_audit', fn (Blueprint $t) => $t->dropIndex(self::INDEX));
        }
    }
};
