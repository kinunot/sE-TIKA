<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public function reflection()
    {
        return $this->hasOne(Reflection::class);
    }
}