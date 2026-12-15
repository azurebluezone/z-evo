<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiProviderSetting extends Model
{
    protected $fillable = [
        'name',
        'provider',
        'base_url',
        'api_key',
        'model',
        'temperature',
        'max_tokens',
        'is_active',
        'is_default',
        'models',
        'disabled_models',
        'models_fetched_at',
        'supports_streaming',
        'supports_tools',
        'last_tested_at',
        'last_test_ok',
        'last_test_message',
        'updated_by',
    ];

    protected $casts = [
        'api_key' => 'encrypted',
        'temperature' => 'float',
        'max_tokens' => 'integer',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'models' => 'array',
        'disabled_models' => 'array',
        'models_fetched_at' => 'datetime',
        'supports_streaming' => 'boolean',
        'supports_tools' => 'boolean',
        'last_tested_at' => 'datetime',
        'last_test_ok' => 'boolean',
    ];

    protected $hidden = [
        'api_key',
    ];

    /**
     * The provider every AI request uses: the active default wins, then the
     * newest active row. Multiple rows stay active; only one is default.
     */
    public static function activeOrNull(): ?self
    {
        try {
            return static::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->latest('id')
                ->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public function maskedKey(): string
    {
        return $this->api_key ? 'Stored (encrypted)' : 'Not configured';
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->model ?: 'Provider #'.$this->id);
    }

    public function chatEndpoint(): string
    {
        return rtrim((string) $this->base_url, '/').'/chat/completions';
    }

    public function modelsEndpoint(): string
    {
        return rtrim((string) $this->base_url, '/').'/models';
    }

    /**
     * @return array<int,string>
     */
    public function modelIds(): array
    {
        $models = is_array($this->models) ? $this->models : [];

        return array_values(array_filter(array_map(
            static fn ($item) => is_array($item) ? (string) ($item['id'] ?? '') : (string) $item,
            $models
        )));
    }

    /**
     * @return array<int,string>
     */
    public function disabledModelIds(): array
    {
        $ids = is_array($this->disabled_models) ? $this->disabled_models : [];

        return array_values(array_filter(array_map(
            static fn ($item) => (string) $item,
            $ids
        )));
    }

    public function isModelEnabled(string $modelId): bool
    {
        return ! in_array($modelId, $this->disabledModelIds(), true);
    }

    public function isDefaultModel(string $modelId): bool
    {
        return (string) $this->model === $modelId;
    }

    /**
     * Flip the enable state of a known model and persist the disabled list.
     */
    public function toggleModel(string $modelId): void
    {
        $disabled = $this->disabledModelIds();

        if (in_array($modelId, $disabled, true)) {
            $disabled = array_values(array_diff($disabled, [$modelId]));
        } else {
            $disabled[] = $modelId;
        }

        $this->forceFill(['disabled_models' => array_values(array_unique($disabled))])->save();
    }

    public function statusLabel(): string
    {
        if ($this->last_test_ok === true) {
            return 'Connected';
        }

        if ($this->last_test_ok === false) {
            return 'Failed';
        }

        // Neutral placeholder, matching the stat-grid convention: an em dash
        // instead of a sentence the admin has to read.
        return '—';
    }
}
