<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeQuestion extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function options()
    {
        return $this->hasMany(KnowledgeOption::class)->orderBy('sort');
    }

    public function module()
    {
        return $this->belongsTo(Module::class);
    }
}
