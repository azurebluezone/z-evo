<?php

namespace Tests\Feature;

use App\Models\BackgroundRemovalSetting;
use App\Models\RemovalProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RemovalSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Rows seeded for the admin page must not leak into these tests.
        RemovalProvider::query()->delete();
    }

    private function admin(): User
    {
        return User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->firstOrFail();
    }

    private function provider(array $overrides = []): RemovalProvider
    {
        return RemovalProvider::query()->create(array_merge([
            'name' => 'Poof',
            'base_url' => 'https://api.poof.bg',
            'provider_type' => 'poof',
            'api_key' => 'pk-live-1234',
            'header_name' => 'x-api-key',
            'enabled' => true,
            'sort_order' => 10,
            'timeout_seconds' => 30,
        ], $overrides));
    }

    public function test_page_lists_rows_and_the_add_form_has_only_three_fields(): void
    {
        $this->provider(['name' => 'Poof Row', 'sort_order' => 10]);
        $this->provider(['name' => 'PicWish Row', 'provider_type' => 'picwish', 'sort_order' => 20]);

        $this->actingAs($this->admin())
            ->get(route('admin.removal-settings.index'))
            ->assertOk()
            ->assertSee('Removal Settings')
            ->assertSee('Add provider')
            ->assertSee('Poof Row')
            ->assertSee('PicWish Row')
            ->assertSeeInOrder(['Poof Row', 'PicWish Row'])
            ->assertSee('data-sort-order="10"', false)
            ->assertSee('data-sort-order="20"', false)
            ->assertSee('<th>Provider</th>', false)
            ->assertSee('<th>State</th>', false)
            ->assertDontSee('<th>Base URL</th>', false)
            ->assertDontSee('<th>API key</th>', false)
            ->assertDontSee('<th>Header</th>', false)
            ->assertDontSee('<th>Timeout</th>', false);

        $this->actingAs($this->admin())
            ->get(route('admin.removal-settings.create'))
            ->assertOk()
            ->assertSee('Add provider')
            ->assertSee('name="name"', false)
            ->assertSee('name="base_url"', false)
            ->assertSee('name="api_key"', false)
            ->assertDontSee('name="provider_type"', false)
            ->assertDontSee('name="header_name"', false)
            ->assertDontSee('name="sort_order"', false)
            ->assertDontSee('name="timeout_seconds"', false)
            ->assertDontSee('name="enabled"', false)
            ->assertSee('form="removalProviderForm"', false);
    }

    public function test_store_encrypts_the_key_and_never_shows_it_in_the_table(): void
    {
        $this->actingAs($this->admin())->post(route('admin.removal-settings.store'), [
            'name' => 'Clipdrop Row',
            'base_url' => 'https://clipdrop-api.co',
            'api_key' => 'sk-live-secret-9876',
        ])->assertRedirect(route('admin.removal-settings.index'));

        $provider = RemovalProvider::query()->where('name', 'Clipdrop Row')->firstOrFail();

        $this->assertSame('sk-live-secret-9876', $provider->api_key);
        $this->assertSame('clipdrop', $provider->provider_type);
        $this->assertSame('x-api-key', $provider->header_name);
        $this->assertSame(45, $provider->timeout_seconds);
        $this->assertSame(10, $provider->sort_order);
        $this->assertTrue($provider->enabled);

        $raw = DB::table('removal_providers')->where('id', $provider->id)->value('api_key');
        $this->assertNotSame('sk-live-secret-9876', $raw);
        $this->assertStringNotContainsString('sk-live-secret-9876', (string) $raw);

        $this->actingAs($this->admin())
            ->get(route('admin.removal-settings.index'))
            ->assertOk()
            ->assertDontSee('sk-live-secret-9876')
            ->assertDontSee('••••••9876')
            ->assertSee('data-bs-title="https://clipdrop-api.co"', false);
    }

    public function test_blank_key_on_update_keeps_the_saved_key_and_a_new_key_replaces_it(): void
    {
        $provider = $this->provider(['api_key' => 'pk-old-1111']);

        $this->actingAs($this->admin())->post(route('admin.removal-settings.update', $provider), [
            'name' => 'Poof renamed',
            'base_url' => 'https://api.poof.bg',
            'api_key' => '',
        ])->assertRedirect(route('admin.removal-settings.index'));

        $this->assertSame('pk-old-1111', $provider->fresh()->api_key);
        $this->assertSame('Poof renamed', $provider->fresh()->name);
        $this->assertSame(10, $provider->fresh()->sort_order);

        $this->actingAs($this->admin())->post(route('admin.removal-settings.update', $provider), [
            'name' => 'Poof renamed',
            'base_url' => 'https://api.poof.bg',
            'api_key' => 'pk-new-2222',
        ])->assertRedirect(route('admin.removal-settings.index'));

        $this->assertSame('pk-new-2222', $provider->fresh()->api_key);
    }

    public function test_toggle_delete_and_validation(): void
    {
        $provider = $this->provider(['enabled' => true]);

        $this->actingAs($this->admin())
            ->post(route('admin.removal-settings.toggle', $provider))
            ->assertRedirect(route('admin.removal-settings.index'));

        $this->assertFalse($provider->fresh()->enabled);

        $this->actingAs($this->admin())
            ->post(route('admin.removal-settings.store'), [
                'name' => 'Bad URL',
                'base_url' => 'not-a-url',
            ])
            ->assertSessionHasErrors('base_url');

        $this->actingAs($this->admin())
            ->post(route('admin.removal-settings.destroy', $provider))
            ->assertRedirect(route('admin.removal-settings.index'));

        $this->assertDatabaseMissing('removal_providers', ['id' => $provider->id]);
    }

    public function test_feature_switch_lives_on_removal_settings_and_saves_the_state(): void
    {
        $settings = BackgroundRemovalSetting::current();
        $settings->enabled = true;
        $settings->save();

        $this->actingAs($this->admin())
            ->get(route('admin.removal-settings.index'))
            ->assertOk()
            ->assertSee(route('admin.background-removal.update'), false)
            ->assertSee('Background removal is active');

        $this->actingAs($this->admin())
            ->post(route('admin.background-removal.update'), [])
            ->assertRedirect(route('admin.removal-settings.index'));

        $this->assertFalse($settings->fresh()->enabled);

        $this->actingAs($this->admin())
            ->get(route('admin.background-removal.index'))
            ->assertOk()
            ->assertDontSee('name="enabled"', false)
            ->assertDontSee('name="auto_apply"', false)
            ->assertDontSee('name="keep_original"', false)
            ->assertDontSee('php_threshold');
    }

    public function test_background_removal_page_is_one_upload_with_a_loader_and_recent_strip(): void
    {
        $this->provider(['name' => 'Row One']);

        $this->actingAs($this->admin())
            ->get(route('admin.background-removal.index'))
            ->assertOk()
            ->assertSee('data-bgremove-upload-form', false)
            ->assertSee('data-bgremove-loader', false)
            ->assertSee('data-bgremove-busy', false)
            ->assertDontSee('data-bgremove-test-form', false)
            ->assertDontSee('name="provider_key"', false)
            ->assertDontSee('name="provider_endpoint"', false)
            ->assertDontSee('name="provider_header"', false)
            ->assertDontSee('name="provider"', false)
            ->assertDontSee('Managed in Removal Settings')
            ->assertDontSee('1 enabled');
    }

    public function test_provider_type_is_detected_from_the_base_url(): void
    {
        $this->assertSame('poof', RemovalProvider::typeFromBaseUrl('https://api.poof.bg'));
        $this->assertSame('picwish', RemovalProvider::typeFromBaseUrl('https://techhk.aoscdn.com'));
        $this->assertSame('clipdrop', RemovalProvider::typeFromBaseUrl('https://clipdrop-api.co'));
        $this->assertSame('ai_engine', RemovalProvider::typeFromBaseUrl('https://background-removal-ai.p.rapidapi.com'));
        $this->assertSame('generic', RemovalProvider::typeFromBaseUrl('https://example.test'));

        $this->assertSame('x-rapidapi-key', RemovalProvider::defaultHeaderFor('ai_engine'));
        $this->assertSame('x-api-key', RemovalProvider::defaultHeaderFor('poof'));
    }

    public function test_store_detects_the_ai_engine_shape(): void
    {
        $this->actingAs($this->admin())->post(route('admin.removal-settings.store'), [
            'name' => 'AI Engine Row',
            'base_url' => 'https://background-removal-ai.p.rapidapi.com',
            'api_key' => '',
        ])->assertRedirect(route('admin.removal-settings.index'));

        $provider = RemovalProvider::query()->where('name', 'AI Engine Row')->firstOrFail();

        $this->assertSame('ai_engine', $provider->provider_type);
        $this->assertSame('x-rapidapi-key', $provider->header_name);
        $this->assertSame(
            'https://background-removal-ai.p.rapidapi.com/remove-background',
            $provider->endpoint()
        );
    }

    public function test_endpoint_builder_appends_the_type_path_without_doubling_it(): void
    {
        $this->assertSame(
            'https://api.poof.bg/v1/remove',
            $this->provider(['base_url' => 'https://api.poof.bg'])->endpoint()
        );

        $this->assertSame(
            'https://techhk.aoscdn.com/api/tasks/visual/segmentation',
            $this->provider([
                'base_url' => 'https://techhk.aoscdn.com',
                'provider_type' => 'picwish',
            ])->endpoint()
        );

        $this->assertSame(
            'https://clipdrop-api.co/remove-background/v1',
            $this->provider([
                'base_url' => 'https://clipdrop-api.co',
                'provider_type' => 'clipdrop',
            ])->endpoint()
        );

        $this->assertSame(
            'https://api.poof.bg/v1/remove',
            $this->provider(['base_url' => 'https://api.poof.bg/v1/remove'])->endpoint()
        );
    }
}
