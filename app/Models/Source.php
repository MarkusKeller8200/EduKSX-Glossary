<?php

namespace App\Models;

use App\Data\Trashable;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Herkunft/Quelleninstitution (erweiterbare Liste, z. B. VSA) – Felder wie die Listen im Intranet-Glossar.
 *
 * @property string $id
 * @property string $key
 * @property string|null $abbreviation
 * @property string $name
 * @property string|null $label
 * @property string|null $description
 * @property string|null $url
 * @property string|null $note
 * @property string|null $color
 * @property int $sort_order
 * @property string $origin local = eigener Eintrag, master = aus dem Master (#180)
 * @property int $lock_version
 * @property CarbonImmutable|null $deleted_at
 * @property string|null $deleted_by_id
 * @property bool $is_watched Quelle beobachten (#438)
 * @property string|null $watch_hash Prüfsumme des Seiteninhalts
 * @property CarbonImmutable|null $watch_checked_at
 * @property CarbonImmutable|null $watch_changed_at
 * @property string|null $watch_status ok | changed | unreachable
 */
class Source extends Model
{
    use HasUuids;
    use OptimisticLocking, RecordsDataChanges, Trashable;

    protected $table = 'sources';

    /** @var list<string> */
    protected $fillable = ['key', 'abbreviation', 'name', 'label', 'description', 'url', 'note', 'color', 'sort_order', 'is_watched'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_watched' => 'boolean', 'watch_checked_at' => 'immutable_datetime', 'watch_changed_at' => 'immutable_datetime'];
    }

    /** @return BelongsToMany<Term, $this> */
    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class, 'term_sources');
    }

    /** Kurzes Label für Tags und Excel: Label, sonst Kürzel, sonst Schlüssel. */
    public function displayLabel(): string
    {
        return (string) ($this->label ?: ($this->abbreviation ?: $this->key));
    }

    /** @return HasMany<SourceTranslation, $this> Übersetzungen fr/it/en (X1, #282) */
    public function translations(): HasMany
    {
        return $this->hasMany(SourceTranslation::class);
    }
}
