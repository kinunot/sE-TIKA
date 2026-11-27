<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Scenario extends Model
{
    protected $guarded = [];

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function options()
    {
        return $this->hasMany(ScenarioOption::class)->orderBy('sort');
    }
}