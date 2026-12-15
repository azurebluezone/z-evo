<?php

namespace Tests\Feature;

use App\Models\AiRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiUsageBdtTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AiPermissionSeeder::class);
    }

    public function test_usage_page_shows_taka_and_per_provider_metrics(): void
    {
        AiRequest::query()->create([
            'request_uid' => (string) Str::ulid(),
            'feature_key' => 'ai_nl_search',
            'provider' => 'Our API',
            'model' => 'mission',
            'status' => 'done',
            'prompt_tokens' => 100,
            'completion_tokens' => 20,
            'cost_usd' => 0.01,
            'latency_ms' => 120,
        ]);

        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.ai.usage.index'))
            ->assertOk()
            ->assertSee('data-usage-currency="BDT"', false)
            ->assertSee('data-usage-provider="Our API"', false)
            ->assertSee('Per-provider requests')
            ->assertSee('৳')
            // 0.01 USD at the default 120 BDT/USD display rate.
            ->assertSee('৳1.20');
    }
}
