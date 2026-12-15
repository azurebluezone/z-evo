<?php

namespace Tests\Feature;

use App\Models\AiProviderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiModelListTest extends TestCase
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
            'name' => 'Gate Provider',
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.example.test/v1',
            'api_key' => 'sk-test',
            'model' => 'alpha',
            'temperature' => 0.2,
            'max_tokens' => 256,
            'is_active' => true,
            'models' => [['id' => 'alpha'], ['id' => 'beta']],
        ]);
    }

    public function test_models_page_lists_each_model_with_status_and_default_control(): void
    {
        $this->provider();

        $this->actingAs($this->admin())
            ->get(route('admin.ai.provider.models'))
            ->assertOk()
            ->assertSee('data-model-id="alpha"', false)
            ->assertSee('data-model-id="beta"', false)
            ->assertSee('data-model-status="alpha"', false)
            ->assertSee('data-model-set-default="beta"', false)
            ->assertSee('data-model-toggle="beta"', false)
            ->assertSee('Enabled')
            ->assertSee('Default');
    }

    public function test_a_model_can_be_disabled_and_made_default(): void
    {
        $provider = $this->provider();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.ai.provider.model.toggle', $provider), ['model' => 'beta'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $provider->refresh();
        $this->assertFalse($provider->isModelEnabled('beta'));
        $this->assertTrue($provider->isModelEnabled('alpha'));

        $this->actingAs($admin)
            ->post(route('admin.ai.provider.model.default', $provider), ['model' => 'beta'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('beta', $provider->refresh()->model);
    }

    public function test_unknown_model_is_rejected(): void
    {
        $provider = $this->provider();

        $this->actingAs($this->admin())
            ->post(route('admin.ai.provider.model.toggle', $provider), ['model' => 'gamma'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame([], $provider->refresh()->disabledModelIds());
    }
}
