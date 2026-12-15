<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAction extends Model
{
    protected $fillable = [
        'action_type',
        'payload_json',
        'request_id',
        'status',
        'approved_by',
        'executed_at',
        'result_json',
    ];

    protected $casts = [
        'payload_json' => 'array',
        'result_json' => 'array',
        'executed_at' => 'datetime',
        'approved_at' => 'datetime',
        'approval_expires_at' => 'datetime',
        'approval_used_at' => 'datetime',
    ];
}
