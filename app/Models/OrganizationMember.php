<?php

namespace App\Models;

use App\Enums\MemberRole;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mitgliedschaft in einer Organisation (#148): höchstens eine je Konto.
 *
 * @property int $id
 * @property string $organization_id
 * @property string $user_id
 * @property string $role admin, member
 * @property string $status active, blocked
 * @property string|null $joined_via invitation, registration, domain, founded, admin (#462)
 * @property CarbonImmutable|null $notice_shown_at
 * @property CarbonImmutable|null $admin_dormant_at Organisations-Admin ruht seit dem Verknüpfen mit Ident (#186)
 * @property bool $is_role_granted globale Rolle «Organisations-Admin» durch die Organisation vergeben
 * @property CarbonImmutable|null $created_at
 * @property-read Organization $organization
 * @property-read User $user
 */
class OrganizationMember extends Model
{
    use RecordsDataChanges;

    public const ADMIN = 'admin';

    public const MEMBER = 'member';

    /** @var list<string> */
    protected $fillable = ['organization_id', 'user_id', 'role', 'status', 'is_role_granted', 'joined_via'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_role_granted' => 'boolean', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'notice_shown_at' => 'immutable_datetime', 'admin_dormant_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Zugehörigkeit aus dem Token von EduKSX-Ident (#186): gilt für die laufende Anfrage und wird nie gespeichert. */
    public static function fromIdent(User $user, Organization $organization): self
    {
        $member = new self(['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => self::MEMBER, 'status' => 'active']);

        return $member->setRelation('organization', $organization)->setRelation('user', $user);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ADMIN && $this->admin_dormant_at === null;
    }

    /**
     * Rechte aus der Mitgliedschaft (#765): keine, solange sie gesperrt ist oder die Aufgabe ruht.
     *
     * @return list<string>
     */
    public function abilities(): array
    {
        return $this->isActive() && $this->admin_dormant_at === null ? (MemberRole::tryFrom($this->role)?->abilities() ?? []) : [];
    }

    /** War Organisations-Admin, ruht aber seit dem Verknüpfen mit EduKSX-Ident (#186)? */
    public function isDormantAdmin(): bool
    {
        return $this->role === self::ADMIN && $this->admin_dormant_at !== null;
    }

    /** Rolle für die Anzeige. */
    public function roleLabel(): string
    {
        return match (true) {
            $this->isAdmin() => 'Organisations-Admin',
            $this->isDormantAdmin() => 'Mitglied (Organisations-Admin ruht)',
            default => 'Mitglied',
        };
    }

    /**
     * Aktive Organisations-Admins, deren Aufgabe nicht ruht.
     *
     * @param  Builder<OrganizationMember>  $query
     */
    public function scopeEffectiveAdmins(Builder $query): void
    {
        $query->where('role', self::ADMIN)->where('status', 'active')->whereNull('admin_dormant_at');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
