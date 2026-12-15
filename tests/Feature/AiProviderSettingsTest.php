<?php

namespace Tests\Feature;

use App\Models\AiProviderSetting;
use App\Models\User;
use App\Services\Ai\GatewayAdapter;
use App\Services\Ai\OpenAiCompatibleAdapter;
use App\Services\Ai\ProviderAdapter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProviderSettingsTest extends TestCase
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

    private function setting(): AiProviderSetting
    {
        return AiProviderSetting::query()->create([
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.example.test/v1',
            'api_key' => 'sk-test',
            'model' => 'test-model',
            'temperature' => 0.2,
            'max_tokens' => 512,
            'is_active' => true,
        ]);
    }

    public function test_openai_compatible_adapter_uses_the_configured_endpoint_and_bearer_key(): void
    {
        Http::fake([
            'https://api.example.test/v1/models' => Http::response(['data' => []], 200),
            'https://api.example.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => '{"ok":true}']]],
                'usage' => ['prompt_tokens' => 2, 'completion_tokens' => 3],
            ], 200),
        ]);

        $adapter = new OpenAiCompatibleAdapter($this->setting());

        $this->assertTrue($adapter->healthy());

        $response = $adapter->complete(['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $this->assertSame('{"ok":true}', $response['choices'][0]['message']['content']);

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/v1/chat/completions')
                && $request->hasHeader('Authorization', 'Bearer sk-test')
                && $request['model'] === 'test-model';
        });
    }

    public function test_active_provider_binding_switches_between_gateway_and_openai(): void
    {
        AiProviderSetting::query()->update(['is_active' => false]);
        $this->assertInstanceOf(GatewayAdapter::class, app(ProviderAdapter::class));

        $this->setting();
        $this->assertInstanceOf(OpenAiCompatibleAdapter::class, app(ProviderAdapter::class));
    }

    public function test_admin_test_connection_updates_the_last_test_state(): void
    {
        $setting = $this->setting();

        Http::fake([
            'https://api.example.test/v1/models' => Http::response(['data' => []], 200),
            'https://api.example.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'PROVIDER_OK']]],
            ], 200),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.ai.provider.test'), ['provider_id' => $setting->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $setting->refresh();
        $this->assertTrue($setting->last_test_ok);
        $this->assertNotNull($setting->last_tested_at);
        $this->assertStringContainsString('PROVIDER_OK', (string) $setting->last_test_message);
    }

    public function test_models_returns_the_provider_model_list(): void
    {
        Http::fake([
            'https://api.example.test/v1/models' => Http::response([
                'data' => [['id' => 'alpha'], ['id' => 'beta']],
            ], 200),
        ]);

        $models = (new OpenAiCompatibleAdapter($this->setting()))->models();

        $this->assertCount(2, $models);
        $this->assertSame('alpha', $models[0]['id']);
    }

    public function test_tool_call_response_is_accepted_without_content(): void
    {
        Http::fake([
            'https://api.example.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => ['name' => 'search_products', 'arguments' => '{"q":"baby"}'],
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = (new OpenAiCompatibleAdapter($this->setting()))
            ->complete(['messages' => [['role' => 'user', 'content' => 'search']]]);

        $this->assertSame('search_products', $response['choices'][0]['message']['tool_calls'][0]['function']['name']);
    }

    public function test_saving_a_second_provider_keeps_the_first_active(): void
    {
        $first = $this->setting();

        $this->actingAs($this->admin())->post(route('admin.ai.provider.update'), [
            'name' => 'Second provider',
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.second.test/v1',
            'api_key' => 'sk-second',
            'model' => 'second-model',
            'temperature' => 0.2,
            'max_tokens' => 256,
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertTrue($first->refresh()->is_active);
        $this->assertSame(2, AiProviderSetting::query()
            ->whereIn('base_url', ['https://api.example.test/v1', 'https://api.second.test/v1'])
            ->where('is_active', true)
            ->count());
    }

    public function test_provider_validation_returns_field_errors_and_saves_nothing(): void
    {
        $before = AiProviderSetting::query()->count();

        $this->actingAs($this->admin())
            ->from(route('admin.ai.provider.create'))
            ->post(route('admin.ai.provider.update'), [
                'provider' => 'not-a-real-kind',
                'base_url' => 'not-a-url',
                'temperature' => 9,
                'max_tokens' => 0,
            ])
            ->assertRedirect(route('admin.ai.provider.create'))
            ->assertSessionHasErrors(['provider', 'base_url', 'temperature', 'max_tokens']);

        $this->assertSame($before, AiProviderSetting::query()->count());

        // The admin layout renders session/validation flash globally (body
        // data attributes + Toastr), so the AI pages must not add a second
        // inline alert for the same message.
        $this->get(route('admin.ai.provider.create'))
            ->assertOk()
            ->assertSee('data-flash-validation', false)
            ->assertDontSee('data-ai-flash', false);
    }

    public function test_the_removed_gateway_kind_is_rejected_and_rows_are_untouched(): void
    {
        $setting = $this->setting();

        $this->actingAs($this->admin())->post(route('admin.ai.provider.update'), [
            'provider' => 'gateway',
            'temperature' => 0.7,
            'max_tokens' => 512,
        ])->assertSessionHasErrors('provider');

        // Only the two real kinds are accepted, so the legacy row is untouched.
        $this->assertTrue((bool) AiProviderSetting::query()->whereKey($setting->id)->where('is_active', true)->exists());
        $this->assertSame('openai_compatible', $setting->refresh()->provider);
    }
}
