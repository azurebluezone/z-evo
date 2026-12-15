<?php

namespace App\Services\Ai;

use InvalidArgumentException;

class DataSanitizer
{
    public const PII_PATTERNS = [
        'email' => '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu',
        'phone' => '/(?<!\d)(?:\+?88)?01[3-9]\d{8}(?!\d)/u',
        'phone_intl' => '/(?<!\d)\+\d{8,15}(?!\d)/u',
        'ip' => '/(?<!\d)(?:\d{1,3}\.){3}\d{1,3}(?!\d)/u',
        'card' => '/(?<!\d)(?:\d[ -]?){13,19}(?!\d)/u',
    ];

    public function sanitize(string $query, string $module, array $consent = []): array
    {
        if (! is_array(config('ai.modules.'.$module))) {
            throw new InvalidArgumentException('module_not_allowed');
        }

        $clean = strip_tags($query);
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? '';
        $removed = [];

        foreach (self::PII_PATTERNS as $name => $pattern) {
            if (preg_match($pattern, $clean) === 1) {
                $removed[] = $name;
                $clean = preg_replace($pattern, ' ', $clean) ?? $clean;
            }
        }

        $clean = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        if ($clean === '') {
            throw new InvalidArgumentException('query_empty');
        }

        if (mb_strlen($clean) > 500) {
            $clean = mb_substr($clean, 0, 500);
        }

        return [
            'query' => $clean,
            'module' => $module,
            'removed' => array_values(array_unique($removed)),
            'consent' => [
                'analytics' => (bool) ($consent['analytics'] ?? false),
                'marketing' => (bool) ($consent['marketing'] ?? false),
            ],
        ];
    }

    public function redactText(string $text): array
    {
        $clean = $text;
        $removed = [];

        foreach (self::PII_PATTERNS as $name => $pattern) {
            if (preg_match($pattern, $clean) === 1) {
                $removed[] = $name;
                $clean = preg_replace($pattern, '[redacted]', $clean) ?? $clean;
            }
        }

        return ['text' => $clean, 'removed' => array_values(array_unique($removed))];
    }

    public function providerPayload(array $sanitized, string $pin, string $requestId): array
    {
        return [
            'request_id' => $requestId,
            'pin' => $pin,
            'module' => $sanitized['module'],
            'input' => ['query' => $sanitized['query']],
            'consent' => $sanitized['consent'],
        ];
    }
}
