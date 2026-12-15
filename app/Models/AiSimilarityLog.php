<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSimilarityLog extends Model
{
    protected $fillable = [
        'request_id',
        'query_image_hash',
        'matched_product_id',
        'score',
        'threshold',
        'accepted',
    ];

    protected $casts = [
        'score' => 'float',
        'threshold' => 'float',
        'accepted' => 'boolean',
    ];
}
