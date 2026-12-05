<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regression: the admin panel must use one button, one confirm hook, one
 * toggle hook, and one card-header pattern.
 *
 * Asserted here:
 *  1. the audited remaining views carry no raw class="btn ..." markup and do
 *     use the canonical <x-admin.button> component,
 *  2. no backEnd view calls the legacy triggerDeleteModal() helper or submits
 *     a toggle with an inline onchange handler - delete-confirm and
 *     js-auto-submit are the only hooks,
 *  3. the Order create/edit page header classes equal Product's, and the
 *     Order section count did not grow (3 titled sections on create, 4 cards
 *     on edit, one of which is the save-actions card).
 */
class AdminCanonicalButtonsAndHooksTest extends TestCase
{
    /** Views named by the audit as still carrying legacy buttons. */
    private const AUDITED_FILES = [
        'resources/views/backEnd/landing-pages/show.blade.php',
        'resources/views/backEnd/createpage/index.blade.php',
        'resources/views/backEnd/apiintegration/pay_manage.blade.php',
        'resources/views/backEnd/apiintegration/payment_methods.blade.php',
        'resources/views/backEnd/contact/index.blade.php',
        'resources/views/backEnd/permissions/index.blade.php',
        'resources/views/backEnd/brand/index.blade.php',
        'resources/views/backEnd/brand/_row.blade.php',
        'resources/views/backEnd/category/index.blade.php',
        'resources/views/backEnd/category/_row.blade.php',
        'resources/views/backEnd/category/create.blade.php',
        'resources/views/backEnd/product/index.blade.php',
        'resources/views/backEnd/product/create.blade.php',
        'resources/views/backEnd/product/edit.blade.php',
        'resources/views/backEnd/product/_row.blade.php',
        'resources/views/backEnd/order/create.blade.php',
        'resources/views/backEnd/order/edit.blade.php',
        'resources/views/backEnd/order/_row.blade.php',
        'resources/views/backEnd/order/board.blade.php',
        'resources/views/backEnd/users/index.blade.php',
        'resources/views/backEnd/admin/dashboard.blade.php',
        'resources/views/backEnd/promo-banner/index.blade.php',
        'resources/views/backEnd/attributes/index.blade.php',
        'resources/views/backEnd/customer/_row.blade.php',
        'resources/views/backEnd/coupon/_row.blade.php',
        'resources/views/backEnd/childcategory/index.blade.php',
        'resources/views/backEnd/subcategory/index.blade.php',
        'resources/views/backEnd/sms/index.blade.php',
        'resources/views/backEnd/flash-sale/index.blade.php',
        'resources/views/backEnd/banner/_row.blade.php',
        'resources/views/backEnd/recommendations/index.blade.php',
        'resources/views/backEnd/courier/settings.blade.php',
    ];

    /** Every backEnd blade, for the hook audit. */
    private function backEndViews(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views/backEnd'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    public function test_named_remaining_files_have_no_raw_buttons(): void
    {
        foreach (self::AUDITED_FILES as $relative) {
            $path = base_path($relative);
            $this->assertFileExists($path, $relative.' is named by the audit and must exist.');

            $contents = (string) file_get_contents($path);

            $this->assertStringNotContainsString(
                'class="btn ',
                $contents,
                $relative.' still renders a raw btn class instead of <x-admin.button>.'
            );

            $this->assertStringContainsString(
                'x-admin.button',
                $contents,
                $relative.' must use the canonical button component.'
            );
        }
    }

    public function test_no_conflicting_confirm_or_toggle_hooks(): void
    {
        foreach ($this->backEndViews() as $path) {
            $relative = str_replace(base_path().'/', '', $path);
            $contents = (string) file_get_contents($path);

            $this->assertStringNotContainsString(
                'triggerDeleteModal(',
                $contents,
                $relative.' still calls the legacy triggerDeleteModal() helper; use class="delete-confirm".'
            );

            $this->assertStringNotContainsString(
                'onchange="this.form.submit()"',
                $contents,
                $relative.' still submits a toggle inline; use the js-auto-submit hook.'
            );

            $this->assertStringNotContainsString(
                'onchange="document.getElementById',
                $contents,
                $relative.' still submits a form by id inline; use the js-auto-submit hook.'
            );
        }

        $customerRow = (string) file_get_contents(resource_path('views/backEnd/customer/_row.blade.php'));

        $this->assertStringContainsString(
            'js-auto-submit',
            $customerRow,
            'customer/_row.blade.php must use the canonical toggle hook.'
        );
    }

    public function test_order_header_matches_product_without_adding_sections(): void
    {
        $orderCreate = (string) file_get_contents(resource_path('views/backEnd/order/create.blade.php'));
        $productCreate = (string) file_get_contents(resource_path('views/backEnd/product/create.blade.php'));
        $orderEdit = (string) file_get_contents(resource_path('views/backEnd/order/edit.blade.php'));
        $productEdit = (string) file_get_contents(resource_path('views/backEnd/product/edit.blade.php'));

        $this->assertSame(
            $this->firstHeaderClass($productCreate),
            $this->firstHeaderClass($orderCreate),
            'Order create card-header classes must match Product create.'
        );

        $this->assertSame(
            $this->firstHeaderClass($productEdit),
            $this->firstHeaderClass($orderEdit),
            'Order edit card-header classes must match Product edit.'
        );

        $this->assertSame(
            3,
            substr_count($orderCreate, 'card-title mb-0 fw-semibold'),
            'Order create must keep its 3 sections.'
        );

        $this->assertSame(
            4,
            substr_count($orderEdit, 'card-title mb-0 fw-semibold'),
            'Order edit must keep its 4 cards, now each with the Product card-header markup.'
        );
    }

    private function firstHeaderClass(string $html): ?string
    {
        return preg_match('/card-header d-flex [^"]*/', $html, $match) ? $match[0] : null;
    }
}
