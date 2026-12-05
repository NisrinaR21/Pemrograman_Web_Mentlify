<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    /**
     * Status booking yang menunggu keputusan manual Admin (SRS 5.5, BOOK-13/14).
     * Menggantikan nilai lama 'sengketa'.
     */
    public const STATUS_PENINJAUAN = 'peninjauan_admin';

    /**
     * Status saat sesi berjalan secara operasional: check-in, OTP, dan laporan
     * Mentor tidak hadir masih mungkin dilakukan.
     */
    public const LIVE = ['dikonfirmasi', 'berlangsung'];

    /**
     * Status yang masih memegang slot (SRS 4.9).
     */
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
