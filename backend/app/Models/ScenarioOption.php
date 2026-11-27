<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScenarioOption extends Model
{
    protected $guarded = [];

    protected $casts = ['is_best_practice' => 'boolean'];

    // Never sent to the browser before the user answers.
    protected $hidden = ['is_best_practice', 'outcome_text', 'principle'];
}