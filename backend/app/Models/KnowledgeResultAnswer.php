<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeResultAnswer extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'options_snapshot' => 'array',
        'is_correct' => 'boolean',
        'answered_at' => 'datetime',
    ];

    public function result()
    {
        return $this->belongsTo(KnowledgeResult::class, 'knowledge_result_id');
    }

    public function question()
    {
        return $this->belongsTo(KnowledgeQuestion::class, 'knowledge_question_id');
    }

    public function version()
    {
        return $this->belongsTo(KnowledgeQuestionVersion::class, 'knowledge_question_version_id');
    }
}
