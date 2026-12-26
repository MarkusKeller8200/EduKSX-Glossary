<?php

namespace App\Console\Commands;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Access\ProcessingRestriction;
use App\Access\Sso\RestingAccounts;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Bearbeitung eines Kontos einschränken, überprüfen bzw. freigeben (#312, #872, DB-Standard B13), Serverbefehl (Akteur «Server»). */
class RestrictProcessing extends Command
{
    protected $signature = 'glossary:einschraenken {konto : E-Mail-Adresse oder ID}
        {--auftrag= : Geschäftsnummer ohne Namen (Pflicht beim Einschränken und beim Löschgesuch, dort eine eigene)}
        {--bis= : Datum der Überprüfung JJJJ-MM-TT (Pflicht, höchstens ein Jahr voraus; nach Ablauf der Löschfrist 90 Tage)}
        {--ueberpruefen : Einschränkung überprüft, neues Datum mit --bis und --grund}
        {--grund= : Mit --ueberpruefen: verfahren, berichtigung oder abklaerung}
        {--durch= : E-Mail-Adresse der handelnden Person (Pflicht)}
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
        $by = $this->account($this->text('durch'));
        $second = $this->account($this->text('bestaetigt'));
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
                $restriction->eraseOnRequest($user, $this->text('auftrag'), $by);
                $this->info('Einschränkung aufgehoben und Konto gelöscht.');
            } elseif ($this->option('aufheben')) {
                if (RestingAccounts::deletionHeld($user) && $this->input->isInteractive() && ! $this->confirm('EduKSX-Ident hat die Löschung dieses Kontos gemeldet. Mit dem Aufheben wird es sofort endgültig gelöscht. Fortfahren?')) {
                    return self::FAILURE;
                }
                $informed = $restriction->lift($user, $by);
                $this->info('Einschränkung aufgehoben.');
                if (! $user->exists) {
                    $this->warn('EduKSX-Ident hatte die Löschung gemeldet: Das Konto ist gelöscht.');
                } elseif ($user->restriction_grace_until !== null) {
                    $this->warn('Die Löschfrist ist abgelaufen: Das Konto wird nach dem '.$user->restriction_grace_until->format('d.m.Y').' gelöscht.');
                } elseif ($user->is_from_ident && RestingAccounts::deletedInIdent($user)) {
                    $this->warn('EduKSX-Ident kennt dieses Konto nicht mehr: keine Nachfrist, es bleibt gesperrt. Klären Sie das mit der Schule; löschen lässt es sich mit glossary:konto-loeschen.');
                }
                if (! $informed) {
                    $this->warn('Die Person liess sich nicht per E-Mail benachrichtigen (keine bestätigte Adresse oder kein Mailversand). Teilen Sie ihr das Datum auf anderem Weg mit.');
                }
            } elseif ($this->option('ueberpruefen')) {
                $restriction->review($user, $this->text('bis'), $this->text('grund'), $by, $second);
                $this->info('Überprüft. Nächste Überprüfung: '.$user->restriction_review_on?->format('d.m.Y').'.');
            } else {
                $restriction->restrict($user, $this->text('auftrag'), $this->text('bis'), $by);
                $this->info('Bearbeitung eingeschränkt. Überprüfung: '.$user->restriction_review_on?->format('d.m.Y').'.');
            }
            if (array_filter([$by, $second], fn (?User $person): bool => isset(AccountManager::onServer($person)['right'])) !== []) {
                $this->warn('Rechte aus EduKSX-Ident lassen sich hier nicht prüfen. Das Protokoll hält das fest; belegen Sie die Zustimmung im Geschäft.');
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
