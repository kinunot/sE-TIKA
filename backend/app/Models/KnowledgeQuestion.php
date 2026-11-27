<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeQuestion extends Model
{
    protected $guarded = [];

    public function options()
    {
        return $this->hasMany(KnowledgeOption::class)->orderBy('sort');
    }
}