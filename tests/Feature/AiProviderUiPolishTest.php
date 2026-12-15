<?php

namespace Tests\Feature;

use App\Models\AiFeature;
use App\Models\AiProviderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiProviderUiPolishTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AiPermissionSeeder::class);
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function provider(): AiProviderSetting
    {
        return AiProviderSetting::query()->create([
            'name' => 'infiniteearningzone',
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.infiniteearningzone.com/v1',
            'api_key' => 'sk-test',
            'model' => 'code-guru',
            'temperature' => 0.2,
            'max_tokens' => 256,
            'is_active' => true,
            'models' => [['id' => 'code-guru'], ['id' => 'bug-hunter']],
        ]);
    }

    public function test_models_page_has_search_and_one_action_group_per_row(): void
    {
        $this->provider();

        $page = $this->actingAs($this->admin())->get(route('admin.ai.provider.models'));

        $page->assertOk();
        $page->assertSee('data-model-search', false);
        $page->assertSee('data-model-search-empty', false);
        $page->assertSee('data-model-actions', false);
        // Row actions are inside that one group, right aligned.
        $page->assertSee('data-model-set-default', false);
        $page->assertSee('data-model-toggle', false);
        $page->assertSee('flex-nowrap', false);
    }

    public function test_provider_page_hides_the_url_behind_an_info_icon_and_drops_the_kind_label(): void
    {
        $this->provider();

        $page = $this->actingAs($this->admin())->get(route('admin.ai.provider.edit'));

        $page->assertOk();
        $page->assertSee('data-provider-base-url', false);
        $page->assertSee('ri-information-line', false);
        // The separate OpenAI/Env label in front of the name is gone.
        $page->assertDontSee('data-provider-kind', false);
        // The long URL no longer owns a wide, hard-wrapping cell.
        $page->assertDontSee('word-break: break-all', false);
        // The kill switch moved to the features page.
        $page->assertDontSee('data-kill-switch-form', false);
    }

    public function test_features_page_owns_the_kill_switch_and_aligns_its_buttons(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => false, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );

        $page = $this->actingAs($this->admin())->get(route('admin.ai.features.index'));

        $page->assertOk();
        $page->assertSee('data-feature-actions', false);
        $page->assertSee('data-feature-test="ai_nl_search"', false);
        $page->assertSee('data-kill-switch-form', false);
        $page->assertSee(route('admin.ai.kill-switch'), false);
        $page->assertSee('Global AI kill switch', false);
    }
}
