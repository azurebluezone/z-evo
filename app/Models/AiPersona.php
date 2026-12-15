<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiPersona extends Model
{
    protected $fillable = [
        'key',
        'name',
        'tone',
        'locale',
        'brand_rules',
        'banned_claims',
        'system_prompt',
        'status',
        'version',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'version' => 'integer',
        'published_at' => 'datetime',
    ];

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function preview(): string
    {
        return app(\App\Services\Ai\BrandPersona::class)->systemPrompt($this);
    }

    /**
     * The persona as a strong, fixed JSON envelope. The template owns the
     * format, so malformed admin text stays as data and cannot break it.
     *
     * @return array<string,mixed>
     */
    public function personaJson(): array
    {
        return [
            'identity' => 'AI shopping assistant for the shop named in shop_layer',
            'key' => (string) $this->key,
            'name' => (string) $this->name,
            'tone' => (string) $this->tone,
            'locale' => (string) $this->locale,
            'brand_rules' => $this->textLines($this->brand_rules),
            'banned_claims' => $this->textLines($this->banned_claims),
            'operator_note' => trim((string) $this->system_prompt),
        ];
    }

    /**
     * @return array<int,string>
     */
    private function textLines(?string $value): array
    {
        $lines = preg_split('/\n/u', trim((string) $value)) ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn ($line) => $line !== ''));
    }
}
