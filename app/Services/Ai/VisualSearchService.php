<?php

namespace App\Services\Ai;

use App\Models\AiRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class VisualSearchService
{
    public function __construct(
        private VisionService $vision,
        private VisualMatcher $matcher,
        private AiQueryService $cards,
    ) {
    }

    public function create(Request $request, array $prepared, string $sessionId): AiRequest
    {
        $idempotencyKey = $request->validated('idempotency_key');

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $existing = AiRequest::where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                return $existing;
            }
        }

        $cacheKey = 'ai.visual.uid.'.$prepared['hash'];
        $cachedUid = Cache::get($cacheKey);

        if (is_string($cachedUid)) {
            $cached = AiRequest::where('request_uid', $cachedUid)->first();

            if ($cached && in_array($cached->status, ['queued', 'streaming', 'done'], true)
                && hash_equals((string) ($cached->payload_json['session_hash'] ?? ''), sha1($sessionId))) {
                return $cached;
            }
        }

        $this->cards->assertBudget();
        $uid = (string) Str::ulid();
        $sessionHash = sha1($sessionId);
        $row = AiRequest::create([
            'request_uid' => $uid,
            'idempotency_key' => is_string($idempotencyKey) && $idempotencyKey !== '' ? $idempotencyKey : null,
            'visitor_id' => null,
            'customer_id' => null,
            'session_id' => $sessionHash,
            'feature_key' => 'ai_visual_search',
            'provider' => 'gateway',
            'model' => (string) config('ai.vision.model', 'auto'),
            'status' => 'queued',
            'consent_state' => ['visual' => true],
            'payload_json' => [
                'module' => 'M15_VISUAL_PRODUCT_SEARCH',
                'query' => 'visual:'.$prepared['hash'],
                'image_path' => $prepared['path'],
                'image_hash' => $prepared['hash'],
                'session_hash' => $sessionHash,
                'consent' => ['visual' => true],
            ],
        ]);

        Cache::put($cacheKey, $uid, 600);

        return $row;
    }

    public function process(AiRequest $row): void
    {
        if (in_array($row->status, ['done', 'failed', 'cancelled'], true)) {
            return;
        }

        $started = microtime(true);
        $payload = $row->payload_json ?? [];
        $relative = (string) ($payload['image_path'] ?? '');
        $disk = (string) config('ai.vision.disk', 'local');
        $absolute = $relative === '' ? '' : Storage::disk($disk)->path($relative);
        $row->status = 'streaming';
        $row->save();

        try {
            if ($absolute === '' || ! is_file($absolute)) {
                throw new RuntimeException('image_missing');
            }

            $attributes = $this->vision->analyze(
                ['absolute' => $absolute, 'hash' => (string) ($payload['image_hash'] ?? '')],
                (array) ($row->consent_state ?? []),
            );
            $match = $this->matcher->match($row, $attributes, $absolute);
            $plan = [
                'color' => $match['color'] ?? null,
                'limit' => (int) config('ai.modules.M15_VISUAL_PRODUCT_SEARCH.max_limit', 12),
                'sort' => 'relevance',
            ];
            $result = [
                'module' => 'M15_VISUAL_PRODUCT_SEARCH',
                'request_id' => $row->request_uid,
                'answer' => $this->answer($match),
                'query_plan' => $plan,
                'product_ids' => $match['ids'],
                'confidence' => $match['best'],
                'warnings' => $match['warnings'],
            ];
            $updated = array_merge($payload, [
                'result' => $result,
                'visual' => [
                    'attributes' => $attributes,
                    'source' => $attributes['source'] ?? 'local_pixels',
                    'quality' => $match['quality'],
                    'threshold' => $match['threshold'],
                    'best_score' => $match['best'],
                    'scores' => $match['scores'],
                ],
            ]);
            unset($updated['image_path']);
            $row->status = 'done';
            $row->error_code = null;
            $row->latency_ms = (int) round((microtime(true) - $started) * 1000);
            $row->payload_json = $updated;
            $row->save();
        } catch (Throwable $error) {
            $updated = array_merge($payload, [
                'result' => [
                    'module' => 'M15_VISUAL_PRODUCT_SEARCH',
                    'request_id' => $row->request_uid,
                    'answer' => 'The photo could not be matched. Please try another photo.',
                    'query_plan' => ['limit' => 12, 'sort' => 'relevance'],
                    'product_ids' => [],
                    'confidence' => 0.0,
                    'warnings' => ['visual_failed'],
                ],
            ]);
            unset($updated['image_path']);
            $row->status = 'failed';
            $row->error_code = 'visual_'.substr(preg_replace('/[^a-z0-9_]+/i', '_', $error->getMessage()) ?: 'error', 0, 48);
            $row->latency_ms = (int) round((microtime(true) - $started) * 1000);
            $row->payload_json = $updated;
            $row->save();
        } finally {
            if ($absolute !== '') {
                $this->vision->delete($absolute);
            }
        }
    }

    public function result(AiRequest $row): array
    {
        $payload = $row->payload_json ?? [];
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : [];
        $visual = is_array($payload['visual'] ?? null) ? $payload['visual'] : [];
        $ids = is_array($result['product_ids'] ?? null) ? $result['product_ids'] : [];
        $plan = is_array($result['query_plan'] ?? null) ? $result['query_plan'] : [];
        $scores = is_array($visual['scores'] ?? null) ? $visual['scores'] : [];

        return [
            'request_uid' => $row->request_uid,
            'status' => $row->status,
            'module' => $payload['module'] ?? 'M15_VISUAL_PRODUCT_SEARCH',
            'answer' => $result['answer'] ?? null,
            'query_plan' => $plan,
            'product_ids' => $ids,
            'products' => $this->cards->cards($ids, $plan, $scores),
            'confidence' => $result['confidence'] ?? null,
            'warnings' => $result['warnings'] ?? [],
            'visual' => $visual,
            'error_code' => $row->error_code,
            'latency_ms' => $row->latency_ms,
        ];
    }

    private function answer(array $match): string
    {
        $count = count($match['ids']);
        $best = (int) round(((float) ($match['best'] ?? 0)) * 100);

        if ($count === 0) {
            return 'No close visual match was found in the catalogue.';
        }

        if (($match['quality'] ?? 'close') === 'exact') {
            return 'Found '.$count.' products with a similar look. Best image match '.$best.'%.';
        }

        return 'No exact match. Showing '.$count.' closest products. Best image match '.$best.'%.';
    }
}
