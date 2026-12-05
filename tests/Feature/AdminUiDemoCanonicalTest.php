<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Regression: the admin kit is the template every list and form copies.
 *
 * Three things were asked for and are asserted here:
 *  1. the ui-demo table uses the shared data-fm-dt grid and its JSON endpoint
 *     (not a hand-written table with fake paging),
 *  2. list screens keep exactly ONE search box - the card header owns it, so
 *     the grid must not add a second one,
 *  3. the canonical form components render no help/subtitle under a field.
 */
class AdminUiDemoCanonicalTest extends TestCase
{
    private function admin(): User
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first()
            ?? User::query()->first();

        $this->assertNotNull($admin, 'No admin user, so the admin pages cannot be authenticated.');

        return $admin;
    }

    public function test_ui_demo_page_uses_the_shared_grid_with_one_search_box(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.ui-demo'));

        $response->assertOk();
        $html = (string) $response->getContent();

        // The real grid contract, wired to the real endpoint.
        $this->assertStringContainsString('data-fm-dt', $html);
        $this->assertStringContainsString('data-fm-dt-url="'.route('admin.ui-demo.datatable').'"', $html);

        // The card header owns the search, so the grid suppresses its own.
        $this->assertStringContainsString('data-fm-dt-search="0"', $html);
        $this->assertStringContainsString('class="ui-search', $html);
        $this->assertSame(
            1,
            substr_count($html, 'name="keyword"'),
            'The ui-demo page must carry exactly one keyword search box.'
        );

        // The kit itself must not demonstrate a banned helper subtitle.
        $this->assertStringNotContainsString('form-text', $html);
    }

    public function test_ui_demo_datatable_endpoint_returns_the_standard_envelope(): void
    {
        $response = $this->actingAs($this->admin())->getJson(route('admin.ui-demo.datatable', [
            'draw' => 3,
            'start' => 0,
            'length' => 5,
        ]));

        $response->assertOk()->assertJson([
            'draw' => 3,
            'recordsTotal' => 25,
            'recordsFiltered' => 25,
        ]);

        $payload = $response->json();
        $this->assertCount(5, $payload['data'], 'length must page the rows server-side.');
        $this->assertCount(5, $payload['data'][0], 'each row must carry one cell per column.');
        $this->assertStringNotContainsString('<td', implode('', $payload['data'][0]), 'cell values must not carry their own <td>.');
        $this->assertStringContainsString('data-label="Name"', (string) $payload['data'][0][1], 'the mobile label must survive cell splitting.');
    }

    public function test_ui_demo_datatable_endpoint_filters_by_keyword(): void
    {
        $response = $this->actingAs($this->admin())->getJson(route('admin.ui-demo.datatable', [
            'draw' => 4,
            'start' => 0,
            'length' => 20,
            'search' => ['value' => 'Sample record 25'],
        ]));

        $response->assertOk()->assertJson([
            'draw' => 4,
            'recordsTotal' => 25,
            'recordsFiltered' => 1,
        ]);

        $this->assertStringContainsString('Sample record 25', (string) $response->json('data.0.1'));
    }

    public function test_product_list_keeps_a_single_search_box(): void
    {
        $response = $this->actingAs($this->admin())->get(route('products.index'));

        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString('data-fm-dt-search="0"', $html, 'The grid must not add a second search box.');
        $this->assertSame(
            1,
            substr_count($html, 'name="keyword"'),
            'The product list must carry exactly one keyword search box.'
        );
    }

    public function test_canonical_form_components_render_no_help_subtitle(): void
    {
        foreach (glob(resource_path('views/backEnd/components/*.blade.php')) ?: [] as $file) {
            $this->assertStringNotContainsString(
                'form-text',
                (string) file_get_contents($file),
                basename($file).' must not render a helper subtitle.'
            );
        }

        $views = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views/backEnd'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($views as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $this->assertStringNotContainsString(
                'help=',
                (string) file_get_contents($file->getPathname()),
                $file->getPathname().' must not pass a help subtitle to a component.'
            );
        }
    }
}
