<?php

namespace Tests\Feature;

use App\Models\AiPersona;
use App\Models\User;
use App\Services\Ai\AiFeatureGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Guards the AI admin polish: no secondary subtitle under a page heading and
 * the actions/forms use the canonical admin components instead of hand-rolled
 * helpers.
 */
class AiAdminPolishTest extends TestCase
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

    public function test_ai_pages_carry_no_secondary_header_subtitles(): void
    {
        $pages = [
            'admin.ai.features.index' => 'Turn each AI route on or off',
            'admin.ai.personas.index' => 'Versioned identities the assistant can speak as',
            'admin.ai.tests.index' => 'Run a provider test and review',
        ];

        foreach ($pages as $route => $subtitle) {
            $response = $this->actingAs($this->admin())->get(route($route));

            $response->assertOk();
            $response->assertDontSee($subtitle, false);
        }
    }

    public function test_features_action_bar_uses_the_canonical_button(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ai.features.index'));

        $response->assertOk();
        $response->assertSee('data-page-actions', false);
        $response->assertSee('data-kill-switch-form', false);
        $response->assertSee('data-test-console', false);
        $response->assertSee('href="'.route('admin.ai.tests.index').'"', false);
        $response->assertSee('class="btn btn-outline-primary btn-sm waves-effect"', false);
        $response->assertDontSee('<small class="text-muted">Turn each AI route', false);
    }

    public function test_persona_actions_use_the_canonical_button(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ai.personas.index'));

        $response->assertOk();
        $response->assertSee('data-persona-create', false);
        $response->assertSee('data-edit-persona', false);
        $response->assertSee('class="btn btn-primary btn-sm waves-effect"', false);
        $response->assertSee('class="btn btn-outline-secondary btn-sm"', false);
    }

    public function test_persona_list_create_and_edit_answer_end_to_end(): void
    {
        $admin = $this->admin();
        $persona = AiPersona::query()->latest('id')->firstOrFail();

        $list = $this->actingAs($admin)->get(route('admin.ai.personas.index'));
        $list->assertOk();
        $list->assertSee('data-persona-create', false);
        $list->assertSee('data-persona-current', false);

        $create = $this->actingAs($admin)->get(route('admin.ai.personas.create'));
        $create->assertOk();
        $create->assertSee('data-persona-create-form', false);
        $create->assertSee('name="key"', false);
        $create->assertSee('name="name"', false);

        $edit = $this->actingAs($admin)->get(route('admin.ai.personas.edit', $persona));
        $edit->assertOk();
        $edit->assertSee('name="key"', false);
    }

    public function test_test_console_uses_the_canonical_form_controls(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ai.tests.index'));

        $response->assertOk();
        $response->assertSee('name="q"', false);
        $response->assertSee('name="status"', false);
        $response->assertSee('data-test-stats', false);
        $response->assertSee('class="form-control"', false);
        $response->assertSee('class="form-select"', false);
        $response->assertDontSee('aria-label="Clear filters"', false);
    }
}
