<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    public const STATUS_PENINJAUAN = 'peninjauan_admin';

    public const LIVE = ['dikonfirmasi', 'berlangsung'];

    public const ACTIVE = ['menunggu', 'dikonfirmasi', 'berlangsung', self::STATUS_PENINJAUAN];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'checkin_at' => 'datetime',
            'checkin_mentor_at' => 'datetime',
            'checkin_mentee_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'otp_locked_at' => 'datetime',
            'promo_allocations' => 'array',
        ];
    }

    public function mentee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentee_id');
    }

    public function mentor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentor_id');
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
