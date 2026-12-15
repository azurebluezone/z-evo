<?php

namespace App\Services\Ai;

class ResponseValidator
{
    private const TOP_KEYS = ['module', 'request_id', 'pin', 'answer', 'query_plan', 'product_ids', 'confidence', 'warnings'];

    public function validate(array $data, array $context): array
    {
        if (array_diff(array_keys($data), self::TOP_KEYS) !== []) {
            throw new AiValidationException('unknown_key');
        }

        foreach (self::TOP_KEYS as $key) {
            if (! array_key_exists($key, $data)) {
                throw new AiValidationException('missing_'.$key);
            }
        }

        if (! is_string($data['module']) || $data['module'] !== (string) $context['module']) {
            throw new AiValidationException('module_mismatch');
        }

        if (! is_string($data['request_id']) || ! hash_equals((string) $context['request_id'], $data['request_id'])) {
            throw new AiValidationException('request_id_mismatch');
        }

        if (! is_string($data['pin']) || ! hash_equals((string) $context['pin_hash'], hash('sha256', $data['pin']))) {
            throw new AiValidationException('pin_mismatch');
        }

        if (! is_string($data['answer']) || $data['answer'] === '' || mb_strlen($data['answer']) > 2000) {
            throw new AiValidationException('answer_invalid');
        }

        if (preg_match('/<[^>]+>/', $data['answer']) === 1) {
            throw new AiValidationException('answer_html');
        }

        if (! is_array($data['query_plan'])) {
            throw new AiValidationException('plan_invalid');
        }

        $plan = $this->plan($data['query_plan'], (string) $context['module']);

        if (! is_array($data['product_ids']) || count($data['product_ids']) > 24) {
            throw new AiValidationException('product_ids_invalid');
        }

        foreach ($data['product_ids'] as $id) {
            if (! is_int($id) || $id < 1) {
                throw new AiValidationException('product_id_invalid');
            }
        }

        if (! is_numeric($data['confidence']) || (float) $data['confidence'] < 0 || (float) $data['confidence'] > 1) {
            throw new AiValidationException('confidence_invalid');
        }

        if (! is_array($data['warnings'])) {
            throw new AiValidationException('warnings_invalid');
        }

        $warnings = [];

        foreach ($data['warnings'] as $warning) {
            if (! is_string($warning) || mb_strlen($warning) > 300 || $this->unsafe($warning, false)) {
                throw new AiValidationException('warning_invalid');
            }

            $warnings[] = $warning;
        }

        return [
            'module' => $data['module'],
            'request_id' => $data['request_id'],
            'answer' => $data['answer'],
            'query_plan' => $plan,
            'product_ids' => array_values(array_unique($data['product_ids'])),
            'confidence' => (float) $data['confidence'],
            'warnings' => $warnings,
        ];
    }

    private function plan(array $plan, string $module): array
    {
        $allowed = ['category_id', 'min_price', 'max_price', 'color', 'size', 'stock_min', 'sort', 'limit'];

        if (array_diff(array_keys($plan), $allowed) !== []) {
            throw new AiValidationException('plan_unknown_key');
        }

        foreach (['category_id', 'stock_min', 'limit'] as $key) {
            if (array_key_exists($key, $plan) && $plan[$key] !== null) {
                if (! is_int($plan[$key]) || $plan[$key] < 0) {
                    throw new AiValidationException('plan_'.$key);
                }
            }
        }

        foreach (['min_price', 'max_price'] as $key) {
            if (array_key_exists($key, $plan) && $plan[$key] !== null) {
                if (! is_numeric($plan[$key]) || (float) $plan[$key] < 0) {
                    throw new AiValidationException('plan_'.$key);
                }
            }
        }

        foreach (['color', 'size'] as $key) {
            if (array_key_exists($key, $plan) && $plan[$key] !== null) {
                if (! is_string($plan[$key]) || mb_strlen($plan[$key]) > 40 || $this->unsafe($plan[$key])) {
                    throw new AiValidationException('plan_'.$key);
                }
            }
        }

        if (isset($plan['sort']) && (! is_string($plan['sort']) || ! in_array($plan['sort'], (array) config('ai.sorts'), true))) {
            throw new AiValidationException('plan_sort');
        }

        if (isset($plan['min_price'], $plan['max_price']) && (float) $plan['min_price'] > (float) $plan['max_price']) {
            throw new AiValidationException('plan_price_range');
        }

        $limit = isset($plan['limit']) ? (int) $plan['limit'] : 12;
        $max = (int) config('ai.modules.'.$module.'.max_limit', 12);
        $clean['limit'] = max(1, min($limit, $max));

        foreach (['category_id', 'stock_min'] as $key) {
            $clean[$key] = isset($plan[$key]) ? (int) $plan[$key] : null;
        }

        foreach (['min_price', 'max_price'] as $key) {
            $clean[$key] = isset($plan[$key]) ? (float) $plan[$key] : null;
        }

        foreach (['color', 'size'] as $key) {
            $clean[$key] = isset($plan[$key]) ? trim((string) $plan[$key]) : null;
        }

        $clean['sort'] = $plan['sort'] ?? 'relevance';

        return $clean;
    }

    private function unsafe(string $value, bool $strict = true): bool
    {
        $pattern = $strict
            ? '/\b(drop|truncate|insert|update|delete|alter|create|select|union|information_schema|mysql|users)\b|--|;/i'
            : '/\b(drop|truncate|insert|update|delete|alter|create|select|union|information_schema|mysql|users)\b|--/i';

        return preg_match($pattern, $value) === 1;
    }
}
