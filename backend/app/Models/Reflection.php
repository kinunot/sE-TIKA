<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $attempt_id
 * @property int $user_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Reflection extends Model
{
    protected $guarded = [];

    public function attempt()
    {
        return $this->belongsTo(Attempt::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    protected $casts = [
        'reviewed' => 'boolean',
        'reviewed_at' => 'datetime',
    ];
}
