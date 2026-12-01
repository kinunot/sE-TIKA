<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeOption extends Model
{
    protected $guarded = [];

    protected $casts = ['is_correct' => 'boolean'];

    // Correct answers are never sent to the browser with the question.
    protected $hidden = ['is_correct'];
}
