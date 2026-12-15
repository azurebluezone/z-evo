<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiFeature extends Model
{
    protected $fillable = [
        'key',
        'enabled',
        'rollout_percent',
        'daily_budget_usd',
        'updated_by',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'rollout_percent' => 'integer',
        'daily_budget_usd' => 'decimal:2',
    ];
}
