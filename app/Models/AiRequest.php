<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiRequest extends Model
{
    protected $fillable = [
        'request_uid',
        'idempotency_key',
        'visitor_id',
        'customer_id',
        'session_id',
        'feature_key',
        'provider',
        'model',
        'status',
        'prompt_tokens',
        'completion_tokens',
        'cost_usd',
        'latency_ms',
        'error_code',
        'consent_state',
        'payload_json',
    ];

    protected $casts = [
        'consent_state' => 'array',
        'payload_json' => 'array',
        'cost_usd' => 'decimal:6',
    ];
}
