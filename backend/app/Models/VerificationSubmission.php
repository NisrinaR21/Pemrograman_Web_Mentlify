<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationSubmission extends Model
{
    protected $fillable = [
        'mentor_id',
        'document_type',
        'document_path',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }
}
