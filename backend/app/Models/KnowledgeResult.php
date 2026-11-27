<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeResult extends Model
{
    protected $guarded = [];

    protected $casts = [
        'answers' => 'array',
        'completed_at' => 'datetime',
    ];
}