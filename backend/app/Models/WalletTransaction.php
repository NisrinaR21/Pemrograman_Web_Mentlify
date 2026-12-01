<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    // Buku mutasi hanya punya created_at.
    const UPDATED_AT = null;

    protected $guarded = [];
}
