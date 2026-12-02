<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $scenario_id
 * @property int $scenario_option_id
 * @property bool $is_best_practice
 * @property bool $is_first_try
 * @property string|null $scenario_title_snapshot
 * @property string|null $option_label_snapshot
 * @property string|null $outcome_snapshot
 * @property string|null $principle_snapshot
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Attempt extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_best_practice' => 'boolean',
        'is_first_try' => 'boolean',
    ];

    public function scenario()
    {
        return $this->belongsTo(Scenario::class);
    }

    public function scenarioOption()
    {
        return $this->belongsTo(ScenarioOption::class);
    }

    public function reflection()
    {
        return $this->hasOne(Reflection::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
