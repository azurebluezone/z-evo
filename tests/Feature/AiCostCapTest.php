<?php

namespace Tests\Feature;

use App\Models\AiFeature;
use App\Models\AiRequest;
use App\Services\Ai\AiFeatureGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiCostCapTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AiFeatureGate::flush();
    }

    public function test_feature_budget_returns_429_instead_of_crashing(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => true, 'rollout_percent' => 100, 'daily_budget_usd' => 0.01]
        );
        AiFeatureGate::flush();

        AiRequest::query()->create([
            'request_uid' => (string) Str::ulid(),
            'feature_key' => 'ai_nl_search',
            'status' => 'done',
            'cost_usd' => 0.02,
            'payload_json' => ['query' => 'spent today'],
        ]);

        $before = AiRequest::query()->count();

        $response = $this->postJson('/ai/text', [
            'query' => 'baby dress under 1500 '.Str::random(6),
            'module' => 'M13_NL_PRODUCT_SEARCH',
            'consent' => ['analytics' => false, 'marketing' => false],
        ]);

        $response->assertStatus(429);
        $response->assertJson(['message' => 'budget_exhausted']);
        $this->assertSame($before, AiRequest::query()->count());
    }

    public function test_unlimited_feature_is_not_blocked_by_a_zero_budget(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => true, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );
        AiFeatureGate::flush();

        $this->postJson('/ai/text', [
            'query' => 'baby dress '.Str::random(6),
            'module' => 'M13_NL_PRODUCT_SEARCH',
            'consent' => ['analytics' => false, 'marketing' => false],
        ])->assertStatus(200);
    }
}
