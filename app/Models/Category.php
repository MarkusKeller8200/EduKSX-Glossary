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
 * Kategorie (erweiterbare Liste, mehrere je Begriff) – Felder wie die Listen im Intranet-Glossar.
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
 * @property string|null $sponsor_id Pate der Kategorie (#438), Konto mit Recht «edit-terms»
 * @property int|null $review_interval_months Prüfintervall der Begriffe (#436), leer = Vorgabe 24 Monate
 * @property int $lock_version
 * @property CarbonImmutable|null $deleted_at
 * @property string|null $deleted_by_id
 */
class Category extends Model
{
    use HasUuids;
    use OptimisticLocking, RecordsDataChanges, Trashable;

    protected $table = 'categories';

    /** @var list<string> */
    protected $fillable = ['key', 'abbreviation', 'name', 'label', 'description', 'url', 'note', 'color', 'sort_order', 'review_interval_months', 'sponsor_id'];

    /** @return BelongsToMany<Term, $this> */
    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class, 'term_categories');
    }

    /** Kurzes Label für Tags und Excel: Label, sonst Kürzel, sonst Schlüssel. */
    public function displayLabel(): string
    {
        return (string) ($this->label ?: ($this->abbreviation ?: $this->key));
    }

    /** @return HasMany<CategoryTranslation, $this> Übersetzungen fr/it/en (X1, #282) */
    public function translations(): HasMany
    {
        return $this->hasMany(CategoryTranslation::class);
    }
}
