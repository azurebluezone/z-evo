<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One external background-removal provider row.
 *
 * The admin saves only the root address; the provider type decides which path
 * and form field the request uses. The API key is encrypted at rest and only a
 * masked tail is ever rendered on the page.
 */
class RemovalProvider extends Model
{
    public const DEFAULT_HEADER = 'x-api-key';

    /**
     * Request shape per provider type, taken from the providers' own docs:
     * Poof  POST /v1/remove (field: file)
     * PicWish POST /api/tasks/visual/segmentation (field: image_file, sync=1,
     *         return_type=3 asks for the binary result in the same response)
     * Clipdrop POST /remove-background/v1 (field: image_file)
     * AI Engine POST /remove-background (field: image, RapidAPI host header,
     *         JSON reply with an image_url the chain downloads)
     * Generic  POST /remove-background (field: image_file)
     */
    public const TYPES = [
        'poof' => [
            'label' => 'Poof',
            'path' => '/v1/remove',
            'field' => 'file',
            'extra' => [],
            'note' => 'Free plan: 100 credits per month.',
        ],
        'picwish' => [
            'label' => 'PicWish',
            'path' => '/api/tasks/visual/segmentation',
            'field' => 'image_file',
            'extra' => ['sync' => 1, 'return_type' => 3],
            'note' => 'Free plan: 50 images per day, standard quality only (no HD).',
        ],
        'clipdrop' => [
            'label' => 'Clipdrop',
            'path' => '/remove-background/v1',
            'field' => 'image_file',
            'extra' => [],
            'note' => 'Free use is through the Clipdrop web tool; the API needs credits.',
        ],
        'ai_engine' => [
            'label' => 'AI Engine',
            'path' => '/remove-background',
            'field' => 'image',
            'extra' => [],
            'note' => 'Free plan: 100 requests per month through RapidAPI.',
        ],
        'generic' => [
            'label' => 'Generic multipart',
            'path' => '/remove-background',
            'field' => 'image_file',
            'extra' => [],
            'note' => 'Any provider that accepts image_file and returns the processed image.',
        ],
    ];

    protected $fillable = [
        'name',
        'base_url',
        'provider_type',
        'api_key',
        'header_name',
        'enabled',
        'sort_order',
        'timeout_seconds',
    ];

    protected $casts = [
        'api_key' => 'encrypted',
        'enabled' => 'boolean',
        'sort_order' => 'integer',
        'timeout_seconds' => 'integer',
    ];

    protected $hidden = [
        'api_key',
    ];

    public function attempts(): HasMany
    {
        return $this->hasMany(RemovalAttemptLog::class);
    }

    /** Every row, in the order the chain will try them. */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /** Only active rows, in chain order. */
    public function scopeEnabledOrdered($query)
    {
        return $query->where('enabled', true)->orderBy('sort_order')->orderBy('id');
    }

    public function typeConfig(): array
    {
        return self::TYPES[$this->provider_type] ?? self::TYPES['generic'];
    }

    public function typeLabel(): string
    {
        return $this->typeConfig()['label'];
    }

    /**
     * The admin gives only a name, a base URL and an optional key. The request
     * shape (path, field and header) comes from the host, so a row added with
     * the Poof address is a Poof row without another field on the form.
     */
    public static function typeFromBaseUrl(string $baseUrl): string
    {
        $host = strtolower((string) parse_url(trim($baseUrl), PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'poof.bg') => 'poof',
            str_contains($host, 'aoscdn.com') => 'picwish',
            str_contains($host, 'clipdrop') => 'clipdrop',
            str_contains($host, 'rapidapi.com'), str_contains($host, 'ai-engine.net') => 'ai_engine',
            default => 'generic',
        };
    }

    /** The header the detected provider reads the key from. */
    public static function defaultHeaderFor(string $type): string
    {
        return $type === 'ai_engine' ? 'x-rapidapi-key' : self::DEFAULT_HEADER;
    }

    /**
     * Root base URL plus the type's path. An admin who pasted the full path is
     * not doubled up.
     */
    public function endpoint(): string
    {
        $base = rtrim(trim((string) $this->base_url), '/');
        $path = $this->typeConfig()['path'];

        if ($path !== '' && str_ends_with($base, $path)) {
            return $base;
        }

        return $base.$path;
    }

    public function requestField(): string
    {
        return $this->typeConfig()['field'];
    }

    /** Extra multipart fields the type needs alongside the image. */
    public function requestExtra(): array
    {
        return $this->typeConfig()['extra'];
    }

    public function timeout(): int
    {
        $seconds = (int) $this->timeout_seconds;

        return $seconds >= 5 && $seconds <= 120 ? $seconds : 45;
    }

    /**
     * The only representation of the key the admin page ever sees: the last
     * four characters, the rest masked. A short key is masked completely.
     */
    public function maskedKey(): string
    {
        $key = trim((string) $this->api_key);

        if ($key === '') {
            return 'Not set';
        }

        $length = mb_strlen($key);

        if ($length <= 4) {
            return str_repeat('•', max(4, $length));
        }

        return '••••••'.mb_substr($key, -4);
    }

    public function hasKey(): bool
    {
        return trim((string) $this->api_key) !== '';
    }
}
