<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $scenario_id
 * @property string $label
 * @property bool $is_best_practice
 * @property string $outcome_text
 * @property string|null $principle
 * @property int $sort
 * @property Carbon|null $retired_at
 * @property-read Scenario|null $scenario
 */
class ScenarioOption extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_best_practice' => 'boolean',
        'retired_at' => 'datetime',
    ];

    // Never sent to the browser before the user answers.
    protected $hidden = ['is_best_practice', 'outcome_text', 'principle'];

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }
}
