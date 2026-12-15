<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiEmbedding extends Model
{
    protected $fillable = [
        'owner_type',
        'owner_id',
        'model',
        'dim',
        'vector_blob',
        'checksum',
        'indexed_at',
    ];

    protected $casts = [
        'dim' => 'integer',
        'indexed_at' => 'datetime',
    ];
}
