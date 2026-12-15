<?php

namespace App\Services;

use App\Models\RemovalAttemptLog;
use App\Models\RemovalProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The sequential external-provider chain.
 *
 * Local PHP always runs first. When its result is missing or below the quality
 * rule, this service walks the enabled provider rows in sort_order: one HTTP
 * request at a time, stopping at the first usable reply. Every attempt is
 * written to removal_attempt_logs without the API key.
 */
class RemovalProviderChain
{
    public function __construct(private BackgroundRemovalService $remover) {}

    /** Is there at least one enabled row to try? */
    public function hasEnabledRows(): bool
    {
        try {
            return RemovalProvider::query()->where('enabled', true)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Record the local PHP attempt in the same audit trail as the providers,
     * so the log shows the full sequence.
     */
    public function logLocal(string $sourcePath, ?float $percent, float $threshold, bool $ok): ?RemovalAttemptLog
    {
        if ($ok) {
            $reason = null;
        } elseif ($percent === null) {
            $reason = 'Local PHP could not process this image.';
        } else {
            $reason = 'Local PHP removed '.number_format($percent, 1).'%, below the '.number_format($threshold, 1).'% rule.';
        }

        return $this->writeLog(
            providerId: null,
            providerName: 'Local PHP',
            providerType: 'local',
            image: basename($sourcePath),
            ok: $ok,
            reason: $reason,
            status: null,
            percent: $percent,
            durationMs: 0
        );
    }

    /**
     * Try the enabled rows one by one. Returns the first successful result, or
     * null when every row failed. The caller keeps the original on null.
     *
     * @return array{route:string, percent:float, php_percent:?float, path:string, provider_id:int}|null
     */
    public function fallbackAfterLocal(
        string $sourcePath,
        string $targetPath,
        float $threshold,
        ?float $phpPercent
    ): ?array {
        foreach (RemovalProvider::query()->where('enabled', true)->orderBy('sort_order')->orderBy('id')->get() as $provider) {
            $reply = $this->attempt($provider, $sourcePath, $targetPath);

            if (! $reply['ok']) {
                continue;
            }

            return [
                'route' => 'provider:'.$provider->name,
                'percent' => $reply['percent'],
                'php_percent' => $phpPercent,
                'path' => $targetPath,
                'provider_id' => $provider->id,
            ];
        }

        return null;
    }

    /**
     * One attempt against one provider, with the audit row written either way.
     *
     * @return array{ok:bool, status:?int, reason:?string, percent:?float, duration_ms:int}
     */
    public function attempt(
        RemovalProvider $provider,
        string $sourcePath,
        ?string $targetPath = null,
        ?string $imageLabel = null
    ): array {
        $started = microtime(true);
        $label = $imageLabel ?: basename($sourcePath);
        $reply = $this->request($provider, $sourcePath, $label);

        if ($reply['ok'] && $targetPath !== null) {
            $written = @file_put_contents($targetPath, $reply['body']);

            if ($written === false) {
                $reply = [
                    'ok' => false,
                    'status' => $reply['status'],
                    'reason' => 'The provider result could not be saved on disk.',
                    'percent' => $reply['percent'],
                    'body' => null,
                ];
            }
        }

        $duration = (int) round((microtime(true) - $started) * 1000);

        $this->writeLog(
            providerId: $provider->id,
            providerName: $provider->name,
            providerType: $provider->provider_type,
            image: $label,
            ok: $reply['ok'],
            reason: $reply['reason'],
            status: $reply['status'],
            percent: $reply['percent'],
            durationMs: $duration
        );

        return [
            'ok' => $reply['ok'],
            'status' => $reply['status'],
            'reason' => $reply['reason'],
            'percent' => $reply['percent'],
            'duration_ms' => $duration,
        ];
    }

    /**
     * The per-row Test button: send a small generated fixture and report the
     * real outcome in plain words. The attempt is audited like any other.
     *
     * @return array{ok:bool, message:string, status:?int, percent:?float}
     */
    public function testProvider(RemovalProvider $provider): array
    {
        $fixture = $this->fixtureImage();

        if ($fixture === null) {
            return [
                'ok' => false,
                'message' => 'Failed: GD could not build the test image on this server.',
                'status' => null,
                'percent' => null,
            ];
        }

        try {
            $reply = $this->attempt($provider, $fixture, null, 'provider-test.png');
        } finally {
            @unlink($fixture);
        }

        if (! $reply['ok']) {
            return [
                'ok' => false,
                'message' => 'Failed: '.$reply['reason'],
                'status' => $reply['status'],
                'percent' => $reply['percent'],
            ];
        }

        return [
            'ok' => true,
            'message' => 'Success: '.$provider->name.' returned a transparent image ('
                .number_format((float) $reply['percent'], 1).'% of pixels transparent).',
            'status' => $reply['status'],
            'percent' => $reply['percent'],
        ];
    }

    /**
     * @return array{ok:bool, status:?int, reason:?string, percent:?float, body:?string}
     */
    private function request(RemovalProvider $provider, string $sourcePath, string $fileName): array
    {
        $fail = static fn (string $reason, ?int $status = null, ?float $percent = null): array => [
            'ok' => false,
            'status' => $status,
            'reason' => $reason,
            'percent' => $percent,
            'body' => null,
        ];

        $endpoint = $provider->endpoint();
        $key = trim((string) $provider->api_key);

        if ($endpoint === '' || $key === '') {
            return $fail('No base URL or API key is saved for this provider.');
        }

        $bytes = @file_get_contents($sourcePath);

        if ($bytes === false) {
            return $fail('The source image could not be read from disk.');
        }

        $timeout = $provider->timeout();
        $headers = [($provider->header_name ?: RemovalProvider::DEFAULT_HEADER) => $key];
        $host = parse_url($endpoint, PHP_URL_HOST);

        // RapidAPI routes on the host header as well as the key. AI Engine's
        // documented base URL lives there, so send both when needed.
        if (is_string($host) && str_ends_with(strtolower($host), 'rapidapi.com')) {
            $headers['x-rapidapi-host'] = $host;
        }

        try {
            $response = Http::timeout($timeout)
                ->withHeaders($headers)
                ->attach($provider->requestField(), $bytes, $fileName)
                ->post($endpoint, $provider->requestExtra());
        } catch (ConnectionException $e) {
            $timedOut = str_contains(strtolower($e->getMessage()), 'timed out');

            return $fail($timedOut
                ? 'Timed out after '.$timeout.' seconds.'
                : 'Could not reach the provider (connection failed).');
        } catch (\Throwable $e) {
            $this->logWarning('bg-remove provider request failed', ['provider' => $provider->name, 'error' => $e->getMessage()]);

            return $fail('The request failed before a reply arrived.');
        }

        if (! $response->successful()) {
            return $fail($this->statusReason($response->status()), $response->status());
        }

        $body = $response->body();
        $percent = $this->remover->transparencyPercentOfString($body);

        if ($percent === null) {
            $json = json_decode($body, true);
            $imageUrl = is_array($json) && isset($json['image_url']) && is_string($json['image_url'])
                ? $json['image_url']
                : null;

            // AI Engine answers with a CDN link instead of image bytes. Fetch
            // that link once; the caller still receives the PNG bytes.
            if ($imageUrl !== null && filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                try {
                    $download = Http::timeout($timeout)->get($imageUrl);
                } catch (\Throwable) {
                    $download = null;
                }

                if ($download !== null && $download->successful()) {
                    $body = $download->body();
                    $percent = $this->remover->transparencyPercentOfString($body);
                }
            }
        }

        if ($percent === null) {
            $json = is_array($json ?? null) ? $json : json_decode($body, true);
            $detail = is_array($json) && isset($json['message']) && is_string($json['message'])
                ? ' Provider message: '.Str::limit($json['message'], 80)
                : '';

            return $fail('The provider returned a response that is not an image.'.$detail, $response->status());
        }

        if ($percent <= 0) {
            return $fail('The provider returned an image with no transparent background.', $response->status(), 0.0);
        }

        return [
            'ok' => true,
            'status' => $response->status(),
            'reason' => null,
            'percent' => round($percent, 2),
            'body' => $body,
        ];
    }

    private function statusReason(int $status): string
    {
        return match (true) {
            $status === 401 => 'API key was rejected (HTTP 401).',
            $status === 403 => 'Access was denied (HTTP 403).',
            $status === 404 => 'Endpoint not found (HTTP 404). Check the base URL.',
            $status === 413 => 'The image is too large for this provider (HTTP 413).',
            $status === 429 => 'Rate limit reached (HTTP 429).',
            default => 'The provider refused the request (HTTP '.$status.').',
        };
    }

    private function writeLog(
        ?int $providerId,
        string $providerName,
        ?string $providerType,
        string $image,
        bool $ok,
        ?string $reason,
        ?int $status,
        ?float $percent,
        int $durationMs
    ): ?RemovalAttemptLog {
        try {
            return RemovalAttemptLog::create([
                'removal_provider_id' => $providerId,
                'provider_name' => $providerName,
                'provider_type' => $providerType,
                'image' => Str::limit($image, 118, ''),
                'outcome' => $ok ? RemovalAttemptLog::SUCCESS : RemovalAttemptLog::FAILED,
                'reason' => $reason !== null ? Str::limit($reason, 250, '') : null,
                'http_status' => $status,
                'quality_percent' => $percent !== null ? round($percent, 2) : null,
                'duration_ms' => max(0, $durationMs),
                'attempted_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $this->logWarning('bg-remove audit log write failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** A small white card with a red square: cheap to send and easy to cut out. */
    private function fixtureImage(): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'bg-test-');

        if ($path === false) {
            return null;
        }

        $image = imagecreatetruecolor(320, 320);

        if (! $image) {
            @unlink($path);

            return null;
        }

        imagefill($image, 0, 0, imagecolorallocate($image, 250, 250, 250));
        imagefilledellipse($image, 160, 160, 130, 130, imagecolorallocate($image, 200, 30, 30));
        $written = imagepng($image, $path);
        imagedestroy($image);

        if (! $written) {
            @unlink($path);

            return null;
        }

        return $path;
    }

    private function logWarning(string $message, array $context): void
    {
        try {
            Log::warning($message, $context);
        } catch (\Throwable) {
            // The chain must still answer when the logger is unavailable.
        }
    }
}
