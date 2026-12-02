<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeQuestionVersion extends Model
{
    protected $guarded = [];

    protected $casts = [
        'options' => 'array',
    ];

    public function question()
    {
        return $this->belongsTo(KnowledgeQuestion::class, 'knowledge_question_id');
    }
}
