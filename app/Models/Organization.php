<?php

namespace App\Models;

use App\Data\Trashable;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organisation (#148, DEC-025): Konten mit gemeinsamer Darstellung der Begriffe. Ändern nur über
 * App\Organizations\OrganizationService.
 *
 * @property string $id
 * @property string|null $platform_id Plattform-ID aus EduKSX-Ident (#311)
 * @property string $name
 * @property string|null $created_by_id
 * @property string|null $entra_tenant_id Microsoft-Tenant (X3, #284), eindeutig
 * @property string|null $email_domain Domain der Organisation (#462), eindeutig
 * @property bool $is_domain_auto_join Konten der Domain automatisch aufnehmen (#462); seit RO14 SG5 immer aus
 * @property bool $is_domain_suggestion Konten der Domain sehen die Organisation als Vorschlag und fragen den Beitritt an
 *                                      (Opt-in der Organisations-Admins, Datenschutzprüfung P9 Auflage 43)
 * @property CarbonImmutable|null $verified_at durch die Plattform verifiziert (RO14 SG6); null = «nicht verifiziert»
 * @property CarbonImmutable|null $locked_at durch die Plattform gesperrt (RO14 SG6)
 * @property CarbonImmutable|null $created_at
 * @property-read Collection<int, OrganizationMember> $members
 * @property-read Collection<int, OrganizationInvitation> $invitations
 * @property int $lock_version
 * @property CarbonImmutable|null $deleted_at
 * @property string|null $deleted_by_id
 */
class Organization extends Model
{
    use HasUuids;
    use OptimisticLocking, RecordsDataChanges, Trashable;

    /** @var list<string> */
    protected $fillable = ['name', 'created_by_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'is_domain_auto_join' => 'boolean',
            'is_domain_suggestion' => 'boolean', 'verified_at' => 'immutable_datetime', 'locked_at' => 'immutable_datetime'];
    }

    /** Durch die Rechteverwaltung der Plattform verifiziert (RO14 SG6). */
    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** Durch die Rechteverwaltung der Plattform gesperrt (RO14 SG6). */
    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /** @return HasMany<OrganizationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    /** @return HasMany<OrganizationTermOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(OrganizationTermOverride::class);
    }
}
