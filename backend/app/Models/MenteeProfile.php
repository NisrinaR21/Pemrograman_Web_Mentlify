<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class MenteeProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    // Saldo koin, level, dan xp hanya diubah oleh logika server.
    protected $fillable = [
        'bio',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'mentee_topic', 'mentee_id', 'topic_id');
    }
}
