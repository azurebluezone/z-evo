<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One background-removal attempt in the audit trail.
 *
 * The table has no API key column: only the provider snapshot, the outcome,
 * the reason, the HTTP status, the quality percentage and the timing. The
 * audit trail must never store the API key, and the reason text never carries
 * it either; this model deliberately has no api_key field.
 */
class RemovalAttemptLog extends Model
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    protected $fillable = [
        'removal_provider_id',
        'provider_name',
        'provider_type',
        'image',
        'outcome',
        'reason',
        'http_status',
        'quality_percent',
        'duration_ms',
        'attempted_at',
    ];

    protected $casts = [
        'http_status' => 'integer',
        'quality_percent' => 'float',
        'duration_ms' => 'integer',
        'attempted_at' => 'datetime',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(RemovalProvider::class, 'removal_provider_id');
    }

    public function succeeded(): bool
    {
        return $this->outcome === self::SUCCESS;
    }

    public function outcomeLabel(): string
    {
        return $this->succeeded() ? 'Success' : 'Failed';
    }
}
