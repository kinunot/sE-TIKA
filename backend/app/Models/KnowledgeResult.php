<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $score
 * @property int $total
 * @property array|null $answers
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class KnowledgeResult extends Model
{
    protected $guarded = [];

    protected $casts = [
        'answers' => 'array',
        'completed_at' => 'datetime',
    ];

    public function answerSnapshots()
    {
        return $this->hasMany(KnowledgeResultAnswer::class);
    }
}
