<?php

namespace Tests\Feature;

use App\Models\AiAuditLog;
use App\Models\User;
use App\Services\Ai\AiFeatureGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AiTestConsoleTest extends TestCase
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
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function audit(string $action, bool $ok, array $after): AiAuditLog
    {
        return AiAuditLog::query()->create([
            'action' => $action,
            'target_type' => str_contains($action, 'provider') ? 'ai_provider' : 'ai_feature',
            'target_id' => (string) random_int(1000, 9999),
            'after_json' => ['ok' => $ok] + $after,
        ]);
    }

    public function test_personas_page_lists_versions_and_links_to_a_separate_create_page(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ai.personas.index'));

        $response->assertOk();
        $response->assertSee('data-persona-create', false);
        $response->assertSee('personas/create', false);
        // The inline add form is gone: no store form is rendered on the list.
        $response->assertDontSee('data-persona-create-form', false);
        $response->assertSee('data-edit-persona', false);
    }

    public function test_persona_create_page_renders_the_form(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ai.personas.create'));

        $response->assertOk();
        $response->assertSee('data-persona-create-form', false);
        $response->assertSee('js-quill-editor', false);
        $response->assertSee('persona-prompt-editor', false);
    }

    public function test_sidebar_has_a_model_entry(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ai.features.index'));

        $response->assertOk();
        $response->assertSee('data-sidebar-model', false);
        $response->assertSee('admin/ai/models', false);
    }

    public function test_features_kill_switch_sits_in_the_page_action_bar(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.ai.features.index'))
            ->assertOk()
            ->getContent();

        $actions = strpos($html, 'data-page-actions');
        $switch = strpos($html, 'data-ai-kill-switch');
        $table = strpos($html, 'data-feature-actions');

        $this->assertNotFalse($actions, 'features: action bar present');
        $this->assertNotFalse($switch, 'features: kill switch marker present');
        $this->assertNotFalse($table, 'features: feature action group present');
        $this->assertGreaterThan($actions, $switch, 'features: kill switch inside the action bar');
        $this->assertGreaterThan($switch, $table, 'features: feature row actions below the header bar');
    }

    public function test_test_console_shows_stats_filters_and_inline_results(): void
    {
        $this->audit('provider.tested', true, [
            'provider' => 'openai', 'model' => 'gpt-test', 'answer' => 'PROVIDER_OK', 'latency_ms' => 120,
        ]);
        $this->audit('persona.tested', false, [
            'error' => 'PERSONA_TIMEOUT', 'latency_ms' => 900,
        ]);

        $response = $this->actingAs($this->admin())->get(route('admin.ai.tests.index'));

        $response->assertOk();
        $response->assertSee('data-test-stats', false);
        $response->assertSee('name="q"', false);
        $response->assertSee('name="status"', false);
        $response->assertSee('data-provider-test-form', false);
        $response->assertSee('data-test-result', false);
        $response->assertSee('PROVIDER_OK', false);
        $response->assertSee('PERSONA_TIMEOUT', false);
        // No popup: results are rendered as table rows on the page.
        $response->assertDontSee('data-test-modal', false);
        $response->assertDontSee('data-bs-toggle="modal"', false);
    }

    public function test_test_console_filters_by_status_and_search(): void
    {
        $this->audit('provider.tested', true, [
            'provider' => 'openai', 'model' => 'gpt-test', 'answer' => 'PROVIDER_OK', 'latency_ms' => 120,
        ]);
        $this->audit('feature.tested', false, [
            'error' => 'FEATURE_FAILED', 'latency_ms' => 900,
        ]);

        $passed = $this->actingAs($this->admin())->get(route('admin.ai.tests.index', ['status' => 'passed']));
        $passed->assertOk();
        $passed->assertSee('PROVIDER_OK', false);
        $passed->assertDontSee('FEATURE_FAILED', false);

        $failed = $this->get(route('admin.ai.tests.index', ['status' => 'failed']));
        $failed->assertOk();
        $failed->assertSee('FEATURE_FAILED', false);
        $failed->assertDontSee('PROVIDER_OK', false);

        $search = $this->get(route('admin.ai.tests.index', ['q' => 'PROVIDER_OK']));
        $search->assertOk();
        $search->assertSee('PROVIDER_OK', false);
        $search->assertDontSee('FEATURE_FAILED', false);
    }

    public function test_test_console_renders_exactly_one_shared_stat_grid(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.ai.tests.index'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'data-admin-stat-grid'), 'one shared stat grid');
        $this->assertSame(1, substr_count($html, 'data-test-stats'), 'one compact stat strip');
    }
}
