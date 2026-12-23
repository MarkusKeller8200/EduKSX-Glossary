<?php

namespace App\Console\Commands;

use App\Access\Audit;
use App\Access\Sso\IdentLinkEffects;
use App\Access\Sso\IdentRoles;
use App\Models\Organization;
use App\Models\User;
use App\Organizations\OrganizationService;
use EduKSX\Core\Access\AssignmentRefused;
use EduKSX\Core\Access\IdentTransitions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Plattform-ID zuordnen (#311, DB-Standard E3): Organisation bzw. Konto mit der ID aus EduKSX-Ident verknüpfen, bis
 * der Anschluss an Ident das automatisch erledigt (#186). Ohne ID: aktuellen Stand anzeigen.
 */
class AssignPlatformId extends Command
{
    protected $signature = 'glossary:plattform-id
        {art : organisation oder konto}
        {glossary_id : UUID der Organisation bzw. des Kontos im Glossary}
        {platform_id? : UUID aus EduKSX-Ident; leer = nur anzeigen}
        {--entfernen : Zuordnung aufheben}
        {--bestaetigt= : Organisation: bestätigte Anzahl der Konten ohne Weg über Ident}';

    protected $description = 'Plattform-ID einer Organisation oder eines Kontos zuordnen (#311)';

    public function handle(): int
    {
        $model = match ((string) $this->argument('art')) {
            'organisation' => Organization::query()->find($this->argument('glossary_id')),
            'konto' => User::query()->find($this->argument('glossary_id')),
            default => false,
        };
        if ($model === false) {
            $this->error('Art muss «organisation» oder «konto» sein.');

            return self::INVALID;
        }
        if ($model === null) {
            $this->error('Nicht gefunden.');

            return self::FAILURE;
        }
        $platformId = $this->argument('platform_id');
        if ($this->option('entfernen')) {
            $model->forceFill(['platform_id' => null])->save();
            if ($model instanceof Organization && IdentTransitions::installed()) {
                IdentTransitions::release((string) $model->id);   // Ruhendes ruht weiter (MX6)
                Audit::log(null, null, 'organization.ident_released', ['organization_id' => $model->id], 'ok', 'Server');
            }
            $this->info('Zuordnung aufgehoben.');

            return self::SUCCESS;
        }
        if ($platformId === null) {
            $this->line('Plattform-ID: '.($model->getAttribute('platform_id') ?? '–'));

            return self::SUCCESS;
        }
        if (! Str::isUuid((string) $platformId)) {
            $this->error('Plattform-ID muss eine UUID sein.');

            return self::INVALID;
        }
        $taken = $model->newQuery()->where('platform_id', strtolower((string) $platformId))->whereKeyNot($model->getKey())->exists();
        if ($taken) {
            $this->error('Diese Plattform-ID ist schon zugeordnet.');

            return self::FAILURE;
        }
        if ($model instanceof Organization) {
            if (! IdentRoles::enabled()) {
                $this->error('Zuerst die Rollen aus EduKSX-Ident einschalten (DEPLOY.md): Erst dann nennt der Befehl, wer mit der Zuordnung eine Aufgabe verliert.');

                return self::FAILURE;
            }
            if ($model->platform_id !== null && $model->platform_id !== strtolower((string) $platformId)) {
                $this->error('Diese Organisation ist schon zugeordnet. Zuerst mit --entfernen aufheben.');

                return self::FAILURE;
            }

            return $this->lead($model, strtolower((string) $platformId));
        }
        $model->forceFill(['platform_id' => strtolower((string) $platformId)])->save();
        $this->info('Zugeordnet.');

        return self::SUCCESS;
    }

    /**
     * EduKSX-Ident führt die Organisation ab jetzt (MX9): Aufgaben, die das Glossary vergeben hat, ruhen. Zuerst nennt der
     * Befehl die Konten, die noch keinen Weg über Ident haben, und verlangt deren Anzahl (MX19). Die Liste steht nur auf dem
     * Bildschirm; im Protokoll steht die Anzahl.
     */
    private function lead(Organization $organization, string $platformId): int
    {
        $roles = IdentTransitions::withoutIdent((string) $organization->id);
        $assigned = count($roles);
        foreach ($organization->members()->effectiveAdmins()->with('user')->get() as $member) {
            if (! IdentRoles::linked($member->user)) {
                $roles[(string) $member->user_id] = ['Organisations-Admin', ...($roles[(string) $member->user_id] ?? [])];
            }
        }
        $confirmed = $this->option('bestaetigt');
        if ($roles !== [] && (string) count($roles) !== $confirmed) {
            $names = User::query()->whereKey(array_keys($roles))->get()->mapWithKeys(fn (User $u): array => [(string) $u->id => $u->name]);
            $this->warn(count($roles).' Konten haben eine Aufgabe in dieser Organisation, sind aber nicht mit EduKSX-Ident verknüpft. Mit der Zuordnung verlieren sie diese:');
            $this->table(['Name', 'Aufgabe'], array_map(fn (string $id, array $r): array => [$names[$id] ?? 'gelöschtes Konto', implode(', ', $r)], array_keys($roles), array_values($roles)));
            $this->line('Zum Bestätigen den Befehl mit --bestaetigt='.count($roles).' wiederholen. Diese Liste nicht speichern.');

            return self::FAILURE;
        }
        try {
            DB::transaction(function () use ($organization, $platformId, $assigned, $roles): void {
                $organization->forceFill(['platform_id' => $platformId])->save();
                IdentTransitions::lead((string) $organization->id, $platformId, $assigned);
                IdentLinkEffects::restOrganization($organization);
                app(OrganizationService::class)->handOverToIdent($organization);
                Audit::log(null, null, 'organization.ident_assigned', ['organization_id' => $organization->id, 'count' => count($roles)], 'ok', 'Server');
            });
        } catch (AssignmentRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Zugeordnet. EduKSX-Ident führt diese Organisation ab jetzt.');

        return self::SUCCESS;
    }
}
