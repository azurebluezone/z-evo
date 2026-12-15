<?php

namespace Tests\Feature;

use App\Models\AiProviderSetting;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\Ai\DataSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiPrivacyTest extends TestCase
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

    public function test_logs_screen_never_renders_raw_contact_data(): void
    {
        AiRequest::query()->create([
            'request_uid' => (string) Str::ulid(),
            'feature_key' => 'ai_nl_search',
            'status' => 'done',
            'payload_json' => [
                'query' => 'call 01712345678 or email a@example.com from 10.1.2.3',
                'pin_hash' => 'super-secret-pin-hash',
                'session_hash' => 'super-secret-session-hash',
            ],
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.ai.logs.index'));

        $response->assertOk();
        $response->assertDontSee('01712345678');
        $response->assertDontSee('a@example.com');
        $response->assertDontSee('10.1.2.3');
        $response->assertDontSee('super-secret-pin-hash');
        $response->assertDontSee('super-secret-session-hash');
        $response->assertSee('[redacted]', false);
    }

    public function test_provider_key_is_encrypted_and_masked_in_the_admin(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.ai.provider.update'), [
            'provider' => 'openai_compatible',
            'base_url' => 'https://api.example.test/v1',
            'api_key' => 'sk-test-secret-key',
            'model' => 'test-model',
            'temperature' => 0.7,
            'max_tokens' => 512,
            'is_active' => 1,
        ])->assertRedirect();

        $setting = AiProviderSetting::query()->latest('id')->firstOrFail();

        $this->assertSame('sk-test-secret-key', $setting->api_key);
        $this->assertNotSame('sk-test-secret-key', DB::table('ai_provider_settings')->where('id', $setting->id)->value('api_key'));

        // The index no longer has a Key column, so the plaintext key must be
        // absent there; the edit form still reports that a key is stored.
        $page = $this->get(route('admin.ai.provider.edit'));
        $page->assertOk();
        $page->assertDontSee('sk-test-secret-key');
        $page->assertDontSee('data-provider-key', false);

        $edit = $this->get(route('admin.ai.provider.row.edit', $setting));
        $edit->assertOk();
        $edit->assertDontSee('sk-test-secret-key');
        $edit->assertSee('data-provider-masked', false);
        $edit->assertSee('Key stored');
    }

    public function test_redactor_removes_phone_email_ip_and_card_data(): void
    {
        $result = app(DataSanitizer::class)->redactText('phone 01712345678 email a@b.com ip 192.168.1.5 card 4111 1111 1111 1111');

        $this->assertStringNotContainsString('01712345678', $result['text']);
        $this->assertStringNotContainsString('a@b.com', $result['text']);
        $this->assertStringNotContainsString('192.168.1.5', $result['text']);
        $this->assertStringNotContainsString('4111 1111 1111 1111', $result['text']);
        $this->assertStringContainsString('[redacted]', $result['text']);
    }
}
