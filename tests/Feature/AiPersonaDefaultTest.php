<?php

namespace Tests\Feature;

use App\Models\AiPersona;
use App\Models\AiProviderSetting;
use App\Services\Ai\BrandPersona;
use App\Services\Ai\OpenAiCompatibleAdapter;
use Database\Seeders\AiPersonaSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The deterministic identity has to hold with an empty persona table, and the
 * outbound calls have to carry the same identity as metadata headers.
 */
class AiPersonaDefaultTest extends TestCase
{
    use DatabaseTransactions;

    private function brand(): BrandPersona
    {
        return app(BrandPersona::class);
    }

    private function provider(): AiProviderSetting
    {
        return AiProviderSetting::query()->create([
            'name' => 'Echo Provider',
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.example.test/v1',
            'api_key' => 'sk-test',
            'model' => 'alpha',
            'temperature' => 0.2,
            'max_tokens' => 128,
            'is_active' => true,
            'models' => [['id' => 'alpha']],
        ]);
    }

    public function test_default_persona_answers_when_no_row_is_published(): void
    {
        AiPersona::query()->update(['status' => 'archived']);

        $prompt = $this->brand()->systemPrompt();

        $this->assertStringContainsString('z_evo_default', $prompt);
        $this->assertStringContainsString('Zombie Coder', $prompt);
        $this->assertStringContainsString('Immutable ethics', $prompt);
        // shop_layer placeholders are resolved, never shown literally.
        $this->assertStringNotContainsString('{shop_name}', $prompt);
        $this->assertStringNotContainsString('{assistant_display_name}', $prompt);
    }

    public function test_seeded_row_uses_the_same_deterministic_text_as_the_fallback(): void
    {
        $brand = $this->brand();

        AiPersona::query()->where('key', AiPersonaSeeder::KEY)->delete();
        $this->seed(AiPersonaSeeder::class);

        $row = AiPersona::query()->where('key', AiPersonaSeeder::KEY)->sole();
        $data = $brand->defaultPersonaData();

        $this->assertSame($data['system_prompt'], $row->system_prompt);
        $this->assertSame($data['brand_rules'], $row->brand_rules);
        $this->assertSame($data['banned_claims'], $row->banned_claims);
        $this->assertSame('published', $row->status);
    }

    public function test_persona_stays_compact_and_carries_no_broker_language(): void
    {
        $data = $this->brand()->defaultPersonaData();

        $this->assertLessThanOrEqual(1400, strlen($data['system_prompt']));

        $all = strtolower(json_encode($data, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('barishali', $all);
        $this->assertStringNotContainsString('broker', $all);
        $this->assertStringNotContainsString('smooth-talk', $all);
    }

    public function test_identity_metadata_matches_the_deterministic_config(): void
    {
        $this->assertSame([
            'X-System-Identity' => 'ZombieCoder',
            'X-System-Owner' => 'Sahon Srabon',
            'X-System-Organization' => 'Developer Zone',
            'X-System-Platform' => 'Z Evo',
        ], $this->brand()->identityMetadata());

        $this->assertContains('X-System-Identity: ZombieCoder', $this->brand()->identityHeaderLines());
    }

    public function test_chat_request_sends_system_identity_headers(): void
    {
        Http::fake([
            'https://api.example.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]],
            ], 200),
        ]);

        (new OpenAiCompatibleAdapter($this->provider()))->complete(['messages' => []]);

        Http::assertSent(fn ($request): bool => $request->hasHeader('X-System-Identity', 'ZombieCoder')
            && $request->hasHeader('X-System-Owner', 'Sahon Srabon')
            && $request->hasHeader('X-System-Organization', 'Developer Zone')
            && $request->hasHeader('X-System-Platform', 'Z Evo'));
    }

    public function test_model_list_request_sends_system_identity_headers(): void
    {
        Http::fake([
            'https://api.example.test/v1/models' => Http::response(['data' => [['id' => 'alpha']]], 200),
        ]);

        (new OpenAiCompatibleAdapter($this->provider()))->models();

        Http::assertSent(fn ($request): bool => $request->hasHeader('X-System-Identity', 'ZombieCoder')
            && $request->hasHeader('X-System-Platform', 'Z Evo'));
    }
}
