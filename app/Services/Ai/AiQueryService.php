<?php

namespace App\Services\Ai;

use App\Models\AiFeature;
use App\Models\AiPersona;
use App\Models\AiRequest;
use App\Models\Product;
use App\Support\MediaPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AiQueryService
{
    public function __construct(
        private ProviderAdapter $gateway,
        private DataSanitizer $sanitizer,
        private ResponseValidator $validator,
        private PinService $pins,
        private SchemaCard $schema,
    ) {
    }

    public function create(string $module, string $query, array $consent, string $sessionId, string $pin, ?string $idempotencyKey = null): AiRequest
    {
        $sanitized = $this->sanitizer->sanitize($query, $module, $consent);

        if ($idempotencyKey) {
            $existing = AiRequest::where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                return $existing;
            }
        }

        $cacheKey = 'ai.query.'.hash('sha256', $module.'|'.$sanitized['query']);
        $cachedUid = Cache::get($cacheKey);

        if (is_string($cachedUid)) {
            $cached = AiRequest::where('request_uid', $cachedUid)->first();

            if ($cached && in_array($cached->status, ['queued', 'streaming', 'done'], true)) {
                return $cached;
            }
        }

        $featureKey = (string) config('ai.modules.'.$module.'.feature', 'ai_nl_search');
        $this->assertBudget($featureKey);

        $uid = (string) Str::ulid();
        $sessionHash = sha1($sessionId);

        $row = AiRequest::create([
            'request_uid' => $uid,
            'idempotency_key' => $idempotencyKey,
            'visitor_id' => null,
            'customer_id' => null,
            'session_id' => $sessionHash,
            'feature_key' => $featureKey,
            'provider' => 'gateway',
            'model' => (string) config('ai.model', 'auto'),
            'status' => 'queued',
            'consent_state' => $sanitized['consent'],
            'payload_json' => [
                'query' => $sanitized['query'],
                'module' => $module,
                'removed' => $sanitized['removed'],
                'pin_hash' => hash('sha256', $pin),
                'session_hash' => $sessionHash,
            ],
        ]);

        Cache::put('ai.pin.'.$uid, $pin, (int) config('ai.pin_ttl', 900));
        Cache::put($cacheKey, $uid, 600);
        Cache::forget('ai.stream.'.$uid);

        return $row;
    }

    public function process(AiRequest $row): void
    {
        if (in_array($row->status, ['done', 'failed', 'cancelled'], true)) {
            return;
        }

        $started = microtime(true);
        $payload = $row->payload_json ?? [];
        $pin = Cache::get('ai.pin.'.$row->request_uid);

        $row->status = 'streaming';
        $row->save();

        if (! is_string($pin)) {
            $this->fallback($row, 'pin_missing', $started);

            return;
        }

        try {
            $payload['pin_hash'] = $payload['pin_hash'] ?? hash('sha256', $pin);
            $requestPayload = $this->providerPayload($row, $pin);
            $delta = function (string $token) use ($row): void {
                $key = 'ai.stream.'.$row->request_uid;
                $tokens = Cache::get($key, []);

                if (! is_array($tokens)) {
                    $tokens = [];
                }

                $tokens[] = $token;
                Cache::put($key, $tokens, 300);
            };

            if (! $this->gateway->healthy()) {
                throw new RuntimeException('gateway_health');
            }

            $response = $this->gateway->complete($requestPayload, $delta);
            $content = (string) ($response['choices'][0]['message']['content'] ?? '');
            $context = [
                'module' => $payload['module'],
                'request_id' => $row->request_uid,
                'pin_hash' => $payload['pin_hash'],
            ];

            try {
                $result = $this->validator->validate($this->decode($content), $context);
            } catch (AiValidationException) {
                $content = $this->repair($requestPayload, $content);
                $result = $this->validator->validate($this->decode($content), $context);
            }

            $result['product_ids'] = $this->executePlan($result['query_plan']);
            $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];

            $row->status = 'done';
            $row->error_code = null;
            $row->prompt_tokens = (int) ($usage['prompt_tokens'] ?? 0);
            $row->completion_tokens = (int) ($usage['completion_tokens'] ?? 0);
            $row->cost_usd = $this->cost($row->prompt_tokens, $row->completion_tokens);
            $row->latency_ms = (int) round((microtime(true) - $started) * 1000);
            $row->payload_json = array_merge($payload, ['result' => $result]);
            $row->save();

            Cache::forget('ai.pin.'.$row->request_uid);
        } catch (Throwable $error) {
            $this->fallback($row, $error->getMessage(), $started);
        }
    }

    public function result(AiRequest $row): array
    {
        $payload = $row->payload_json ?? [];
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : [];
        $ids = is_array($result['product_ids'] ?? null) ? $result['product_ids'] : [];
        $plan = is_array($result['query_plan'] ?? null) ? $result['query_plan'] : [];

        return [
            'request_uid' => $row->request_uid,
            'status' => $row->status,
            'module' => $payload['module'] ?? null,
            'answer' => $result['answer'] ?? null,
            'query_plan' => $result['query_plan'] ?? null,
            'product_ids' => $ids,
            'products' => $this->cards($ids, $plan),
            'confidence' => $result['confidence'] ?? null,
            'warnings' => $result['warnings'] ?? [],
            'error_code' => $row->error_code,
            'latency_ms' => $row->latency_ms,
        ];
    }

    public function variantColors(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $colors = [];

        if ($ids === []) {
            return $colors;
        }

        $variants = DB::table('product_variants')
            ->whereIn('product_id', $ids)
            ->where('status', 1)
            ->get(['product_id', 'attributes_json']);

        foreach ($variants as $variant) {
            $decoded = json_decode((string) $variant->attributes_json, true);
            $color = trim((string) ($decoded['attrs']['color'] ?? ''));

            if ($color !== '') {
                $colors[(int) $variant->product_id][strtolower($color)] = $color;
            }
        }

        return $colors;
    }

    public function cards(array $ids, array $plan, array $extra = []): array
    {
        $products = $this->products($ids, $plan);

        foreach ($products as &$product) {
            $data = $extra[(string) $product['id']] ?? $extra[$product['id']] ?? null;

            if (! is_array($data)) {
                continue;
            }

            $chips = [];

            if (isset($data['score'])) {
                $chips[] = 'Image match '.(int) round(((float) $data['score']) * 100).'%';
            }

            if (! empty($data['color'])) {
                $chips[] = 'Colour: '.$data['color'];
            }

            $product['chips'] = array_values(array_unique(array_merge($chips, $product['chips'])));
            $product['visual_score'] = isset($data['score']) ? round((float) $data['score'], 3) : null;
        }

        unset($product);

        return $products;
    }

    private function products(array $ids, array $plan): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $products = [];

        if ($ids === []) {
            return $products;
        }

        $models = Product::query()
            ->with('image')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
        $stock = $this->availableByProduct($ids);
        $variantFacts = $this->variantFacts($ids);

        foreach ($ids as $id) {
            $product = $models->get($id);

            if ($product === null) {
                continue;
            }

            $available = (int) ($stock[$id] ?? 0);
            $price = (float) ($product->new_price ?? 0);
            $oldPrice = (float) ($product->old_price ?? 0);
            $variant = $variantFacts[$id] ?? [];
            $products[] = [
                'id' => (int) $product->id,
                'name' => (string) $product->name,
                'url' => route('product', $product->slug ?: $product->id),
                'image' => MediaPath::product($product),
                'price' => $price,
                'old_price' => $oldPrice,
                'in_stock' => $available > 0,
                'stock' => $available,
                'unit' => $product->pro_unit ?: null,
                'variants' => $variant['labels'] ?? [],
                'chips' => $this->reasonChips($plan, $price, $oldPrice, $available, $variant),
            ];
        }

        return $products;
    }

    private function variantFacts(array $ids): array
    {
        $variants = DB::table('product_variants')
            ->whereIn('product_id', $ids)
            ->where('status', 1)
            ->get(['id', 'product_id', 'attributes_json']);

        if ($variants->isEmpty()) {
            return [];
        }

        $variantIds = $variants->pluck('id')->all();
        $stocks = DB::table('variant_stocks')
            ->whereIn('variant_id', $variantIds)
            ->get(['variant_id', 'available', 'reserved'])
            ->keyBy('variant_id');
        $reserved = [];

        if (Schema::hasTable('inventory_reservations')) {
            $reserved = DB::table('inventory_reservations')
                ->whereIn('variant_id', $variantIds)
                ->where('expires_at', '>', now())
                ->selectRaw('variant_id, SUM(qty) as qty')
                ->groupBy('variant_id')
                ->pluck('qty', 'variant_id')
                ->all();
        }

        $facts = [];

        foreach ($variants as $variant) {
            $stock = $stocks->get($variant->id);
            $available = max(0, (int) ($stock->available ?? 0) - (int) ($stock->reserved ?? 0) - (int) ($reserved[$variant->id] ?? 0));

            if ($available <= 0) {
                continue;
            }

            $decoded = json_decode((string) $variant->attributes_json, true);
            $attrs = is_array($decoded['attrs'] ?? null) ? $decoded['attrs'] : [];
            $labels = [];
            $sizes = [];
            $colors = [];

            foreach (['size', 'color'] as $key) {
                $value = trim((string) ($attrs[$key] ?? ''));

                if ($value === '') {
                    continue;
                }

                $labels[] = ucfirst($key).': '.$value;

                if ($key === 'size') {
                    $sizes[strtolower($value)] = $value;
                } else {
                    $colors[strtolower($value)] = $value;
                }
            }

            if ($labels === []) {
                continue;
            }

            $productId = (int) $variant->product_id;
            $facts[$productId]['labels'] = array_values(array_unique(array_merge($facts[$productId]['labels'] ?? [], $labels)));
            $facts[$productId]['sizes'] = ($facts[$productId]['sizes'] ?? []) + $sizes;
            $facts[$productId]['colors'] = ($facts[$productId]['colors'] ?? []) + $colors;
        }

        return $facts;
    }

    public function availableByProduct(array $ids): array
    {
        $stock = DB::table('product_variants as v')
            ->leftJoin('variant_stocks as s', 's.variant_id', '=', 'v.id')
            ->whereIn('v.product_id', $ids)
            ->where('v.status', 1)
            ->groupBy('v.product_id')
            ->selectRaw('v.product_id, COALESCE(SUM(GREATEST(COALESCE(s.available, 0) - COALESCE(s.reserved, 0), 0)), 0) as qty')
            ->pluck('qty', 'product_id')
            ->map(fn ($qty) => (int) $qty)
            ->all();

        if (! Schema::hasTable('inventory_reservations')) {
            return $stock;
        }

        $variantToProduct = DB::table('product_variants')
            ->whereIn('product_id', $ids)
            ->where('status', 1)
            ->pluck('product_id', 'id')
            ->all();

        if ($variantToProduct === []) {
            return $stock;
        }

        $reserved = DB::table('inventory_reservations')
            ->whereIn('variant_id', array_keys($variantToProduct))
            ->where('expires_at', '>', now())
            ->selectRaw('variant_id, SUM(qty) as qty')
            ->groupBy('variant_id')
            ->pluck('qty', 'variant_id')
            ->all();

        foreach ($reserved as $variantId => $qty) {
            $productId = (int) ($variantToProduct[$variantId] ?? 0);

            if ($productId > 0) {
                $stock[$productId] = max(0, (int) ($stock[$productId] ?? 0) - (int) $qty);
            }
        }

        return $stock;
    }

    private function reasonChips(array $plan, float $price, float $oldPrice, int $available, array $variant): array
    {
        $chips = [];

        if (isset($plan['max_price']) && (float) $plan['max_price'] > 0 && $price <= (float) $plan['max_price']) {
            $chips[] = 'Under Tk '.number_format((float) $plan['max_price']);
        }

        if ($available > 0) {
            $chips[] = 'Stock: '.number_format($available);
        }

        $color = is_string($plan['color'] ?? null) ? strtolower(trim($plan['color'])) : '';

        if ($color !== '' && isset($variant['colors'][$color])) {
            $chips[] = 'Color: '.$variant['colors'][$color];
        }

        $size = is_string($plan['size'] ?? null) ? strtolower(trim($plan['size'])) : '';

        if ($size !== '' && isset($variant['sizes'][$size])) {
            $chips[] = 'Size: '.$variant['sizes'][$size];
        }

        if ($oldPrice > $price && $oldPrice > 0) {
            $chips[] = 'Save '.(int) round((($oldPrice - $price) / $oldPrice) * 100).'%';
        }

        return $chips;
    }

    public function fallback(AiRequest $row, string $reason, ?float $started = null): void
    {
        $payload = $row->payload_json ?? [];
        $query = (string) ($payload['query'] ?? '');
        $ids = Product::query()
            ->where('status', 1)
            ->where('name', 'like', '%'.$query.'%')
            ->orderByDesc('id')
            ->limit(5)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $row->status = 'done';
        $row->error_code = 'fallback_'.substr(preg_replace('/[^a-z0-9_]+/i', '_', $reason) ?? 'error', 0, 48);
        $row->latency_ms = $started === null ? $row->latency_ms : (int) round((microtime(true) - $started) * 1000);
        $row->payload_json = array_merge($payload, [
            'result' => [
                'module' => $payload['module'] ?? null,
                'request_id' => $row->request_uid,
                'answer' => 'Gateway unavailable. Local matches are shown.',
                'query_plan' => ['limit' => 5, 'sort' => 'relevance'],
                'product_ids' => $ids,
                'confidence' => 0.0,
                'warnings' => ['fallback:'.$reason],
            ],
        ]);
        $row->save();

        Cache::forget('ai.pin.'.$row->request_uid);
    }

    public function executePlan(array $plan): array
    {
        $query = Product::query()->where('status', 1);

        if (! empty($plan['category_id'])) {
            $query->where('category_id', (int) $plan['category_id']);
        }

        if (isset($plan['min_price'])) {
            $query->where('new_price', '>=', (float) $plan['min_price']);
        }

        if (isset($plan['max_price'])) {
            $query->where('new_price', '<=', (float) $plan['max_price']);
        }

        if (! empty($plan['color']) || ! empty($plan['size']) || isset($plan['stock_min'])) {
            $query->whereExists(function ($sub) use ($plan): void {
                $sub->select(DB::raw('1'))
                    ->from('product_variants')
                    ->whereColumn('product_variants.product_id', 'products.id');

                if (! empty($plan['color'])) {
                    $sub->where('product_variants.attributes_json->attrs->color', $plan['color']);
                }

                if (! empty($plan['size'])) {
                    $sub->where('product_variants.attributes_json->attrs->size', $plan['size']);
                }

                if (isset($plan['stock_min'])) {
                    $sub->whereExists(function ($stock) use ($plan): void {
                        $stock->select(DB::raw('1'))
                            ->from('variant_stocks')
                            ->whereColumn('variant_stocks.variant_id', 'product_variants.id')
                            ->where('variant_stocks.available', '>=', (int) $plan['stock_min']);
                    });
                }
            });
        }

        match ($plan['sort'] ?? 'relevance') {
            'price_asc' => $query->orderBy('new_price'),
            'price_desc' => $query->orderByDesc('new_price'),
            'newest' => $query->orderByDesc('id'),
            default => $query->orderByDesc('feature_product')->orderByDesc('id'),
        };

        return $query->limit((int) ($plan['limit'] ?? 12))->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function providerPayload(AiRequest $row, string $pin): array
    {
        $payload = $row->payload_json ?? [];
        $sanitized = [
            'query' => (string) ($payload['query'] ?? ''),
            'module' => (string) ($payload['module'] ?? ''),
            'consent' => $row->consent_state ?? ['analytics' => false, 'marketing' => false],
        ];
        $envelope = $this->sanitizer->providerPayload($sanitized, $pin, $row->request_uid);
        $schema = $this->schema->forModule($sanitized['module']);

        $system = 'You are a product search planner for a storefront. Return one JSON object only. '
            .'Required keys: module, request_id, pin, answer, query_plan, product_ids, confidence, warnings. '
            .'Use the exact request_id and pin from the input. query_plan accepts only: category_id, min_price, max_price, color, size, stock_min, sort, limit. '
            .'Never write SQL, never mention tables, users, credentials or tools. Prices are BDT. limit must be an integer. confidence is 0 to 1. '
            .'Schema card: '.json_encode($schema);

        $persona = AiPersona::query()->published()->orderByDesc('published_at')->first();
        if ($persona !== null) {
            $system .= "\nPersona rules for the answer text: ".$persona->preview();
        }

        return [
            'model' => (string) config('ai.model', 'auto'),
            'temperature' => 0,
            'max_tokens' => 900,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => $system,
                ],
                [
                    'role' => 'user',
                    'content' => json_encode($envelope),
                ],
            ],
        ];
    }

    private function repair(array $requestPayload, string $content): string
    {
        $requestPayload['messages'][] = ['role' => 'assistant', 'content' => $content];
        $requestPayload['messages'][] = [
            'role' => 'user',
            'content' => 'Rewrite the previous answer as one valid JSON object with exactly the required keys. Return JSON only.',
        ];

        $response = $this->gateway->complete($requestPayload);

        return (string) ($response['choices'][0]['message']['content'] ?? '');
    }

    private function decode(string $content): array
    {
        $content = trim($content);
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/', '', $content) ?? $content;
        $start = strpos($content, '{');
        $end = strrpos($content, '}');

        if ($start !== false && $end !== false && $end > $start) {
            $content = substr($content, $start, $end - $start + 1);
        }

        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            throw new AiValidationException('json_invalid');
        }

        return $decoded;
    }

    public function assertBudget(?string $featureKey = null): void
    {
        if ($featureKey !== null) {
            $feature = AiFeature::query()->where('key', $featureKey)->first();
            $featureBudget = (float) ($feature->daily_budget_usd ?? 0);

            if ($featureBudget > 0) {
                $featureSpent = (float) AiRequest::query()
                    ->where('feature_key', $featureKey)
                    ->whereDate('created_at', today())
                    ->sum('cost_usd');

                if ($featureSpent >= $featureBudget) {
                    throw new RuntimeException('budget_exhausted');
                }
            }
        }

        $budget = (float) config('ai.daily_budget_usd', 0);

        if ($budget <= 0) {
            return;
        }

        $spent = (float) AiRequest::query()->whereDate('created_at', today())->sum('cost_usd');

        if ($spent >= $budget) {
            throw new RuntimeException('budget_exhausted');
        }
    }

    private function cost(int $prompt, int $completion): float
    {
        return round(
            ($prompt / 1000) * (float) config('ai.cost_per_1k_prompt', 0)
            + ($completion / 1000) * (float) config('ai.cost_per_1k_completion', 0),
            6
        );
    }
}
