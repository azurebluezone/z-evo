<?php

namespace App\Services\Ai;

class AiLogRedactor
{
    private const SENSITIVE_KEYS = [
        'pin',
        'pin_hash',
        'session_hash',
        'session_id',
        'api_key',
        'authorization',
    ];

    public function __construct(private DataSanitizer $sanitizer)
    {
    }

    public function text(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return $this->sanitizer->redactText($value)['text'];
    }

    public function payload(?array $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        return $this->walk($payload);
    }

    private function walk(array $value): array
    {
        $clean = [];

        foreach ($value as $key => $item) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[redacted]';

                continue;
            }

            if (is_array($item)) {
                $clean[$key] = $this->walk($item);

                continue;
            }

            $clean[$key] = is_string($item) ? $this->text($item) : $item;
        }

        return $clean;
    }
}
