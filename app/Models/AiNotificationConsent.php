<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiNotificationConsent extends Model
{
    protected $fillable = [
        'subject_type',
        'subject_id',
        'channel',
        'granted',
        'source',
        'granted_at',
        'revoked_at',
    ];

    protected $casts = [
        'granted' => 'boolean',
        'granted_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
