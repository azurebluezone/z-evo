<?php

namespace Tests\Feature;

use App\Models\AiProviderSetting;
use App\Services\Ai\EnvProviderDiscovery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class EnvProviderDiscoveryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_it_discovers_generic_openai_compatible_env_pairs(): void
    {
        $discovery = new EnvProviderDiscovery();

        $providers = $discovery->discover([
            'AI_BASE_URL' => 'http://127.0.0.1:5050',
            'AI_GATEWAY_TOKEN' => 'gateway-secret',
            'OPENAI_BASE_URL' => 'https://api.openai.test/v1',
            'OPENAI_API_KEY' => 'sk-openai',
            'APP_URL' => 'http://127.0.0.1:8000',
        ]);

        $slugs = array_column($providers, 'slug');
        $this->assertContains('AI', $slugs);
        $this->assertContains('OPENAI', $slugs);
        $this->assertNotContains('APP', $slugs);

        $ai = $providers[array_search('AI', $slugs, true)];
        $this->assertSame('http://127.0.0.1:5050/v1', $ai['base_url']);
        $this->assertSame('gateway-secret', $ai['api_key']);
    }

    public function test_sync_adds_missing_providers_and_leaves_existing_ones(): void
    {
        $existingUrl = 'https://api.existing.test/v1';

        AiProviderSetting::query()->create([
            'name' => 'Existing',
            'provider' => 'openai_compatible',
            'base_url' => $existingUrl,
            'model' => 'auto',
            'temperature' => 0.7,
            'max_tokens' => 128,
            'is_active' => false,
        ]);

        $discovery = new EnvProviderDiscovery();

        $result = $discovery->sync([
            ['slug' => 'AI', 'name' => 'Our API (env)', 'base_url' => $existingUrl, 'api_key' => null],
            ['slug' => 'NEWCO', 'name' => 'Newco (env)', 'base_url' => 'https://api.newco.test/v1', 'api_key' => 'sk-newco'],
        ]);

        $this->assertSame(1, $result['created']);
        $this->assertSame(1, $result['existing']);
        $this->assertDatabaseHas('ai_provider_settings', ['base_url' => 'https://api.newco.test/v1']);
        $this->assertSame(1, AiProviderSetting::query()->where('base_url', $existingUrl)->count());
    }
}
