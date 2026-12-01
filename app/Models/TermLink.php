<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Weiterer Link eines Begriffs (#536): «URL» am Begriff ist der Hauptlink, diese hier stehen unter «Weitere Links».
 *
 * @property int $id
 * @property string $term_id
 * @property string $url
 * @property string|null $title
 * @property int $sort_order
 */
class TermLink extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['url', 'title', 'sort_order'];

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}
