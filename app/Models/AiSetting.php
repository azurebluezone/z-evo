<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public static function bool(string $key, bool $default = false): bool
    {
        try {
            $row = static::query()->where('key', $key)->first();
        } catch (\Throwable) {
            return $default;
        }

        if ($row === null || $row->value === null || $row->value === '') {
            return $default;
        }

        return filter_var($row->value, FILTER_VALIDATE_BOOL);
    }

    public static function setBool(string $key, bool $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value ? '1' : '0']
        );
    }
}
