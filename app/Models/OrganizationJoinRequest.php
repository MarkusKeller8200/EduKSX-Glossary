<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Beitrittsanfrage nach dem Vorschlag über die Domain (#682, Datenschutzprüfung P9 Auflage 43, RO14 SG5): Die Person
 * fragt an, ein Organisations-Admin bestätigt oder lehnt ab; erst nach der Bestätigung entsteht die Mitgliedschaft.
 * Höchstens eine offene Anfrage je Konto; sie verfällt nach {@see self::DAYS} Tagen und geht mit dem Konto.
 *
 * @property int $id
 * @property string $organization_id
 * @property string $user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Organization $organization
 * @property-read User $user
 */
class OrganizationJoinRequest extends Model
{
    public const UPDATED_AT = null;

    /** Gültigkeit in Tagen */
    public const DAYS = 14;

    /** @var list<string> */
    protected $fillable = ['organization_id', 'user_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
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

    public function isValid(): bool
    {
        return $this->created_at === null || $this->created_at->addDays(self::DAYS)->isFuture();
    }

    /** Verfallene Anfragen löschen (beim Laden der Organisation und in der Aufbewahrung). */
    public static function purgeExpired(): int
    {
        return (int) self::query()->where('created_at', '<=', now()->subDays(self::DAYS))->delete();
    }
}
