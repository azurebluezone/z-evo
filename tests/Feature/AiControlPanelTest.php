<?php

namespace Tests\Feature;

use App\Models\AiAuditLog;
use App\Models\AiFeature;
use App\Models\AiPersona;
use App\Models\AiRequest;
use App\Models\AiSetting;
use App\Models\User;
use App\Services\Ai\AiFeatureGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiControlPanelTest extends TestCase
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
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first();
        $this->assertNotNull($admin, 'No Admin user exists.');

        return $admin;
    }

    public function test_every_ai_control_panel_page_renders(): void
    {
        $this->actingAs($this->admin());

        foreach ([
            'admin.ai.features.index' => 'data-ai-admin-page="features"',
            'admin.ai.personas.index' => 'data-ai-admin-page="personas"',
            'admin.ai.logs.index' => 'data-ai-admin-page="logs"',
            'admin.ai.usage.index' => 'data-ai-admin-page="usage"',
            'admin.ai.approvals.index' => 'data-ai-admin-page="approvals"',
            'admin.ai.provider.edit' => 'data-ai-admin-page="provider"',
        ] as $route => $marker) {
            $response = $this->get(route($route));
            $response->assertOk();
            $response->assertSee($marker, false);
        }
    }

    public function test_feature_toggle_writes_the_flag_and_an_audit_row(): void
    {
        $feature = AiFeature::query()->firstOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => false, 'rollout_percent' => 0, 'daily_budget_usd' => 0]
        );

        $response = $this->actingAs($this->admin())->post(route('admin.ai.features.update', $feature), [
            'enabled' => 1,
            'rollout_percent' => 40,
            'daily_budget_usd' => 3.50,
        ]);

        $response->assertRedirect();
        $feature->refresh();

        $this->assertTrue($feature->enabled);
        $this->assertSame(40, $feature->rollout_percent);
        $this->assertSame('3.50', (string) $feature->daily_budget_usd);
        $this->assertTrue(AiAuditLog::query()->where('action', 'feature.updated')->exists());
    }

    public function test_persona_versions_publish_and_archive_the_previous_one(): void
    {
        $admin = $this->admin();
        $payload = [
            'key' => 'storefront-guide',
            'name' => 'Storefront Guide',
            'tone' => 'warm',
            'locale' => 'bn',
            'brand_rules' => 'Never invent stock.',
            'banned_claims' => 'Do not promise same-day delivery.',
            'system_prompt' => 'Answer in Bengali.',
        ];

        $this->actingAs($admin)->post(route('admin.ai.personas.store'), $payload)->assertRedirect();
        $first = AiPersona::query()->where('key', 'storefront-guide')->where('version', 1)->firstOrFail();
        $this->assertSame('draft', $first->status);
        $this->assertStringContainsString('Do not promise same-day delivery.', $first->preview());

        $this->post(route('admin.ai.personas.publish', $first), ['confirm' => 1])->assertRedirect();
        $this->assertSame('published', $first->refresh()->status);

        $this->post(route('admin.ai.personas.store'), $payload)->assertRedirect();
        $second = AiPersona::query()->where('key', 'storefront-guide')->where('version', 2)->firstOrFail();

        $this->post(route('admin.ai.personas.publish', $second), ['confirm' => 1])->assertRedirect();

        $this->assertSame('archived', $first->refresh()->status);
        $this->assertSame('published', $second->refresh()->status);
        $this->assertNotNull($second->published_at);
    }

    public function test_retention_command_removes_old_requests_and_keeps_new_ones(): void
    {
        $old = AiRequest::query()->create([
            'request_uid' => (string) Str::ulid(),
            'feature_key' => 'ai_nl_search',
            'status' => 'done',
            'payload_json' => ['query' => 'old'],
        ]);
        $old->forceFill(['created_at' => now()->subDays(120)])->save();

        $fresh = AiRequest::query()->create([
            'request_uid' => (string) Str::ulid(),
            'feature_key' => 'ai_nl_search',
            'status' => 'done',
            'payload_json' => ['query' => 'fresh'],
        ]);

        $this->artisan('ai:retention-prune', ['--days' => 90])->assertExitCode(0);

        $this->assertNull(AiRequest::query()->find($old->id));
        $this->assertNotNull(AiRequest::query()->find($fresh->id));
    }

    public function test_kill_switch_toggle_blocks_ai_routes_but_not_the_storefront(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_nl_search'],
            ['enabled' => true, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );
        AiFeatureGate::flush();

        $this->actingAs($this->admin())
            ->post(route('admin.ai.kill-switch'), ['enabled' => 1])
            ->assertRedirect();

        $this->assertTrue(AiSetting::bool('ai_kill_switch', false));

        $this->postJson('/ai/text', [
            'query' => 'baby dress',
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
