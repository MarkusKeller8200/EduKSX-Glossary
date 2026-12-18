<?php

namespace App\Access\Schema2;

use App\Mail\PlatformRoleGrantedNotice;
use App\Models\User;
use EduKSX\Core\Access\PlatformAssignments;
use EduKSX\Core\Access\PlatformRoleGranted;
use EduKSX\Core\Mail\MailConnections;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Meldung an den Plattformbetrieb, wenn eine fachliche Plattformrolle in der leichten Stufe vergeben wurde (Core E88;
 * Architektur KONZEPT-ROLLEN RO13 FP6). Empfänger sind die Konten mit wirksamer Betriebsrolle. Die Mail nennt weder
 * Personen noch Rolle; die Einzelheiten sieht der Plattformbetrieb in der Übersicht und sichtet dort (`sight()`).
 * Ohne Mailversand oder ohne Empfänger steht eine Warnung im Log, ohne Kennungen (Datenschutzprüfung P9 Auflage 52).
 */
final class PlatformGrantNotice
{
    public function handle(PlatformRoleGranted $event): void
    {
        // ohne Mailversand oder ohne Empfänger geht die Meldung verloren: Warnung im Log, ohne Kennungen (P9 Auflage 52)
        if (! MailConnections::configured()) {
            Log::warning('Meldung «Plattformrolle vergeben» nicht versendet: kein Mailversand eingerichtet');

            return;
        }
        $role = PlatformAssignments::operatorRole();
        if ($role === null) {
            Log::warning('Meldung «Plattformrolle vergeben» nicht versendet: keine Empfänger (keine Betriebsrolle)');

            return;
        }
        $subjects = DB::table(PlatformAssignments::TABLE)->where('role', $role)->distinct()->pluck('subject')
            ->map(fn ($s): string => (string) $s)
            ->filter(fn (string $s): bool => PlatformAssignments::isOperator($s));
        $operators = User::query()->where('status', 'active')->whereIn('id', $subjects->values()->all())->get();
        if ($operators->isEmpty()) {
            Log::warning('Meldung «Plattformrolle vergeben» nicht versendet: keine Empfänger (kein aktives Konto mit Betriebsrolle)');

            return;
        }
        foreach ($operators as $operator) {
            try {
                Mail::to($operator->email)->send(new PlatformRoleGrantedNotice);
            } catch (Throwable $e) {
                Log::warning('Mail «Plattformrolle vergeben» fehlgeschlagen', ['exception' => $e::class]);
            }
        }
    }
}
