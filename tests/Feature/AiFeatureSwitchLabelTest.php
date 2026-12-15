<?php

namespace Tests\Feature;

use App\Models\AiFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class AiFeatureSwitchLabelTest extends TestCase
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

    public function test_feature_switch_shows_only_the_toggle_with_a_screen_reader_label(): void
    {
        AiFeature::query()->updateOrCreate(
            ['key' => 'ai_coupon_assist'],
            ['enabled' => true, 'rollout_percent' => 100, 'daily_budget_usd' => 0]
        );

        $page = $this->actingAs($this->admin())->get(route('admin.ai.features.index'));

        $page->assertOk();
        // The word is not visible any more: the label is clipped for sighted
        // users and kept for screen readers.
        $page->assertSee('class="form-check-label visually-hidden" for="feature-ai_coupon_assist"', false);
        // Every other switch keeps its visible label, e.g. the kill switch.
        $page->assertSee('<label class="form-check-label" for="kill-switch-enabled">Stop every AI route</label>', false);
    }

    public function test_switch_component_keeps_visible_labels_by_default(): void
    {
        $visible = Blade::render('<x-admin.switch name="status" label="Active" :checked="true" />');

        $this->assertStringContainsString('class="form-check-label" for="switch-status">Active</label>', $visible);
        $this->assertStringNotContainsString('visually-hidden', $visible);

        $hidden = Blade::render('<x-admin.switch name="enabled" label="Enabled" :checked="true" :label-hidden="true" />');

        $this->assertStringContainsString('class="form-check-label visually-hidden" for="switch-enabled">Enabled</label>', $hidden);
    }
}
