<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $question
 */
class KnowledgeQuestion extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'version' => 'integer',
    ];

    public function options()
    {
        return $this->hasMany(KnowledgeOption::class)->orderBy('sort');
    }

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function versions()
    {
        return $this->hasMany(KnowledgeQuestionVersion::class)->orderByDesc('version');
    }
}
