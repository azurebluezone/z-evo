<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SeoMeta extends Model
{
    use HasFactory;

    protected $table = 'seo_meta_tags';

    protected $fillable = [
        'model_type',
        'model_id',
        'meta_title',
        'meta_title_source',
        'meta_description',
        'meta_description_source',
        'meta_image',
        'meta_keywords',
        'canonical_url',
        'canonical_url_source',
        'robots',
        'og_title',
        'og_description',
        'og_image',
        'twitter_title',
        'twitter_description',
        'twitter_image',
    ];

    public function model()
    {
        return $this->morphTo();
    }
}
