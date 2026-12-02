<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $module_id
 * @property string $slug
 * @property int $number
 * @property string $title
 * @property string $summary
 * @property string $situation
 * @property string $level
 * @property string $recommended_summary
 * @property int $sort
 * @property bool $draft
 */
class Scenario extends Model
{
    protected $guarded = [];

    protected $hidden = ['draft'];

    protected $casts = ['draft' => 'boolean'];

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function options()
    {
        return $this->hasMany(ScenarioOption::class)->orderBy('sort');
    }

    public function attempts()
    {
        return $this->hasMany(Attempt::class);
    }
}
