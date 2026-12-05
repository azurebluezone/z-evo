<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Regression: the admin form language stays one component set.
 *
 * Asserted here:
 *  1. the screenshot-named pages (visitors, courier) and the Product
 *     create/edit forms carry no raw class="btn " markup and no muted
 *     paragraph directly under their page <h4>,
 *  2. no backEnd blade keeps a muted subtitle paragraph after its page <h4>,
 *  3. the Product create/edit forms and the shared SEO partial carry no
 *     placeholder attribute and do use the canonical field components,
 *  4. the canonical input/textarea components never emit a placeholder
 *     attribute even when a caller passes one,
 *  5. the legacy confirm/toggle hooks stay gone and js-auto-submit remains,
 *  6. the Order/Product header parity and section counts survive the form
 *     rewrite,
 *  7. the global raw button count stays below the 399 baseline.
 */
class AdminFormCanonicalTest extends TestCase
{
    private const NAMED_DIRS = [
        'resources/views/backEnd/visitors',
        'resources/views/backEnd/courier',
    ];

    private const NAMED_FILES = [
        'resources/views/backEnd/product/create.blade.php',
        'resources/views/backEnd/product/edit.blade.php',
    ];

    private const PRODUCT_FORM_FILES = [
        'resources/views/backEnd/product/create.blade.php',
        'resources/views/backEnd/product/edit.blade.php',
    ];

    private const RAW_BUTTON_BASELINE = 399;

    /** Every backEnd blade, sorted. */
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

    /** Every blade under one relative directory. */
    private function viewsIn(string $relativeDir): array
    {
        $files = glob(base_path($relativeDir).'/*.blade.php') ?: [];
        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        return str_replace(base_path().'/', '', $path);
    }

    public function test_named_pages_have_no_raw_buttons_or_page_subtitles(): void
    {
        foreach (self::NAMED_DIRS as $dir) {
            $files = $this->viewsIn($dir);
            $this->assertNotEmpty($files, $dir.' must contain admin views.');

            $usesCanonicalButton = false;

            foreach ($files as $path) {
                $contents = (string) file_get_contents($path);
                $relative = $this->relative($path);

                $this->assertStringNotContainsString(
                    'class="btn ',
                    $contents,
                    $relative.' still renders a raw btn class instead of <x-admin.button>.'
                );

                $this->assertDoesNotMatchRegularExpression(
                    '~</h4>\s*<p class="text-muted~s',
                    $contents,
                    $relative.' still prints a muted subtitle under its page <h4>.'
                );

                $usesCanonicalButton = $usesCanonicalButton || str_contains($contents, 'x-admin.button');
            }

            $this->assertTrue(
                $usesCanonicalButton,
                $dir.' must use the canonical button component.'
            );
        }

        foreach (self::NAMED_FILES as $relative) {
            $path = base_path($relative);
            $this->assertFileExists($path);

            $contents = (string) file_get_contents($path);

            $this->assertStringNotContainsString(
                'class="btn ',
                $contents,
                $relative.' still renders a raw btn class instead of <x-admin.button>.'
            );

            $this->assertDoesNotMatchRegularExpression(
                '~</h4>\s*<p class="text-muted~s',
                $contents,
                $relative.' still prints a muted subtitle under its page <h4>.'
            );
        }
    }

    public function test_no_page_header_subtitle_in_admin(): void
    {
        foreach ($this->backEndViews() as $path) {
            $contents = (string) file_get_contents($path);
            $relative = $this->relative($path);

            $this->assertDoesNotMatchRegularExpression(
                '~</h4>\s*<p class="text-muted~s',
                $contents,
                $relative.' prints a muted subtitle paragraph directly under its page <h4>.'
            );
        }
    }

    public function test_product_and_seo_forms_have_no_placeholders(): void
    {
        $seoPartial = 'resources/views/backEnd/layouts/partials/seo-meta-form.blade.php';

        foreach (array_merge(self::PRODUCT_FORM_FILES, [$seoPartial]) as $relative) {
            $path = base_path($relative);
            $this->assertFileExists($path);

            $contents = (string) file_get_contents($path);

            $this->assertStringNotContainsString(
                'placeholder',
                $contents,
                $relative.' still carries a placeholder (or data-placeholder) attribute.'
            );
        }

        $create = (string) file_get_contents(base_path('resources/views/backEnd/product/create.blade.php'));
        $edit = (string) file_get_contents(base_path('resources/views/backEnd/product/edit.blade.php'));
        $seo = (string) file_get_contents(base_path($seoPartial));

        $this->assertStringContainsString(
            '<x-admin.input name="name"',
            $create,
            'Product create must render its name field through <x-admin.input>.'
        );
        $this->assertStringContainsString(
            '<x-admin.input name="name"',
            $edit,
            'Product edit must render its name field through <x-admin.input>.'
        );

        $this->assertStringContainsString('x-admin.input', $seo, 'SEO fields must use <x-admin.input>.');
        $this->assertStringContainsString('x-admin.textarea', $seo, 'SEO fields must use <x-admin.textarea>.');
        $this->assertStringContainsString('x-admin.select', $seo, 'SEO fields must use <x-admin.select>.');
    }

    public function test_canonical_fields_never_render_placeholders(): void
    {
        // The components read $errors; without a request the error bag must be
        // shared explicitly. old() falls back to the passed value when no
        // session is bound, which is exactly what this render needs.
        view()->share('errors', new ViewErrorBag);

        $input = Blade::render(
            '<x-admin.input name="probe" label="Probe field" placeholder="Should not render" />'
        );

        $this->assertStringContainsString('Probe field', $input);
        $this->assertStringNotContainsString('placeholder', $input, 'x-admin.input must not render a placeholder.');
        $this->assertStringNotContainsString('Should not render', $input, 'x-admin.input must drop the placeholder text.');

        $textarea = Blade::render(
            '<x-admin.textarea name="probe_text" label="Probe text" placeholder="Should not render" />'
        );

        $this->assertStringContainsString('Probe text', $textarea);
        $this->assertStringNotContainsString('placeholder', $textarea, 'x-admin.textarea must not render a placeholder.');
        $this->assertStringNotContainsString('Should not render', $textarea, 'x-admin.textarea must drop the placeholder text.');
    }

    public function test_confirm_and_toggle_hooks_stay_unified(): void
    {
        foreach ($this->backEndViews() as $path) {
            $contents = (string) file_get_contents($path);
            $relative = $this->relative($path);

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

    public function test_order_header_parity_survives_form_changes(): void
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

    public function test_global_raw_button_count_drops_below_baseline(): void
    {
        $count = 0;
        $filesWithRawButtons = 0;

        foreach ($this->backEndViews() as $path) {
            $contents = (string) file_get_contents($path);
            $matches = substr_count($contents, 'class="btn ');

            if ($matches > 0) {
                $count += $matches;
                $filesWithRawButtons++;
            }
        }

        $this->assertLessThan(
            self::RAW_BUTTON_BASELINE,
            $count,
            'Raw class="btn " markup across backEnd views must stay below the 399 baseline; found '
                .$count.' in '.$filesWithRawButtons.' files.'
        );

        foreach (self::NAMED_DIRS as $dir) {
            foreach ($this->viewsIn($dir) as $path) {
                $this->assertStringNotContainsString(
                    'class="btn ',
                    (string) file_get_contents($path),
                    $this->relative($path).' must stay free of raw btn markup.'
                );
            }
        }
    }

    private function firstHeaderClass(string $html): ?string
    {
        return preg_match('/card-header d-flex [^"]*/', $html, $match) ? $match[0] : null;
    }
}
