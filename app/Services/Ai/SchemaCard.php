<?php

namespace App\Services\Ai;

class SchemaCard
{
    public function forModule(string $module): array
    {
        $tables = [
            'products' => ['id', 'name', 'category_id', 'new_price', 'old_price', 'status'],
            'product_variants' => ['id', 'product_id', 'title', 'price_override', 'sale_price', 'discount_price', 'attributes_json'],
            'variant_stocks' => ['variant_id', 'available', 'on_hand'],
            'categories' => ['id', 'name', 'parent_id', 'status'],
        ];

        return [
            'module' => $module,
            'tables' => array_slice($tables, 0, (int) config('ai.max_context_tables', 10), true),
            'rules' => [
                'query_plan_keys' => config('ai.query_plan_keys'),
                'sorts' => config('ai.sorts'),
                'no_sql' => true,
            ],
        ];
    }
}
