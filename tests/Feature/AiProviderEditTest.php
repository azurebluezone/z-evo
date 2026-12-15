<?php

namespace Tests\Feature;

use App\Models\AiProviderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProviderEditTest extends TestCase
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

    public function test_edit_page_renders_a_db_model_dropdown_and_no_latest_test_card(): void
    {
        $provider = $this->provider();

        $this->actingAs($this->admin())
            ->get(route('admin.ai.provider.row.edit', $provider))
            ->assertOk()
            ->assertSee('data-provider-model-select', false)
            ->assertSee('<option value="alpha"', false)
            ->assertSee('<option value="beta"', false)
            ->assertDontSee('Latest connection test');
    }

    public function test_provider_test_uses_the_selected_model_and_branded_persona(): void
    {
        $provider = $this->provider();

        Http::fake([
            'https://api.example.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => 'Hello, I am the Z Evo-Commerce assistant.']]],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin())->post(route('admin.ai.provider.test'), [
            'provider_id' => $provider->id,
            'model' => 'beta',
        ]);

        $response->assertRedirect()->assertSessionHas('success');
        $response->assertSessionHas('provider_test', function (array $probe): bool {
            return $probe['ok'] === true
                && $probe['model'] === 'beta'
                && str_contains((string) $probe['answer'], 'assistant');
        });

        Http::assertSent(function ($request): bool {
            $messages = $request['messages'] ?? [];
            $system = $messages[0]['content'] ?? '';

            return $request['model'] === 'beta'
                && str_contains((string) $system, 'AI shopping assistant')
                && str_contains((string) $system, 'Immutable ethics');
        });

        $this->actingAs($this->admin())
            ->get(route('admin.ai.provider.edit'))
            ->assertOk()
            ->assertSee('data-provider-test-result', false);
    }
}
