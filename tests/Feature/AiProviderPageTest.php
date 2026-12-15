<?php

namespace Tests\Feature;

use App\Models\AiProviderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProviderPageTest extends TestCase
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

    private function provider(array $overrides = []): AiProviderSetting
    {
        return AiProviderSetting::query()->create(array_merge([
            'name' => 'Infinite Earning Zone',
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.example.test/v1',
            'api_key' => 'sk-test',
            'model' => 'alpha',
            'temperature' => 0.2,
            'max_tokens' => 256,
            'is_active' => true,
            'models' => [['id' => 'alpha'], ['id' => 'beta']],
        ], $overrides));
    }

    public function test_index_drops_key_column_and_uses_the_order_status_model_dropdown(): void
    {
        $this->provider();

        $page = $this->actingAs($this->admin())->get(route('admin.ai.provider.edit'));

        $page->assertOk();
        // The Key column and its badge are gone.
        $page->assertDontSee('<th>Key</th>', false);
        $page->assertDontSee('data-provider-key', false);
        // The Model column is an in-row dropdown with the order page class.
        $page->assertSee('class="row-status-select"', false);
        $page->assertSee('data-provider-model-form', false);
        $page->assertSee('model/default', false);
        // Buttons live in one aligned action cell, without the old inline model select.
        $page->assertSee('data-provider-actions', false);
        $page->assertDontSee('data-provider-test-model', false);
        $page->assertSee('data-provider-delete', false);
    }

    public function test_provider_form_kind_lists_only_openai_and_env(): void
    {
        $page = $this->actingAs($this->admin())->get(route('admin.ai.provider.create'));

        $page->assertOk();
        $page->assertSee('value="openai_compatible"', false);
        $page->assertSee('value="env"', false);
        $page->assertDontSee('value="gateway"', false);
        $page->assertDontSee('value="custom"', false);
        $page->assertDontSee('Gateway (legacy local)');
        $page->assertDontSee('Our API (custom gateway)');
    }

    public function test_store_rejects_the_removed_legacy_gateway_kind(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.ai.provider.update'), [
                'provider' => 'gateway',
                'base_url' => 'https://api.example.test/v1',
                'model' => 'alpha',
                'temperature' => 0.7,
                'max_tokens' => 256,
            ])
            ->assertSessionHasErrors('provider');
    }

    public function test_provider_test_returns_content_and_reasoning_as_json(): void
    {
        $provider = $this->provider();

        Http::fake([
            'https://api.example.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => 'Hello and welcome from the Z Evo-Commerce assistant.',
                        'reasoning_content' => 'Pick a short, warm greeting.',
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 12, 'total_tokens' => 32],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin())->postJson(route('admin.ai.provider.test'), [
            'provider_id' => $provider->id,
            'stream' => 1,
        ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model', 'alpha')
            ->assertJsonPath('answer', 'Hello and welcome from the Z Evo-Commerce assistant.')
            ->assertJsonPath('reasoning', 'Pick a short, warm greeting.')
            ->assertJsonPath('finish_reason', 'stop')
            ->assertJsonStructure(['provider', 'model', 'answer', 'reasoning', 'stream', 'raw', 'latency_ms', 'usage']);

        $this->assertIsArray($response->json('raw.choices'));
    }

    public function test_provider_page_renders_the_live_test_panel_without_a_spinner(): void
    {
        $this->provider();

        $page = $this->actingAs($this->admin())->get(route('admin.ai.provider.edit'));

        $page->assertOk();
        $page->assertSee('data-provider-test-panel', false);
        $page->assertSee('data-provider-test-reasoning', false);
        $page->assertSee('data-provider-test-stream', false);
        $page->assertSee('data-provider-test-response', false);
        // AJAX form opts out of the global submit spinner.
        $page->assertSee('data-spinner="off"', false);
    }

    public function test_model_dropdown_saves_the_default_model_as_json(): void
    {
        $provider = $this->provider();

        $response = $this->actingAs($this->admin())->postJson(
            route('admin.ai.provider.model.default', $provider),
            ['model' => 'beta']
        );

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('model', 'beta');

        $this->assertSame('beta', $provider->refresh()->model);
    }

    public function test_provider_can_be_deleted_and_the_default_falls_back(): void
    {
        $default = $this->provider(['name' => 'First', 'is_default' => true]);
        $other = $this->provider(['name' => 'Second', 'base_url' => 'https://api.second.test/v1', 'is_default' => false]);

        $this->actingAs($this->admin())
            ->post(route('admin.ai.provider.row.destroy', $default))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('ai_provider_settings', ['id' => $default->id]);
        $this->assertTrue($other->refresh()->is_default);
    }
}
