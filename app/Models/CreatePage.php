<?php

namespace App\Models;

use App\Traits\HasSeoMeta;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CreatePage extends Model
{
    use HasFactory;
    use HasSeoMeta;

    /**
     * Allow-list instead of `$guarded = []`.
     * This controller fed a request-derived array into create()/update();
     * with an open guard any posted key - including `id` - reached a column.
     *
     * Set from the live `CreatePage` schema: every writable column
     * except id/created_at/updated_at.
     */
    protected $fillable = [
        'name',
        'slug',
        'title',
        'description',
        'status',
    ];
}
