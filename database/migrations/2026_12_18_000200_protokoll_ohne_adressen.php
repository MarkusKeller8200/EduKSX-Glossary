<?php

use App\Access\Audit;
use App\Access\RoleManager;
use App\Glossary\Journal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Protokoll ohne Personenwerte (#733, Register docs/DATENSCHUTZ-AUFLAGEN.md Nr. 1): Einträge «account.email_changed»
 * verlieren die alte und die neue Adresse; Bezüge auf bereits gelöschte Konten werden geleert (wie künftig beim
 * Löschen, Audit::forget). Die Zahl der bereinigten Einträge steht als eigener Eintrag «audit.cleaned» im Protokoll.
 *
 * abwaertskompatibel: nur Daten, kein Schema. Die Vorversion liest die Einträge weiter (Detail ohne Adressen).
 * Nicht umkehrbar: die entfernten Werte sind weg (Sicherungen enthalten sie bis zum Ablauf ihrer Frist).
 */
return new class extends Migration
{
    public function up(): void
    {
        $addresses = 0;
        DB::table('user_audit')->where('action', 'account.email_changed')->whereNotNull('new_values')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$addresses): void {
                foreach ($rows as $row) {
                    $values = json_decode((string) $row->new_values, true);
                    if (! is_array($values) || (! array_key_exists('alt', $values) && ! array_key_exists('neu', $values))) {
                        continue;
                    }
                    unset($values['alt'], $values['neu']);
                    DB::table('user_audit')->where('id', $row->id)->update(['new_values' => $values === [] ? null : json_encode($values)]);
                    $addresses++;
                }
            });

        $users = DB::table('users')->select('id');
        // «account.deleted» behält die ID (Löschkette nach einer Wiederherstellung, Audit::KEEP_TARGET)
        $targets = DB::table('user_audit')->whereNotNull('target_user_id')->whereNotIn('target_user_id', $users)
            ->whereNotIn('action', Audit::KEEP_TARGET)->update(['target_user_id' => null]);
        $actors = DB::table('user_audit')->whereNotNull('actor_id')->whereNotIn('actor_id', $users)
            ->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);
        $service = DB::table('service_account_audit')->whereNotNull('actor_id')->whereNotIn('actor_id', $users)
            ->update(['actor_id' => null, 'actor_label' => Journal::DELETED_LABEL]);

        if ($addresses + $targets + $actors + $service > 0) {
            DB::table('user_audit')->insert([
                'actor_id' => null,
                'actor_label' => RoleManager::SERVER,
                'action' => 'audit.cleaned',
                'new_values' => json_encode(['adressen' => $addresses, 'ziele' => $targets, 'akteure' => $actors, 'servicekonten' => $service]),
                'result' => 'ok',
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // nicht umkehrbar (siehe oben)
    }
};
