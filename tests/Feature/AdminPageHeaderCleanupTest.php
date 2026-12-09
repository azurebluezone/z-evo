<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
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
        $this->assertSame(0, substr_count($html, self::HEADER),
            'Create Subcategory must not render the redundant page header card, like admin/page/create.'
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
            $this->assertSame(0, substr_count($source, self::HEADER),
                "{$view} must not render the redundant page header card."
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

            $this->assertSame(0, substr_count($html, self::HEADER),
                "{$route} must not render the redundant page header card."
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

        $this->assertSame(0, substr_count($html, self::HEADER), 'admin/page/create must not render the redundant page header card.');
        $this->assertStringNotContainsString('Back to Manage', $html, 'admin/page/create must not gain a duplicate back button.');

        fwrite(STDOUT, PHP_EOL.'REFERENCE_PAGE_CLEAN_OK'.PHP_EOL);
    }

    public function test_brand_create_page_has_one_header(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('brands.create'))
            ->assertOk()
            ->getContent();

        $this->assertSame(0, substr_count($html, self::HEADER), 'Brand Create must not render the redundant page header card.');
        $this->assertStringContainsString('id="brandsForm"', $html);
        $this->assertStringContainsString('form="brandsForm"', $html);

        fwrite(STDOUT, PHP_EOL.'BRAND_CREATE_ONE_HEADER_OK'.PHP_EOL);
    }

    public function test_category_pages_have_one_header(): void
    {
        $admin = $this->admin();

        $create = $this->actingAs($admin)->get(route('categories.create'))->assertOk()->getContent();
        $this->assertSame(0, substr_count($create, self::HEADER), 'Category Create must not render the redundant page header card.');
        $this->assertStringContainsString('id="categoryForm"', $create);
        $this->assertStringContainsString('form="categoryForm"', $create);

        $categoryId = (int) DB::table('categories')->value('id');
        $this->assertGreaterThan(0, $categoryId, 'Need a categories row to render the edit screen.');

        $edit = $this->actingAs($admin)
            ->get(route('categories.edit', ['id' => $categoryId]))
            ->assertOk()
            ->getContent();

        $this->assertSame(0, substr_count($edit, self::HEADER), 'Category Edit must not render the redundant page header card.');
        $this->assertStringNotContainsString('Manage Categories', $edit, 'Category Edit still renders the duplicate Manage Categories button.');
        $this->assertStringContainsString('id="categoriesForm"', $edit);
        $this->assertStringContainsString('form="categoriesForm"', $edit);

        fwrite(STDOUT, PHP_EOL.'CATEGORY_PAGES_ONE_HEADER_OK'.PHP_EOL);
    }

    public function test_users_edit_and_password_pages_have_one_header(): void
    {
        $admin = $this->admin();

        $userId = (int) DB::table('users')->value('id');
        $this->assertGreaterThan(0, $userId, 'Need a users row to render the edit screen.');

        $edit = $this->actingAs($admin)
            ->get(route('users.edit', ['id' => $userId]))
            ->assertOk()
            ->getContent();

        $this->assertSame(0, substr_count($edit, self::HEADER), 'Users Edit must not render the redundant page header card.');
        $this->assertStringContainsString('id="usersForm"', $edit);
        $this->assertStringContainsString('form="usersForm"', $edit);

        $password = $this->actingAs($admin)->get(route('change_password'))->assertOk()->getContent();
        $this->assertSame(0, substr_count($password, self::HEADER), 'Change Password must not render the redundant page header card.');
        $this->assertStringContainsString('id="changePasswordForm"', $password);
        $this->assertStringContainsString('form="changePasswordForm"', $password);

        fwrite(STDOUT, PHP_EOL.'USERS_PASSWORD_ONE_HEADER_OK'.PHP_EOL);
    }

    /**
     * The comparative claim, checked as a comparison: every targeted admin
     * view must have the same page-header count as the reference screen the
     * shopkeeper named (admin/page/create), which is one.
     */
    public function test_every_targeted_admin_view_matches_the_reference_header_count(): void
    {
        $reference = (string) file_get_contents(resource_path('views/backEnd/createpage/create.blade.php'));
        $referenceCount = substr_count($reference, self::HEADER);

        $this->assertSame(0, $referenceCount, 'The admin/page/create reference must not render the redundant page header card.');

        $views = [
            // Round 1: duplicate header carried a Back to Manage button.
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
            // Round 2: second header was title-only or carried its own button.
            'brand/create.blade.php',
            'category/create.blade.php',
            'category/edit.blade.php',
            'users/edit.blade.php',
            'admin/changepassword.blade.php',
        ];

        $this->assertCount(18, $views, 'The comparison must cover all 18 targeted views.');

        foreach ($views as $view) {
            $path = resource_path('views/backEnd/'.$view);

            $this->assertFileExists($path);

            $source = (string) file_get_contents($path);

            $this->assertSame(
                $referenceCount,
                substr_count($source, self::HEADER),
                "{$view} must have the same page-header count as admin/page/create ({$referenceCount})."
            );
        }

        fwrite(STDOUT, PHP_EOL.'ADMIN_HEADER_COMPARISON_OK'.PHP_EOL);
    }
}
