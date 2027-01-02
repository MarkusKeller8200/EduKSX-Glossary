<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use EduKSX\Core\Service\ServiceAccount as CoreServiceAccount;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Servicekonto (#47, KONZEPT-BENUTZER 2.2): technische Integration ohne Login. Ändern nur über
 * App\Access\Service\ServiceAccountManager. Felder, Regeln, Tokens und Verlauf kommen seit #697 aus eduksx/core
 * (`EduKSX\Core\Service\ServiceAccount`); hier nur die Beziehungen des Glossary.
 *
 * @property string|null $organization_id Servicekonto einer Organisation (#148)
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $responsible
 * @property-read Organization|null $organization
 */
class ServiceAccount extends CoreServiceAccount
{
    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Ein Vorschlag für eine neue verantwortliche Person (#821) steht nur im Protokoll der Servicekonten, nicht im Verlauf: Dort verriete ein
     * Eintrag, ob es zu einer Adresse ein geeignetes Konto gibt (P47 Auflage 243).
     *
     * @param  string  $event
     * @param  bool  $halt
     */
    protected function fireModelEvent($event, $halt = true): mixed
    {
        if ($event === 'updated' && array_diff(array_keys($this->getChanges()), ['responsible_proposed_id', 'responsible_proposed_at', 'responsible_proposed_as_deputy', 'updated_at']) === []) {
            return true;
        }

        return parent::fireModelEvent($event, $halt);
    }
}
