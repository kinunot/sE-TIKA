<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string $description
 * @property int $sort
 */
class Module extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scenarios()
    {
        return $this->hasMany(Scenario::class)->orderBy('sort');
    }

    public function knowledgeQuestions()
    {
        return $this->hasMany(KnowledgeQuestion::class);
    }
}
