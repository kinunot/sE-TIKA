<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $category
 * @property string $message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Feedback extends Model
{
    protected $guarded = [];

    protected $table = 'feedback';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
