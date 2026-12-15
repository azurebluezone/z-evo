<?php

namespace Tests\Feature;

use App\Models\AiAuditLog;
use App\Models\AiFeature;
use App\Models\AiPersona;
use App\Models\AiProviderSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiSliceProbeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\AiPermissionSeeder::class);
        \App\Services\Ai\AiFeatureGate::flush();
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function manager(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Manager'))->firstOrFail();
    }

    public function test_manager_sees_tests_page_but_no_model_sidebar_entry(): void
    {
        $page = $this->actingAs($this->manager())->get(route('admin.ai.tests.index'));
        $page->assertOk();
        $page->assertDontSee('data-sidebar-model', false);
        $this->actingAs($this->manager())->get(route('admin.ai.models.index'))->assertForbidden();
    }

    public function test_persona_store_redirects_to_index_and_lists_the_draft(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.ai.personas.store'), [
                'key' => 'probe_persona',
                'name' => 'Probe Persona',
                'tone' => 'calm',
                'locale' => 'bn',
                'brand_rules' => 'Only shop facts.',
                'banned_claims' => 'No promises.',
                'system_prompt' => 'Be brief.',
            ])
            ->assertRedirect(route('admin.ai.personas.index'));

        $this->assertDatabaseHas('ai_personas', ['key' => 'probe_persona', 'status' => 'draft']);
        $this->get(route('admin.ai.personas.index'))->assertOk()->assertSee('probe_persona', false);
    }

    public function test_provider_test_from_console_writes_a_row_the_console_lists(): void
    {
        $setting = AiProviderSetting::query()->create([
            'name' => 'Probe provider',
            'provider' => 'openai_compatible',
            'base_url' => 'http://127.0.0.1:5050/v1',
            'model' => 'auto',
            'is_active' => true,
            'is_default' => true,
        ]);

        Http::fake([
            '*/v1/models' => Http::response(['data' => [['id' => 'auto']]], 200),
            '*/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'PROBE_OK']]]], 200),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.ai.provider.test'), ['provider_id' => $setting->id])
            ->assertRedirect()
            ->assertSessionHas('provider_test');

        $this->assertTrue(AiAuditLog::query()->where('action', 'provider.tested')->exists());

        $this->get(route('admin.ai.tests.index'))->assertOk()->assertSee('data-test-probe', false);
    }

    public function test_features_page_renders_with_the_kill_switch_on(): void
    {
        \App\Models\AiSetting::setBool('ai_kill_switch', true);
        $this->actingAs($this->admin())
            ->get(route('admin.ai.features.index'))
            ->assertOk()
            ->assertSee('Kill switch active', false)
            ->assertSee('data-ai-kill-switch', false);
        \App\Models\AiSetting::setBool('ai_kill_switch', false);
    }
}
