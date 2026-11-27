<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserAchievement extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['earned_at' => 'datetime'];
}