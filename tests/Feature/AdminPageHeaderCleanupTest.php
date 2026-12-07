<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Admin create/edit screens must show one page header only.
 *
 * Before this: subcategory, attributes, childcategory, color, size, variant
 * and brand-edit blades rendered a sticky header card on top (title + Manage +
 * Submit) and then a second card header repeating the same title with a
 * "Back to Manage" button. The reference screen admin/page/create has only the
 * top header, so these pages had one extra button each.
 *
 * Printed markers:
 *  - SUBPAGE_CREATE_CLEAN_OK
 *  - ADMIN_BACK_BUTTON_REMOVED_OK
 *  - ADMIN_CREATE_PARITY_OK
 *  - REFERENCE_PAGE_CLEAN_OK
 */
class AdminPageHeaderCleanupTest extends TestCase
{
    private const HEADER = 'card-header d-flex justify-content-between align-items-center bg-white border-bottom py-3';

    private function admin(): User
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first()
            ?? User::query()->first();

        $this->assertNotNull($admin, 'No admin user to authenticate as.');

        return $admin;
    }

    public function test_subcategory_create_page_has_one_header(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('subcategories.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Back to Manage', $html, 'Create Subcategory still renders the extra Back to Manage button.');
        $this->assertSame(
            1,
            substr_count($html, self::HEADER),
            'Create Subcategory must render exactly one page header, like admin/page/create.'
        );

        // The outer header actions still work: the Submit button belongs to the form.
        $this->assertStringContainsString('id="subcategoriesForm"', $html);
        $this->assertStringContainsString('form="subcategoriesForm"', $html);

        fwrite(STDOUT, PHP_EOL.'SUBPAGE_CREATE_CLEAN_OK'.PHP_EOL);
    }

    public function test_admin_views_have_no_duplicate_back_button(): void
    {
        $views = [
            'subcategory/create.blade.php',
            'subcategory/edit.blade.php',
            'attributes/create.blade.php',
            'attributes/edit.blade.php',
            'childcategory/create.blade.php',
            'childcategory/edit.blade.php',
            'color/create.blade.php',
            'color/edit.blade.php',
            'size/create.blade.php',
            'size/edit.blade.php',
            'variants/create.blade.php',
            'variants/edit.blade.php',
            'brand/edit.blade.php',
        ];

        foreach ($views as $view) {
            $path = resource_path('views/backEnd/'.$view);
            $this->assertFileExists($path);

            $source = (string) file_get_contents($path);

            $this->assertStringNotContainsString('Back to Manage', $source, "{$view} still renders the duplicate Back to Manage button.");
            $this->assertSame(
                1,
                substr_count($source, self::HEADER),
                "{$view} must keep exactly one page header card."
            );
        }

        fwrite(STDOUT, PHP_EOL.'ADMIN_BACK_BUTTON_REMOVED_OK'.PHP_EOL);
    }

    public function test_admin_create_pages_render_one_header_with_save_wired(): void
    {
        $pages = [
            'subcategories.create' => 'subcategoriesForm',
            'admin.attributes.create' => 'adminForm',
            'childcategories.create' => 'childcategoriesForm',
            'colors.create' => 'colorsForm',
            'sizes.create' => 'sizesForm',
            'admin.variants.create' => 'adminForm',
        ];

        $admin = $this->admin();

        foreach ($pages as $route => $formId) {
            $html = $this->actingAs($admin)->get(route($route))->assertOk()->getContent();

            $this->assertSame(
                1,
                substr_count($html, self::HEADER),
                "{$route} must render exactly one page header."
            );
            $this->assertStringNotContainsString('Back to Manage', $html, "{$route} still renders the duplicate button.");
            $this->assertStringContainsString('id="'.$formId.'"', $html, "{$route} lost its form.");
            $this->assertStringContainsString('form="'.$formId.'"', $html, "{$route} lost the header save button wiring.");
        }

        fwrite(STDOUT, PHP_EOL.'ADMIN_CREATE_PARITY_OK'.PHP_EOL);
    }

    public function test_reference_page_create_stays_clean(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('pages.create'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, self::HEADER), 'admin/page/create must stay a single-header screen.');
        $this->assertStringNotContainsString('Back to Manage', $html, 'admin/page/create must not gain a duplicate back button.');

        fwrite(STDOUT, PHP_EOL.'REFERENCE_PAGE_CLEAN_OK'.PHP_EOL);
    }
}
