<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeatherSnapshot extends Model
{
    protected $fillable = [
        'district_id',
        'observed_at',
        'forecast_for',
        'rain_probability',
        'condition',
        'source',
    ];

    protected $casts = [
        'district_id' => 'integer',
        'observed_at' => 'datetime',
        'forecast_for' => 'datetime',
        'rain_probability' => 'float',
    ];
}
