<?php

namespace Tests\Feature;

use App\Models\AiFeature;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiFeatureGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiKillSwitchTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AiPermissionSeeder::class);
        AiFeatureGate::flush();
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    public function test_active_kill_switch_returns_404_for_ai_and_keeps_storefront_working(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => true, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );
        AiFeatureGate::flush();

        AiSetting::setBool('ai_kill_switch', true);

        $this->postJson('/ai/text', [
            'query' => 'baby romper',
            'module' => 'M13_NL_PRODUCT_SEARCH',
            'consent' => ['analytics' => false, 'marketing' => false],
        ])->assertStatus(404);

        $this->get('/')->assertOk()->assertSee('header-search-form', false);

        $this->actingAs($this->admin())
            ->post(route('admin.ai.kill-switch'), ['enabled' => 0])
            ->assertRedirect();

        $this->assertFalse(AiSetting::bool('ai_kill_switch', false));
    }
}
