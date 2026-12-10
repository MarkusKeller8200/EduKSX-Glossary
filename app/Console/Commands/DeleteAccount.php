<?php

namespace App\Console\Commands;

use App\Access\AccessDenied;
use App\Access\AccountManager;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Konto löschen bzw. wiederherstellen (#626), Serverbefehl (Akteur «Server»): vormerken wie in der Administration
 * (gesperrt, endgültig nach der Frist), `--wiederherstellen` hebt die Vormerkung auf, `--sofort` löscht endgültig
 * (ausdrücklicher Antrag nach Datenschutzrecht, docs/LOESCHKONZEPT.md).
 */
class DeleteAccount extends Command
{
    protected $signature = 'glossary:konto-loeschen {konto : E-Mail-Adresse oder ID}
        {--wiederherstellen : Vormerkung aufheben (Konto bleibt gesperrt)}
        {--sofort : Endgültig löschen, ohne Frist}';

    protected $description = 'Konto löschen (gesperrt, endgültig nach der Frist) oder wiederherstellen';

    public function handle(AccountManager $accounts): int
    {
        $key = (string) $this->argument('konto');
        $user = Str::isUuid($key)
            ? User::query()->find($key)
            : User::query()->whereRaw('lower(email) = ?', [mb_strtolower($key)])->first();
        if ($user === null) {
            $this->error('Konto nicht gefunden.');

            return self::FAILURE;
        }

        try {
            if ($this->option('wiederherstellen')) {
                $accounts->restoreDeletion(null, $user);
                $this->info('Konto wiederhergestellt; es bleibt gesperrt (entsperren in der Administration).');
            } elseif ($this->option('sofort')) {
                if (! $this->confirm('Konto endgültig löschen? Das lässt sich nicht rückgängig machen.')) {
                    return self::FAILURE;
                }
                $accounts->delete(null, $user);
                $this->info('Konto endgültig gelöscht.');
            } else {
                $accounts->scheduleDeletion(null, $user);
                $this->info('Konto gesperrt; endgültig gelöscht am '.AccountManager::deletionDue($user)?->format('d.m.Y').'.');
            }
        } catch (AccessDenied $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
