<?php

namespace App\Services\Ai;

use App\Models\AiRequest;
use App\Models\Product;
use App\Support\MediaPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class VisualMatcher
{
    public function __construct(private EmbeddingService $embeddings, private AiQueryService $cards)
    {
    }

    public function match(AiRequest $row, array $attributes, string $absolute): array
    {
        $payload = $row->payload_json ?? [];
        $imageHash = (string) ($payload['image_hash'] ?? '');
        $threshold = (float) config('ai.vision.threshold', 0.75);
        $limit = (int) config('ai.modules.M15_VISUAL_PRODUCT_SEARCH.max_limit', 12);
        $color = $this->resolveColor((string) ($attributes['color'] ?? ''));
        $candidates = Product::query()->where('status', 1)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $stock = $this->cards->availableByProduct($candidates);
        $colors = $this->cards->variantColors($candidates);
        $colorMatches = [];

        foreach ($candidates as $id) {
            if ((int) ($stock[$id] ?? 0) <= 0) {
                continue;
            }

            if ($color !== null && isset($colors[$id][$color])) {
                $colorMatches[] = $id;
            }
        }

        $pool = $colorMatches !== [] ? $colorMatches : array_values(array_filter($candidates, fn ($id) => (int) ($stock[$id] ?? 0) > 0));

        if ($pool === []) {
            return [
                'ids' => [],
                'scores' => [],
                'quality' => 'none',
                'best' => 0.0,
                'threshold' => $threshold,
                'warnings' => ['No products are in stock.'],
                'color' => $color,
            ];
        }

        $query = $this->embeddings->dhashFromPath($absolute);
        $scores = [];

        foreach ($pool as $id) {
            $imageScore = $this->imageScore($id, $query);
            $colorScore = ($color !== null && isset($colors[$id][$color])) ? 1.0 : 0.0;
            $score = $color !== null ? (0.7 * $imageScore + 0.3 * $colorScore) : $imageScore;
            $scores[$id] = [
                'score' => round($score, 4),
                'image' => round($imageScore, 4),
                'color' => $colorScore,
            ];
        }

        uasort($scores, fn ($left, $right) => $right['score'] <=> $left['score']);
        $scores = array_slice($scores, 0, $limit, true);
        $best = $scores === [] ? 0.0 : (float) reset($scores)['score'];
        $accepted = $best >= $threshold;
        $warnings = [];

        if ($color !== null && $colorMatches === []) {
            $warnings[] = 'No exact colour match. Showing the closest images.';
        }

        if (! $accepted) {
            $warnings[] = 'No exact match. Showing the closest products.';
        }

        if ($imageHash !== '') {
            $this->log($row, $imageHash, $scores, $threshold);
        }

        return [
            'ids' => array_keys($scores),
            'scores' => $scores,
            'quality' => $accepted ? 'exact' : 'close',
            'best' => round($best, 4),
            'threshold' => $threshold,
            'warnings' => array_values(array_unique($warnings)),
            'color' => $color,
        ];
    }

    private function imageScore(int $productId, array $query): float
    {
        $rows = DB::table('productimages')->where('product_id', $productId)->pluck('image');
        $best = 0.0;

        foreach ($rows as $raw) {
            $path = $this->localPath((string) $raw);

            if ($path === null) {
                continue;
            }

            try {
                $key = 'ai.dhash.'.sha1($path.'|'.(string) filemtime($path).'|'.(string) filesize($path));
                $vector = Cache::remember($key, 86400, fn () => $this->embeddings->dhashFromPath($path));
            } catch (Throwable) {
                continue;
            }

            $best = max($best, $this->similarity($query, $vector));

            if ($best >= 0.999) {
                break;
            }
        }

        return $best;
    }

    private function similarity(array $left, array $right): float
    {
        $count = min(count($left), count($right));

        if ($count === 0) {
            return 0.0;
        }

        $same = 0;

        for ($i = 0; $i < $count; $i++) {
            if (($left[$i] >= 0.5) === ($right[$i] >= 0.5)) {
                $same++;
            }
        }

        return $same / $count;
    }

    private function localPath(string $raw): ?string
    {
        $relative = MediaPath::normalize($raw);

        if ($relative === '' || MediaPath::isRemote($relative)) {
            return null;
        }

        $relative = ltrim($relative, '/');

        if (str_starts_with($relative, 'public/')) {
            $relative = substr($relative, 7);
        }

        $absolute = public_path($relative);

        return is_file($absolute) ? $absolute : null;
    }

    private function resolveColor(string $raw): ?string
    {
        $raw = strtolower(trim(preg_replace('/\s+/', ' ', $raw) ?? ''));

        if ($raw === '') {
            return null;
        }

        $aliases = [
            'skyblue' => 'sky blue',
            'light blue' => 'sky blue',
            'baby blue' => 'sky blue',
            'blush' => 'blush pink',
            'rose' => 'blush pink',
            'light pink' => 'blush pink',
            'baby pink' => 'blush pink',
        ];
        $raw = $aliases[$raw] ?? $raw;
        $available = Cache::remember('ai.visual.colors', 60, function (): array {
            $colors = [];

            foreach (DB::table('product_variants')->where('status', 1)->pluck('attributes_json') as $json) {
                $decoded = json_decode((string) $json, true);
                $value = strtolower(trim((string) ($decoded['attrs']['color'] ?? '')));

                if ($value !== '') {
                    $colors[$value] = true;
                }
            }

            return $colors;
        });

        if (isset($available[$raw])) {
            return $raw;
        }

        foreach (array_keys($available) as $value) {
            if (str_contains($value, $raw) || str_contains($raw, $value)) {
                return $value;
            }
        }

        return null;
    }

    private function log(AiRequest $row, string $hash, array $scores, float $threshold): void
    {
        $now = now();
        $rows = [];
        $count = 0;

        foreach ($scores as $id => $data) {
            if ($count >= 3) {
                break;
            }

            $rows[] = [
                'request_id' => $row->id,
                'query_image_hash' => $hash,
                'matched_product_id' => (int) $id,
                'score' => (float) $data['score'],
                'threshold' => $threshold,
                'accepted' => (float) $data['score'] >= $threshold,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $count++;
        }

        if ($rows !== []) {
            DB::table('ai_similarity_logs')->insert($rows);
        }
    }
}
