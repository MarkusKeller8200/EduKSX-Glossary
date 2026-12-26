<?php

namespace App\Console\Commands;

use App\Access\AccessDenied;
use App\Access\ProcessingRestriction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Bearbeitung eines Kontos einschränken, überprüfen bzw. freigeben (#312, #872, DB-Standard B13), Serverbefehl (Akteur «Server»). */
class RestrictProcessing extends Command
{
    protected $signature = 'glossary:einschraenken {konto : E-Mail-Adresse oder ID}
        {--auftrag= : Geschäftsnummer ohne Namen (Pflicht beim Einschränken)}
        {--bis= : Datum der Überprüfung JJJJ-MM-TT (Pflicht, höchstens ein Jahr voraus; nach Ablauf der Löschfrist 90 Tage)}
        {--ueberpruefen : Einschränkung überprüft, neues Datum mit --bis, --grund und --durch}
        {--grund= : Mit --ueberpruefen: verfahren, berichtigung oder abklaerung}
        {--durch= : Mit --ueberpruefen: E-Mail-Adresse der handelnden Person}
        {--bestaetigt= : Mit --ueberpruefen nach Ablauf der Löschfrist: E-Mail-Adresse der zweiten Person}
        {--aufheben : Einschränkung aufheben}
        {--loeschgesuch : Mit --aufheben: Die Person verlangt die Löschung, das Konto wird sofort endgültig gelöscht}';

    protected $description = 'Bearbeitung eines Kontos einschränken (Daten bleiben, werden nicht angezeigt, weitergegeben oder geändert)';

    public function handle(ProcessingRestriction $restriction): int
    {
        $user = $this->account((string) $this->argument('konto'));
        if ($user === null) {
            $this->error('Konto nicht gefunden.');

            return self::FAILURE;
        }
        try {
            if ($this->option('loeschgesuch') && ! $this->option('aufheben')) {
                throw new AccessDenied('--loeschgesuch gilt nur zusammen mit --aufheben.');
            }
            if ($this->option('aufheben') && $this->option('ueberpruefen')) {
                throw new AccessDenied('Entweder --aufheben oder --ueberpruefen.');
            }
            if ($this->option('aufheben') && $this->option('loeschgesuch')) {
                if ($this->input->isInteractive() && ! $this->confirm('Das Konto wird endgültig gelöscht. Fortfahren?')) {
                    return self::FAILURE;
                }
                $restriction->eraseOnRequest($user);
                $this->info('Einschränkung aufgehoben und Konto gelöscht.');
            } elseif ($this->option('aufheben')) {
                $restriction->lift($user);
                $this->info('Einschränkung aufgehoben.');
                if ($user->restriction_grace_until !== null) {
                    $this->warn('Die Löschfrist ist abgelaufen: Das Konto wird nach dem '.$user->restriction_grace_until->format('d.m.Y').' gelöscht.');
                }
            } elseif ($this->option('ueberpruefen')) {
                $restriction->review($user, $this->text('bis'), $this->text('grund'), $this->account($this->text('durch')), $this->account($this->text('bestaetigt')));
                $this->info('Überprüft. Nächste Überprüfung: '.$user->restriction_review_on?->format('d.m.Y').'.');
            } else {
                $restriction->restrict($user, $this->text('auftrag'), $this->text('bis'));
                $this->info('Bearbeitung eingeschränkt. Überprüfung: '.$user->restriction_review_on?->format('d.m.Y').'.');
            }
            if ($user->is_processing_restricted && ProcessingRestriction::expired($user)) {
                $this->warn('Die Löschfrist ist abgelaufen: Die Daten bestehen nur noch wegen der Einschränkung.');
            }
        } catch (AccessDenied $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function text(string $option): string
    {
        $value = $this->option($option);

        return is_string($value) ? trim($value) : '';
    }

    private function account(string $key): ?User
    {
        return match (true) {
            $key === '' => null,
            Str::isUuid($key) => User::query()->find($key),
            default => User::query()->whereRaw('lower(email) = ?', [mb_strtolower($key)])->first(),
        };
    }
}
