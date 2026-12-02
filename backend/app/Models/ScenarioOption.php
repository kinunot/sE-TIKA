<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $scenario_id
 * @property string $label
 * @property bool $is_best_practice
 * @property string $outcome_text
 * @property string|null $principle
 * @property int $sort
 * @property-read Scenario|null $scenario
 */
class ScenarioOption extends Model
{
    protected $guarded = [];

    protected $casts = ['is_best_practice' => 'boolean'];

    // Never sent to the browser before the user answers.
    protected $hidden = ['is_best_practice', 'outcome_text', 'principle'];
}
