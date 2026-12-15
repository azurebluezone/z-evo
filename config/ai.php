<?php

return [
    'enabled' => env('AI_GLOBAL_ENABLED', false),
    // Deterministic system identity. It is sent as outbound request headers
    // (X-System-Identity, X-System-Owner, X-System-Organization, X-System-
    // Platform) and used by the default persona, so both carry one value set.
    'identity' => [
        'system' => env('AI_SYSTEM_IDENTITY', 'ZombieCoder'),
        'owner' => env('AI_SYSTEM_OWNER', 'Sahon Srabon'),
        'organization' => env('AI_SYSTEM_ORGANIZATION', 'Developer Zone'),
        'platform' => env('AI_SYSTEM_PLATFORM', 'Z Evo'),
    ],
    'base_url' => env('AI_BASE_URL', 'http://127.0.0.1:5050'),
    'token' => env('AI_GATEWAY_TOKEN'),
    'model' => env('AI_MODEL', 'auto'),
    'timeout' => (int) env('AI_TIMEOUT', 60),
    'retry' => 1,
    'queue_connection' => env('AI_QUEUE_CONNECTION', 'sync'),
    'queue_name' => env('AI_QUEUE_NAME', 'ai'),
    'pin_ttl' => (int) env('AI_PIN_TTL', 900),
    'daily_budget_usd' => (float) env('AI_DAILY_BUDGET_USD', 0),
    'retention_days' => (int) env('AI_RETENTION_DAYS', 90),
    'image_retention_hours' => (int) env('AI_IMAGE_RETENTION_HOURS', 24),
    'max_context_tables' => (int) env('AI_MAX_CONTEXT_TABLES', 10),
    'vision_timeout' => (int) env('AI_VISION_TIMEOUT', 45),
    'vision' => [
        'provider' => filter_var(env('AI_VISION_PROVIDER', true), FILTER_VALIDATE_BOOL),
        'model' => env('AI_VISION_MODEL', 'auto'),
        'disk' => env('AI_VISION_DISK', 'local'),
        'path' => env('AI_VISION_PATH', 'ai-vision'),
        'max_dimension' => (int) env('AI_VISION_MAX_DIMENSION', 1024),
        'jpeg_quality' => (int) env('AI_VISION_JPEG_QUALITY', 82),
        'threshold' => (float) env('AI_VISUAL_THRESHOLD', 0.75),
        'daily_limit' => (int) env('AI_VISUAL_DAILY_LIMIT', 50),
    ],
    'embedding' => [
        'model' => env('AI_EMBEDDING_MODEL', 'dhash64'),
    ],
    'modules' => [
        'M13_NL_PRODUCT_SEARCH' => ['feature' => 'ai_nl_search', 'max_limit' => 24],
        'M14_VOICE_PRODUCT_SEARCH' => ['feature' => 'ai_voice_search', 'max_limit' => 24],
        'M15_VISUAL_PRODUCT_SEARCH' => ['feature' => 'ai_visual_search', 'max_limit' => 12],
        'M10_PRODUCT_RECOMMENDATION' => ['feature' => 'ai_recommendation', 'max_limit' => 12],
    ],
    'query_plan_keys' => ['category_id', 'min_price', 'max_price', 'color', 'size', 'stock_min', 'sort', 'limit'],
    'sorts' => ['relevance', 'price_asc', 'price_desc', 'newest'],
    'rate_limit' => ['ip' => 20, 'pin' => 10, 'window' => 60],
    'cost_per_1k_prompt' => (float) env('AI_COST_PROMPT_1K', 0),
    'cost_per_1k_completion' => (float) env('AI_COST_COMPLETION_1K', 0),
    // Admin display only: the shop's spend is tracked in USD, so the usage
    // page multiplies by this rate to show a taka figure. It is a display
    // conversion, not a billing source.
    'bdt_per_usd' => (float) env('AI_BDT_PER_USD', 120),
];
