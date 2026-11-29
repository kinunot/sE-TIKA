<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Scenario extends Model
{
    protected $guarded = [];

    protected $hidden = ['draft'];

    protected $casts = ['draft' => 'boolean'];

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function options()
    {
        return $this->hasMany(ScenarioOption::class)->orderBy('sort');
    }
}
