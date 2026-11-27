<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    protected $guarded = [];

    public function scenarios()
    {
        return $this->hasMany(Scenario::class)->orderBy('sort');
    }
}