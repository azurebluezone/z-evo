<?php

namespace Database\Seeders;

use App\Models\AiPersona;
use App\Services\Ai\BrandPersona;
use Illuminate\Database\Seeder;

/**
 * The canonical Z Evo-Commerce persona.
 *
 * The text is not written here: BrandPersona::defaultPersonaData() owns the
 * deterministic identity_core + shop_layer template, so the seeded row and
 * the no-row fallback can never drift apart. The {shop_name} and
 * {assistant_display_name} placeholders stay in the stored text and are
 * replaced at prompt time from general_settings and the persona name.
 *
 * Idempotent by key. An existing row is only refreshed when it still carries
 * the untouched first seed text, so a later admin edit or publish is never
 * overwritten.
 */
class AiPersonaSeeder extends Seeder
{
    public const KEY = 'z_evo_brand';

    private const LEGACY_MARKER = 'You are the Z Evo-Commerce shopping assistant. Answer briefly';

    public function run(): void
    {
        $data = app(BrandPersona::class)->defaultPersonaData();
        $data['key'] = self::KEY;

        $existing = AiPersona::query()->where('key', self::KEY)->first();

        if ($existing === null) {
            AiPersona::query()->create($data + [
                'status' => 'published',
                'version' => 1,
                'published_at' => now(),
            ]);

            return;
        }

        if (! str_contains((string) $existing->system_prompt, self::LEGACY_MARKER)) {
            return;
        }

        $existing->forceFill($data + [
            'status' => 'published',
            'version' => max(2, (int) $existing->version),
            'published_at' => now(),
        ])->save();
    }
}
