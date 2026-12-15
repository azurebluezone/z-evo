<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\GeneralSetting;
use App\Models\HomepageCollection;
use App\Models\LandingPage;
use App\Models\Product;
use App\Models\SeoMeta;
use App\Models\Template;
use App\Services\SeoAutoGenerator;
use App\Services\SeoMetaService;
use App\Services\SeoResolver;
use App\Support\MetaText;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * SEO pack: admin fields, save-time generation, stored source marks,
 * query-free canonical, length limits and plain-text escaping.
 *
 * Every database write happens inside a transaction that is rolled back, so
 * the assertions can use the real schema without touching the shop's data.
 */
class SeoPackTest extends TestCase
{
    use DatabaseTransactions;

    private const SEO_FORM = 'backEnd.layouts.partials.seo-meta-form';

    private function seoRequest(array $seo = []): Request
    {
        return Request::create('/', 'POST', [
            'seo_meta' => $seo + [
                'meta_title' => '',
                'meta_description' => '',
                'canonical_url' => '',
            ],
        ]);
    }

    private function setShopName(string $name = 'Test Shop'): void
    {
        $settings = GeneralSetting::query()->where('status', 1)->first()
            ?? GeneralSetting::query()->first();

        if (! $settings) {
            GeneralSetting::query()->create([
                'name' => $name,
                'white_logo' => '',
                'dark_logo' => '',
                'favicon' => '',
                'status' => 1,
            ]);

            return;
        }

        $settings->forceFill(['name' => $name])->save();
    }

    private function makeCategory(string $name = 'Winter Jackets', string $slug = 'winter-jackets', string $body = '<p>Warm <b>jackets</b> for the cold season</p>'): Category
    {
        return Category::create([
            'name' => $name,
            'slug' => $slug,
            'status' => 1,
            'meta_decription' => $body,
        ]);
    }

    private function renderSeoForm(\Illuminate\Database\Eloquent\Model $model): string
    {
        // Admin layouts share this bag through the web middleware; a directly
        // rendered partial needs the same environment.
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        return view(self::SEO_FORM, ['model' => $model])->render();
    }

    private function assertWholeWordCut(string $source, string $cut, int $limit): void    {
        $this->assertLessThanOrEqual($limit, mb_strlen($cut), 'value exceeds its limit');
        $this->assertStringContainsString($cut, $source, 'cut is not a prefix of the source');

        $next = mb_substr($source, mb_strlen($cut), 1);

        $this->assertTrue(
            $next === '' || $next === ' ' || in_array($next, [',', '.', ';', ':', '-'], true),
            'the value was cut in the middle of a word: ...'.$next
        );
    }

    public function test_seo_fields_exist_on_every_seo_page(): void
    {
        $forms = [
            'resources/views/backEnd/product/create.blade.php',
            'resources/views/backEnd/product/edit.blade.php',
            'resources/views/backEnd/category/create.blade.php',
            'resources/views/backEnd/category/edit.blade.php',
            'resources/views/backEnd/brand/create.blade.php',
            'resources/views/backEnd/brand/edit.blade.php',
            'resources/views/backEnd/campaign/create.blade.php',
            'resources/views/backEnd/campaign/edit.blade.php',
            'resources/views/backEnd/landing-pages/create.blade.php',
            'resources/views/backEnd/landing-pages/edit.blade.php',
            'resources/views/backEnd/homepage/settings.blade.php',
            'resources/views/backEnd/homepage/collections/create.blade.php',
            'resources/views/backEnd/homepage/collections/edit.blade.php',
        ];

        foreach ($forms as $form) {
            $this->assertFileExists(base_path($form));
            $this->assertStringContainsString(
                self::SEO_FORM,
                file_get_contents(base_path($form)),
                $form.' does not include the shared SEO form'
            );
        }

        $partial = file_get_contents(base_path('resources/views/backEnd/layouts/partials/seo-meta-form.blade.php'));

        foreach (['seo_meta[meta_title]', 'seo_meta[meta_description]', 'seo_meta[canonical_url]'] as $field) {
            $this->assertStringContainsString($field, $partial, 'SEO form misses '.$field);
        }
    }

    public function test_product_auto_title_and_description(): void
    {
        $this->setShopName('Test Shop');

        $product = new Product();
        $product->forceFill([
            'name' => 'Winter Jacket',
            'slug' => 'winter-jacket',
            'description' => '<p>Warm <b>jacket</b> for the cold season</p>',
        ]);

        $generated = app(SeoAutoGenerator::class)->forModel($product);

        $this->assertStringContainsString('Winter Jacket', $generated['meta_title']);
        $this->assertStringContainsString('Test Shop', $generated['meta_title']);
        $this->assertStringContainsString('jacket', $generated['meta_description']);
        $this->assertStringNotContainsString('<', $generated['meta_description']);
        $this->assertLessThanOrEqual(MetaText::TITLE_LIMIT, mb_strlen($generated['meta_title']));
        $this->assertLessThanOrEqual(MetaText::DESCRIPTION_LIMIT, mb_strlen($generated['meta_description']));
        $this->assertSame(route('products.show', 'winter-jacket'), $generated['canonical_url']);
        $this->assertStringNotContainsString('?', $generated['canonical_url']);
    }

    public function test_auto_generation_covers_every_page_type(): void
    {
        $this->setShopName('Test Shop');
        $service = app(SeoMetaService::class);

        $templateId = Template::query()->value('id');

        $records = [
            'category' => $this->makeCategory('Category Page', 'category-page', 'Category body text'),
            'brand' => Brand::create(['name' => 'Brand Page', 'name_bn' => 'ব্র্যান্ড', 'slug' => 'brand-page', 'status' => 1]),
            'campaign' => Campaign::create([
                'name' => 'Campaign Page',
                'slug' => 'campaign-page',
                'date' => now()->toDateString(),
                'short_description' => 'Campaign short text',
                'review' => 'ok',
                'description' => 'Campaign long text',
                'image_one' => 'uploads/campaign/x.png',
                'status' => '1',
            ]),
            'landing' => LandingPage::create([
                'title' => 'Landing Page',
                'subtitle' => 'Landing subtitle',
                'description' => 'Landing body text',
                'template_id' => $templateId,
                'slug' => 'landing-page',
            ]),
            'homepage' => GeneralSetting::query()->where('status', 1)->first() ?? GeneralSetting::query()->first(),
            'collection' => HomepageCollection::create(['title' => 'Collection Page', 'status' => 1]),
        ];

        $this->assertNotNull($records['homepage'], 'no settings row exists to carry homepage SEO');

        foreach ($records as $label => $record) {
            $this->assertNotNull($record, $label.' record could not be created');

            $service->persist($record, $this->seoRequest());
            $meta = $record->refresh()->seoMeta;

            $this->assertNotNull($meta, $label.' has no SEO row');
            $this->assertNotSame('', (string) $meta->meta_title, $label.' title is empty');
            $this->assertNotSame('', (string) $meta->meta_description, $label.' description is empty');
            $this->assertNotSame('', (string) $meta->canonical_url, $label.' canonical is empty');
            $this->assertStringNotContainsString('?', (string) $meta->canonical_url, $label.' canonical keeps a query string');
            $this->assertSame('auto', $meta->meta_title_source, $label.' title is not marked auto');
        }
    }

    public function test_auto_values_are_stored_with_auto_source(): void
    {
        $this->setShopName('Test Shop');

        $category = $this->makeCategory('Stored Category', 'stored-category', 'Stored category body');

        app(SeoMetaService::class)->persist($category, $this->seoRequest());

        $meta = $category->refresh()->seoMeta;

        $this->assertNotNull($meta, 'auto values were not persisted');
        $this->assertDatabaseHas('seo_meta_tags', [
            'id' => $meta->id,
            'meta_title_source' => 'auto',
            'meta_description_source' => 'auto',
            'canonical_url_source' => 'auto',
        ]);
        $this->assertNotSame('', (string) $meta->meta_title);
        $this->assertNotSame('', (string) $meta->meta_description);
        $this->assertSame(route('products.category', 'stored-category'), $meta->canonical_url);
    }

    public function test_edit_form_shows_stored_auto_value(): void
    {
        $this->setShopName('Test Shop');

        $category = $this->makeCategory('Shown Category', 'shown-category', 'Shown body');
        app(SeoMetaService::class)->persist($category, $this->seoRequest());

        $meta = $category->refresh()->seoMeta;
        $html = $this->renderSeoForm($category->refresh());

        $this->assertStringContainsString($meta->meta_title, $html, 'edit form does not show the stored title');
        $this->assertStringContainsString($meta->meta_description, $html, 'edit form does not show the stored description');
        $this->assertStringContainsString('Auto-generated from this page content on save', $html, 'no auto mark in the edit form');
    }

    public function test_admin_written_value_survives_auto_save(): void
    {
        $this->setShopName('Test Shop');

        $category = $this->makeCategory('Admin Category', 'admin-category', 'Admin category body');
        $service = app(SeoMetaService::class);

        $admin = [
            'meta_title' => 'Admin Own Title',
            'meta_description' => 'Admin own description',
            'canonical_url' => 'https://shop.test/admin-page?utm_source=fb',
        ];

        $service->persist($category, $this->seoRequest($admin));
        $meta = $category->refresh()->seoMeta;

        $this->assertSame('Admin Own Title', $meta->meta_title);
        $this->assertSame('admin', $meta->meta_title_source);
        $this->assertSame('https://shop.test/admin-page', $meta->canonical_url);

        // The edit form re-posts what it showed; a save must not regenerate.
        $service->persist($category->refresh(), $this->seoRequest($admin));
        $meta = $category->refresh()->seoMeta;

        $this->assertSame('Admin Own Title', $meta->meta_title);
        $this->assertSame('Admin own description', $meta->meta_description);
        $this->assertSame('admin', $meta->meta_title_source);
        $this->assertSame('admin', $meta->meta_description_source);
    }

    public function test_canonical_has_no_query_string(): void
    {
        $this->setShopName('Test Shop');

        // Both public layouts publish the same partial.
        foreach (['resources/views/frontend/layouts/app.blade.php', 'resources/views/frontend/fm/layouts.blade.php'] as $layout) {
            $this->assertStringContainsString(
                'frontend.layouts.partials.seo-meta',
                file_get_contents(base_path($layout)),
                $layout.' does not publish the shared SEO head'
            );
        }

        // The classic layout used to emit a second raw canonical of its own.
        $this->assertSame(
            0,
            substr_count(file_get_contents(base_path('resources/views/frontend/layouts/app.blade.php')), 'rel="canonical"'),
            'app layout still emits its own canonical'
        );

        $resolved = app(SeoResolver::class)->forModel(
            null,
            'Page title',
            'Page description',
            null,
            null,
            'https://shop.test/products/cat-one?utm_source=fb&page=2'
        );

        $this->assertSame('https://shop.test/products/cat-one', $resolved['canonical']);

        $view = app('view');
        $view->startSection('canonical', 'https://shop.test/products/cat-one?utm_source=fb&page=2');
        $html = $view->make('frontend.layouts.partials.seo-meta', ['seoModel' => null])->render();

        $this->assertSame(1, substr_count($html, 'rel="canonical"'), 'document does not carry exactly one canonical');

        preg_match('/rel="canonical" href="([^"]+)"/', $html, $matches);
        $this->assertArrayHasKey(1, $matches, 'canonical link not found');
        $this->assertStringNotContainsString('?', $matches[1], 'canonical keeps a query string');
    }

    public function test_length_limits_cut_on_word_boundary(): void
    {
        $this->setShopName('Test Shop');

        $long = str_repeat('lorem ipsum dolor sit amet ', 20);

        $this->assertWholeWordCut($long, MetaText::limited($long, MetaText::TITLE_LIMIT), MetaText::TITLE_LIMIT);
        $this->assertWholeWordCut($long, MetaText::limited($long, MetaText::DESCRIPTION_LIMIT), MetaText::DESCRIPTION_LIMIT);

        $product = new Product();
        $product->forceFill([
            'name' => 'Long Description Product',
            'slug' => 'long-description-product',
            'description' => $long,
        ]);

        $generated = app(SeoAutoGenerator::class)->forModel($product);
        $this->assertWholeWordCut($long, $generated['meta_description'], MetaText::DESCRIPTION_LIMIT);

        $category = $this->makeCategory('Limit Category', 'limit-category', 'Body text');
        app(SeoMetaService::class)->persist($category, $this->seoRequest(['meta_title' => $long]));
        $meta = $category->refresh()->seoMeta;

        $this->assertLessThanOrEqual(MetaText::TITLE_LIMIT, mb_strlen((string) $meta->meta_title));
        $this->assertWholeWordCut($long, (string) $meta->meta_title, MetaText::TITLE_LIMIT);
        $this->assertSame('admin', $meta->meta_title_source);
    }

    public function test_meta_values_strip_html_and_escape(): void
    {
        $this->setShopName('Test Shop');

        $plain = MetaText::plain('<b>Hello</b> &amp; <i>world</i>');
        $this->assertStringContainsString('Hello', $plain);
        $this->assertStringNotContainsString('<', $plain);
        $this->assertStringContainsString('&', $plain);

        $product = new Product();
        $product->forceFill([
            'name' => '<b>Bold</b> Product',
            'slug' => 'bold-product',
            'description' => '<script>alert(1)</script>Plain description',
        ]);

        $generated = app(SeoAutoGenerator::class)->forModel($product);
        $this->assertStringNotContainsString('<', $generated['meta_title'].$generated['meta_description']);
        $this->assertStringNotContainsString('>', $generated['meta_title'].$generated['meta_description']);

        $category = $this->makeCategory('Escape Category', 'escape-category', 'Body text');
        $category->seoMeta()->create([
            'meta_title' => 'He said "hi"',
            'meta_description' => 'Plain text',
            'canonical_url' => 'https://shop.test/escape-category',
        ]);

        $html = $this->renderSeoForm($category->refresh());

        $this->assertStringContainsString('&quot;hi&quot;', $html, 'the meta value is not HTML-escaped');
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_shop_name_comes_from_settings(): void
    {
        $this->setShopName('Unique Shop Xyz');

        $product = new Product();
        $product->forceFill([
            'name' => 'Blue Shirt',
            'slug' => 'blue-shirt',
            'description' => 'Soft cotton shirt',
        ]);

        $generated = app(SeoAutoGenerator::class)->forModel($product);

        $this->assertStringContainsString('Unique Shop Xyz', $generated['meta_title']);
        $this->assertStringNotContainsString(
            'Z Evo-Commerce',
            file_get_contents(app_path('Services/SeoAutoGenerator.php')),
            'the generator hardcodes a shop name'
        );
    }
}
