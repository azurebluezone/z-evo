<?php

namespace Database\Seeders;

use App\Models\AiFeature;
use Illuminate\Database\Seeder;

class AiFeatureSeeder extends Seeder
{
    public function run(): void
    {
        $features = [
            'ai_nl_search',
            'ai_voice_search',
            'ai_visual_search',
            'ai_face_analysis',
            'ai_recommendation',
            'ai_coupon_assist',
            'ai_ad_copy',
            'ai_stock_plan',
        ];

        foreach ($features as $key) {
            AiFeature::query()->updateOrCreate(
                ['key' => $key],
                ['enabled' => false, 'rollout_percent' => 0, 'daily_budget_usd' => 0]
            );
        }
    }
}
