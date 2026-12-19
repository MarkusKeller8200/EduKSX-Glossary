<?php

namespace App\Console\Commands;

use App\Access\CoreAccess;
use App\Access\Schema2\RolesBack;
use Illuminate\Console\Command;

/**
 * Rückweg vom Rollenmodell des Core (#682, Auflage 69): Vorschau der Unterschiede, mit `--ausfuehren` die bisherigen
 * Rollen aus den wirksamen Zuweisungen des Core setzen und das Modell des Core ausschalten. Nur, wenn der Schalter
 * `GLOSSARY_ACCESS_CORE` schon aus ist. Ausgabe nur mit Anzahlen je Rolle (Auflage 15).
 */
class RightsBack extends Command
{
    protected $signature = 'glossary:rechte-zurueck
        {--ausfuehren : Rollen setzen und das Modell des Core ausschalten (ohne: nur Vorschau)}
        {--grund= : Begründung für das Protokoll, z. B. Auftragsnummer (keine Namen oder Adressen)}';

    protected $description = 'Vom Rollenmodell des Core zu den bisherigen Rollen zurückkehren (Vorschau, dann ausführen)';

    public function handle(): int
    {
        if (! CoreAccess::remembered()) {
            $this->info('Das Rollenmodell des Core war nie eingeschaltet – nichts zu tun.');

            return self::SUCCESS;
        }
        if (CoreAccess::requested()) {
            $this->error('Zuerst GLOSSARY_ACCESS_CORE ausschalten (Umgebung) und die Anwendung neu starten.');

            return self::FAILURE;
        }

        $plan = RolesBack::plan();
        $this->table(['Rolle', 'erhalten', 'verlieren'], array_map(
            fn (string $role, array $c): array => [$role, $c['add'], $c['remove']],
            array_keys($plan['counts']), $plan['counts'],
        ));
        $this->line(count($plan['accounts']).' Konten ändern sich. Neue Rollen nur, wenn das Konto alle Teile in Core wirksam hat.');

        if (! $this->option('ausfuehren')) {
            $this->line('Vorschau ohne Änderung. Ausführen mit --ausfuehren --grund="…".');

            return self::SUCCESS;
        }
        $reason = trim((string) $this->option('grund'));
        if ($reason === '') {
            $this->error('Bitte --grund angeben (z. B. Auftragsnummer, keine Namen oder Adressen).');

            return self::FAILURE;
        }
        $changed = RolesBack::apply($reason);
        $this->info("Bisherige Rollen gesetzt ({$changed} Konten); das Rollenmodell des Core ist ausgeschaltet.");

        return self::SUCCESS;
    }
}
