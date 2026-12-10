<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mail-Versand auf den Core-Baustein (#657): die bisherige Einstellung aus der Administration (`settings`, Schlüssel
 * «mail.versand», #219) wird Standard-Verbindung in `mail_connections`. Das Passwort bleibt verschlüsselt (APP_KEY) und
 * wird nie ausgegeben; «geprüft am» wird übernommen. Nur wenn es noch keine Verbindung gibt.
 *
 * Die alte Zeile in `settings` bleibt in dieser Version stehen (die Vorversion liest sie, U18) und wird eine Version
 * später entfernt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_connections') || DB::table('mail_connections')->exists()) {
            return;
        }
        $raw = DB::table('settings')->where('key', 'mail.versand')->value('value');
        $v = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($v) || (string) ($v['from_address'] ?? '') === '') {
            return;
        }

        $provider = ($v['mailer'] ?? 'log') === 'smtp' ? 'smtp' : 'log';
        $password = '';
        if (is_string($v['password'] ?? null) && $v['password'] !== '') {
            try {
                $password = Crypt::decryptString($v['password']);
            } catch (DecryptException) {
                // anderer APP_KEY: Passwort neu eingeben, Verbindung gilt nicht als geprüft
                $password = '';
                $v['verified_at'] = null;
            }
        }
        $port = isset($v['port']) ? (int) $v['port'] : null;
        $scheme = (string) ($v['scheme'] ?? '');
        $smtp = $provider === 'smtp';
        $now = now();

        DB::table('mail_connections')->insert([
            'id' => (string) Str::uuid(),
            'name' => $smtp ? 'SMTP (aus der bisherigen Einstellung)' : 'Nur Protokoll (aus der bisherigen Einstellung)',
            'provider' => $provider,
            'is_default' => true,
            'is_active' => true,
            'host' => $smtp ? strtolower((string) ($v['host'] ?? '')) : null,
            'port' => $smtp ? ($port ?? 587) : null,
            // Laravel: «smtps» = TLS von Anfang an, sonst STARTTLS (Port 465 ist immer TLS)
            'encryption' => $smtp ? ($scheme === 'smtps' || $port === 465 ? 'tls' : 'starttls') : null,
            'username' => $smtp && (string) ($v['username'] ?? '') !== '' ? (string) $v['username'] : null,
            'credentials' => $smtp && $password !== '' ? Crypt::encryptString(json_encode(['password' => $password], JSON_THROW_ON_ERROR)) : null,
            'from_address' => strtolower((string) $v['from_address']),
            'from_name' => (string) ($v['from_name'] ?? '') !== '' ? (string) $v['from_name'] : null,
            'signature_format' => 'text',
            'verified_at' => is_string($v['verified_at'] ?? null) && $v['verified_at'] !== '' ? Carbon::parse($v['verified_at']) : null,
            'created_at' => $now,
            'updated_at' => $now,
            'lock_version' => 0,
        ]);
    }

    public function down(): void
    {
        // nichts: die Einstellung in «settings» ist unverändert
    }
};
