<?php

namespace App\Access\Schema2;

use App\Mail\AccessSwitchNotice;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Mail an den Plattformbetrieb bei jedem Wechsel des Rollenmodells (Datenschutzprüfung P14 Auflage 70). Empfänger sind
 * die feste Adresse des Betriebs (`GLOSSARY_BETRIEB_EMAIL`, nötig für das erste Einschalten, wenn es noch keine
 * Betriebsrolle gibt) und alle aktiven Konten mit wirksamer Betriebsrolle. Die Mail nennt weder Personen noch Grund.
 * Ohne Mailversand oder ohne Empfänger steht eine Warnung im Log, ohne Kennungen.
 */
final class AccessSwitchMail
{
    /**
     * Empfänger jetzt bestimmen (der Rückweg löscht die Betriebsrolle, darum vor dem Löschen aufrufen).
     *
     * @return list<string>
     */
    public static function recipients(): array
    {
        $out = [];
        $fixed = trim((string) config('glossary.operations_email', ''));
        if ($fixed !== '' && filter_var($fixed, FILTER_VALIDATE_EMAIL) !== false) {
            $out[] = $fixed;
        } elseif ($fixed !== '') {
            Log::warning('Rechte: GLOSSARY_BETRIEB_EMAIL ist keine gültige Adresse und wird nicht verwendet');
        }
        try {
            $role = Schema::hasTable(PlatformAssignments::TABLE) ? PlatformAssignments::operatorRole() : null;
            if ($role !== null) {
                $subjects = DB::table(PlatformAssignments::TABLE)->where('role', $role)->distinct()->pluck('subject')
                    ->map(fn ($s): string => (string) $s)
                    ->filter(fn (string $s): bool => PlatformAssignments::isOperator($s));
                foreach (User::query()->where('status', 'active')->whereIn('id', $subjects->values()->all())->pluck('email') as $email) {
                    $out[] = (string) $email;
                }
            }
        } catch (Throwable $e) {
            Log::warning('Rechte: Empfänger mit Betriebsrolle nicht bestimmt', ['exception' => $e::class]);
        }

        return array_values(array_unique(array_map('strtolower', $out)));
    }

    /**
     * @param  AccessSwitchNotice::ENABLED|AccessSwitchNotice::SWITCHED_ON|AccessSwitchNotice::SWITCHED_OFF|AccessSwitchNotice::RESTORED  $kind
     * @param  list<string>|null  $recipients  vorab bestimmt ({@see self::recipients()}), sonst jetzt
     */
    public static function send(string $kind, ?array $recipients = null): void
    {
        if (! MailConnections::configured()) {
            Log::warning('Rechte: Mail an den Plattformbetrieb nicht versendet: kein Mailversand eingerichtet');

            return;
        }
        $recipients ??= self::recipients();
        if ($recipients === []) {
            Log::warning('Rechte: Mail an den Plattformbetrieb nicht versendet: keine Empfänger (GLOSSARY_BETRIEB_EMAIL leer, keine Betriebsrolle)');

            return;
        }
        $at = CarbonImmutable::now('UTC')->format('d.m.Y H:i');
        foreach ($recipients as $address) {
            try {
                Mail::to($address)->send(new AccessSwitchNotice($kind, $at));
            } catch (Throwable $e) {
                Log::warning('Rechte: Mail an den Plattformbetrieb fehlgeschlagen', ['exception' => $e::class]);
            }
        }
    }
}
