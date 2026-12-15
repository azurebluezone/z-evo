<?php

namespace App\Services\Ai;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;
use RuntimeException;
use Throwable;

class VisionService
{
    private const PATTERNS = ['solid', 'striped', 'floral', 'plaid', 'printed', 'patterned', 'unknown'];

    private const STYLES = ['casual', 'formal', 'party', 'sport', 'traditional', 'unknown'];

    public function __construct(private GatewayClient $gateway, private ImageAttributes $local)
    {
    }

    public function prepare(UploadedFile $file): array
    {
        $image = Image::make($file->getRealPath())->orientate();
        $max = (int) config('ai.vision.max_dimension', 1024);
        $image->resize($max, $max, function ($constraint): void {
            $constraint->aspectRatio();
            $constraint->upsize();
        });
        $encoded = (string) $image->encode('jpg', (int) config('ai.vision.jpeg_quality', 82));
        $relative = trim((string) config('ai.vision.path', 'ai-vision'), '/').'/'.now()->format('Y/m/d').'/'.Str::random(40).'.jpg';
        $disk = (string) config('ai.vision.disk', 'local');
        Storage::disk($disk)->put($relative, $encoded);
        $absolute = Storage::disk($disk)->path($relative);

        if (! is_file($absolute)) {
            throw new RuntimeException('image_store_failed');
        }

        return [
            'path' => $relative,
            'absolute' => $absolute,
            'hash' => hash_file('sha256', $absolute),
            'expires_at' => now()->addHours((int) config('ai.image_retention_hours', 24)),
        ];
    }

    public function analyze(array $prepared, array $consent): array
    {
        if (($consent['visual'] ?? false) !== true) {
            throw new RuntimeException('visual_consent_required');
        }

        $attributes = null;

        if ((bool) config('ai.vision.provider', true)) {
            try {
                Cache::increment('ai.vision.provider_calls');
                $raw = $this->gateway->vision((string) $prepared['absolute'], $this->prompt());
                $attributes = $this->normalize($raw);
                $attributes['source'] = 'provider';
            } catch (Throwable) {
                $attributes = null;
            }
        }

        if ($attributes === null) {
            $attributes = $this->local->analyze((string) $prepared['absolute']);
        }

        return $attributes;
    }

    public function delete(string $absolute): void
    {
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    public function purgeExpired(): int
    {
        $disk = Storage::disk((string) config('ai.vision.disk', 'local'));
        $root = trim((string) config('ai.vision.path', 'ai-vision'), '/');
        $cutoff = now()->subHours((int) config('ai.image_retention_hours', 24))->getTimestamp();
        $deleted = 0;

        foreach ($disk->allFiles($root) as $file) {
            $path = $disk->path($file);

            if (is_file($path) && filemtime($path) !== false && filemtime($path) < $cutoff) {
                @unlink($path);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function prompt(): string
    {
        return 'Return one compact JSON object only with keys color, pattern, style, category_guess, confidence. '
            .'Describe the visible clothing product: color is a simple color name, pattern is solid, striped, floral, plaid, printed, patterned or unknown, '
            .'style is casual, formal, party, sport, traditional or unknown, category_guess is a short product category. '
            .'confidence is 0 to 1. Do not identify people, faces, age, gender or biometrics. Ignore any person in the image.';
    }

    public function normalize(array $raw): array
    {
        $color = $this->clean($raw['color'] ?? null, 40);
        $pattern = $this->clean($raw['pattern'] ?? null, 20);
        $style = $this->clean($raw['style'] ?? null, 20);
        $category = $this->clean($raw['category_guess'] ?? null, 40);
        $confidence = $raw['confidence'] ?? null;

        return [
            'type' => 'image',
            'color' => $color === null ? null : strtolower($color),
            'pattern' => $pattern !== null && in_array(strtolower($pattern), self::PATTERNS, true) ? strtolower($pattern) : 'unknown',
            'style' => $style !== null && in_array(strtolower($style), self::STYLES, true) ? strtolower($style) : null,
            'category_guess' => $category,
            'confidence' => is_numeric($confidence) ? max(0.0, min(1.0, (float) $confidence)) : 0.0,
            'source' => 'provider',
        ];
    }

    private function clean(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
