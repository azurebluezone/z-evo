<?php

namespace App\Services\Ai;

use App\Models\AiFeature;

class AiFeatureGate
{
    private static ?array $flags = null;

    public function all(): array
    {
        if (self::$flags !== null) {
            return self::$flags;
        }

        try {
            self::$flags = AiFeature::query()
                ->pluck('enabled', 'key')
                ->map(fn ($value) => (bool) $value)
                ->all();
        } catch (\Throwable) {
            self::$flags = [];
        }

        return self::$flags;
    }

    public function enabled(string $key): bool
    {
        return (bool) ($this->all()[$key] ?? false);
    }

    public static function flush(): void
    {
        self::$flags = null;
    }
}
