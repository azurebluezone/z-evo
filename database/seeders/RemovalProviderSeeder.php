<?php

namespace Database\Seeders;

use App\Models\RemovalProvider;
use Illuminate\Database\Seeder;

/**
 * The four free background-removal providers the shop can fall back to.
 *
 * Names and root addresses come from the providers' own pages:
 *
 *   Poof       https://api.poof.bg                          100 credits/month
 *   PicWish    https://techhk.aoscdn.com                    50 images/day
 *   Clipdrop   https://clipdrop-api.co                      web 20/24h, API needs credits
 *   AI Engine  https://background-removal-ai.p.rapidapi.com 100 requests/month
 *
 * Keys are deliberately EMPTY and every row starts Disabled. No key can be
 * derived from the repository, and a row that looks configured while failing
 * every call is worse than one the admin still has to switch on.
 *
 * Idempotent by base_url, so running the seeder again cannot duplicate a row
 * or overwrite a key the admin has already saved.
 */
class RemovalProviderSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            [
                'name' => 'Poof',
                'base_url' => 'https://api.poof.bg',
                'provider_type' => 'poof',
                'header_name' => 'x-api-key',
                'sort_order' => 10,
            ],
            [
                'name' => 'PicWish',
                'base_url' => 'https://techhk.aoscdn.com',
                'provider_type' => 'picwish',
                'header_name' => 'x-api-key',
                'sort_order' => 20,
            ],
            [
                'name' => 'Clipdrop',
                'base_url' => 'https://clipdrop-api.co',
                'provider_type' => 'clipdrop',
                'header_name' => 'x-api-key',
                'sort_order' => 30,
            ],
            [
                'name' => 'AI Engine',
                'base_url' => 'https://background-removal-ai.p.rapidapi.com',
                'provider_type' => 'ai_engine',
                'header_name' => 'x-rapidapi-key',
                'sort_order' => 40,
            ],
        ];

        foreach ($rows as $row) {
            RemovalProvider::query()->firstOrCreate(
                ['base_url' => $row['base_url']],
                $row + [
                    'api_key' => null,
                    'enabled' => false,
                    'timeout_seconds' => 45,
                ]
            );
        }
    }
}
