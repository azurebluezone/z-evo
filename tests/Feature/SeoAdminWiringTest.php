<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Childcategory;
use App\Models\GeneralSetting;
use App\Models\LandingPage;
use App\Models\Product;
use App\Models\SeoMeta;
use App\Models\Subcategory;
use App\Models\Template;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * End-to-end SEO wiring for the admin forms.
 *
 * Each test drives the real admin store and update endpoints, then reads the
 * database and the public page:
 *
 *   form -> controller -> SeoMetaService -> seo_meta_tags -> <head>
 *
 * The suite uses DatabaseTransactions, so the live shop data is never kept.
 * Temporary uploads created by the real upload code are removed afterwards.
 */
class SeoAdminWiringTest extends TestCase
{
    use DatabaseTransactions;

    private ?array $settingsSnapshot = null;

    private function admin(): User
    {
        $user = User::query()
            ->whereHas('roles', fn ($query) => $query->where('name', 'Admin'))
            ->first();

        $this->assertNotNull($user, 'No Admin user exists, so the admin endpoints cannot be authenticated.');

        return $user;
    }

    private function shopName(): string
    {
        $settings = GeneralSetting::query()->where('status', 1)->first()
            ?? GeneralSetting::query()->first();

        $this->assertNotNull($settings, 'No general settings row exists.');

        return (string) $settings->name;
    }

    /** The payload every admin SEO form posts. */
    private function seoForm(array $overrides = []): array
    {
        return ['seo_meta' => $overrides + [
            'meta_title' => '',
            'meta_description' => '',
            'canonical_url' => '',
        ]];
    }

    private function unique(string $base): string
    {
        return $base.' '.Str::lower(Str::random(8));
    }

    private function assertAutoSeo(Model $record, string $name, string $expectedCanonical, string $label): SeoMeta
    {
        $meta = $record->refresh()->seoMeta;

        $this->assertNotNull($meta, $label.': no seo_meta_tags row was written.');
        $this->assertStringContainsString($name, (string) $meta->meta_title, $label.': the stored title does not name the page.');
        $this->assertStringContainsString($this->shopName(), (string) $meta->meta_title, $label.': the stored title does not carry the settings shop name.');
        $this->assertNotSame('', (string) $meta->meta_description, $label.': the stored description is empty.');
        $this->assertSame('auto', $meta->meta_title_source, $label.': title is not marked auto.');
        $this->assertSame('auto', $meta->meta_description_source, $label.': description is not marked auto.');
        $this->assertSame('auto', $meta->canonical_url_source, $label.': canonical is not marked auto.');
        $this->assertSame($expectedCanonical, $meta->canonical_url, $label.': canonical does not point at the public page.');
        $this->assertStringNotContainsString('?', (string) $meta->canonical_url, $label.': canonical keeps a query string.');

        return $meta;
    }

    /**
     * The edit screen shows the stored auto values, an admin edit is kept and
     * marked, and the public page renders the stored values.
     *
     * @param  (callable(Model): string)|null  $publicUrl
     */
    private function assertEditAndAdminOverride(
        Model $record,
        string $editUrl,
        string $updateUrl,
        array $updatePayload,
        string $label,
        ?callable $publicUrl = null
    ): void {
        $stored = $record->refresh()->seoMeta;

        // 1. The edit form reads the stored generated value, never blank.
        $edit = $this->actingAs($this->admin())->get($editUrl);
        $edit->assertOk();
        $edit->assertSee($stored->meta_title, false);
        $edit->assertSee('Auto-generated from this page content on save', false);

        // 2. An admin value wins, and a query string in the canonical is cut.
        $admin = [
            'meta_title' => 'Admin title '.$label,
            'meta_description' => 'Admin description for '.$label,
            'canonical_url' => 'https://shop.example/'.$label.'?utm_source=fb&page=2',
        ];

        $this->actingAs($this->admin())
            ->post($updateUrl, array_merge($updatePayload, ['seo_meta' => $admin]))
            ->assertRedirect();

        $meta = $record->refresh()->seoMeta;

        $this->assertSame($admin['meta_title'], $meta->meta_title, $label.': the admin title was rewritten.');
        $this->assertSame($admin['meta_description'], $meta->meta_description, $label.': the admin description was rewritten.');
        $this->assertSame('https://shop.example/'.$label, $meta->canonical_url, $label.': the admin canonical keeps a query string.');
        $this->assertSame('admin', $meta->meta_title_source, $label.': the admin title is not marked admin.');
        $this->assertSame('admin', $meta->meta_description_source, $label.': the admin description is not marked admin.');
        $this->assertSame('admin', $meta->canonical_url_source, $label.': the admin canonical is not marked admin.');

        // 3. Re-posting what the edit screen shows must not regenerate it.
        $this->actingAs($this->admin())
            ->post($updateUrl, array_merge($updatePayload, ['seo_meta' => $admin]))
            ->assertRedirect();

        $again = $record->refresh()->seoMeta;

        $this->assertSame($admin['meta_title'], $again->meta_title, $label.': a later save overwrote the admin title.');
        $this->assertSame($admin['meta_description'], $again->meta_description, $label.': a later save overwrote the admin description.');
        $this->assertSame('admin', $again->meta_title_source, $label.': a later save reset the admin source.');

        if ($publicUrl === null) {
            return;
        }

        // 4. The public page emits exactly the stored values and one canonical.
        $url = $publicUrl($record->refresh());
        $page = $this->get($url);
        $page->assertOk();
        $page->assertSee($admin['meta_title'], false);
        $page->assertSee($admin['meta_description'], false);

        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'rel="canonical"'), $label.': the page does not carry exactly one canonical.');
        preg_match('/rel="canonical" href="([^"]+)"/', $html, $matches);
        $this->assertSame('https://shop.example/'.$label, html_entity_decode($matches[1] ?? ''), $label.': the page does not publish the stored canonical.');
    }

    public function test_category_store_and_edit_persist_seo(): void
    {
        $name = $this->unique('Wiring Category');

        $this->actingAs($this->admin())
            ->post(route('categories.store'), array_merge([
                'name' => $name,
                'status' => 1,
                'parent_id' => 0,
            ], $this->seoForm()))
            ->assertRedirect();

        $category = Category::query()->where('name', $name)->firstOrFail();
        $canonical = route('products.category', $category->slug);

        $this->assertAutoSeo($category, $name, $canonical, 'category');

        $this->assertEditAndAdminOverride(
            $category,
            route('categories.edit', $category->id),
            route('categories.update'),
            ['id' => $category->id, 'name' => $category->name, 'status' => 1, 'parent_id' => 0],
            'category',
            fn () => route('products.category', $category->refresh()->slug)
        );
    }

    public function test_subcategory_store_and_edit_persist_seo(): void
    {
        $parent = Category::query()->first();
        $this->assertNotNull($parent, 'No category exists to own a subcategory.');

        $name = $this->unique('Wiring Subcategory');

        $this->actingAs($this->admin())
            ->post(route('subcategories.store'), array_merge([
                'category_id' => $parent->id,
                'subcategoryName' => $name,
                'status' => 1,
            ], $this->seoForm()))
            ->assertRedirect();

        $subcategory = Subcategory::query()->where('subcategoryName', $name)->firstOrFail();
        $canonical = route('subcategory', $subcategory->slug);

        $this->assertAutoSeo($subcategory, $name, $canonical, 'subcategory');

        $this->assertEditAndAdminOverride(
            $subcategory,
            route('subcategories.edit', $subcategory->id),
            route('subcategories.update'),
            ['id' => $subcategory->id, 'category_id' => $parent->id, 'subcategoryName' => $name, 'status' => 1],
            'subcategory',
            fn () => route('subcategory', $subcategory->refresh()->slug)
        );
    }

    public function test_childcategory_store_and_edit_persist_seo(): void
    {
        $parent = Subcategory::query()->first();
        $this->assertNotNull($parent, 'No subcategory exists to own a childcategory.');

        $name = $this->unique('Wiring Childcategory');

        $this->actingAs($this->admin())
            ->post(route('childcategories.store'), array_merge([
                'subcategory_id' => $parent->id,
                'childcategoryName' => $name,
                'status' => 1,
            ], $this->seoForm()))
            ->assertRedirect();

        $child = Childcategory::query()->where('childcategoryName', $name)->firstOrFail();
        // Childcategory pages are served by the argument-resolving listing.
        $canonical = route('products.category', $child->slug);

        $this->assertAutoSeo($child, $name, $canonical, 'childcategory');

        $this->assertEditAndAdminOverride(
            $child,
            route('childcategories.edit', $child->id),
            route('childcategories.update'),
            ['id' => $child->id, 'subcategory_id' => $parent->id, 'childcategoryName' => $name, 'status' => 1],
            'childcategory',
            fn () => route('products.category', $child->refresh()->slug)
        );
    }

    public function test_product_store_and_edit_persist_seo(): void
    {
        $category = Category::query()->first();
        $this->assertNotNull($category, 'No category exists to own a product.');

        $name = $this->unique('Wiring Product');

        $this->actingAs($this->admin())
            ->post(route('products.store'), array_merge([
                'name' => $name,
                'category_id' => $category->id,
                'new_price' => 1200,
                'purchase_price' => 900,
                'stock' => 5,
                'description' => 'A product created to prove the SEO wiring.',
                'status' => 1,
                'image' => UploadedFile::fake()->image('wiring-product.jpg', 600, 600),
            ], $this->seoForm()))
            ->assertRedirect();

        $product = Product::query()->where('name', $name)->firstOrFail();
        $canonical = route('products.show', $product->slug);

        $this->assertAutoSeo($product, $name, $canonical, 'product');

        $this->assertEditAndAdminOverride(
            $product,
            route('products.edit', $product->id),
            route('products.update'),
            [
                'id' => $product->id,
                'name' => $product->name,
                'category_id' => $category->id,
                'new_price' => 1200,
                'purchase_price' => 900,
                'description' => 'A product created to prove the SEO wiring.',
                'status' => 1,
            ],
            'product',
            fn () => route('products.show', $product->refresh()->slug)
        );
    }

    public function test_general_seo_settings_store_and_edit_persist(): void
    {
        $settings = GeneralSetting::query()->where('status', 1)->first()
            ?? GeneralSetting::query()->first();
        $this->assertNotNull($settings, 'No general settings row exists.');

        // The settings form is a single record; its save is an update.
        $this->actingAs($this->admin())
            ->post(route('settings.update'), array_merge([
                'id' => $settings->id,
                'name' => $settings->name,
            ], $this->seoForm()))
            ->assertRedirect();

        $meta = $settings->refresh()->seoMeta;

        $this->assertNotNull($meta, 'general: no seo_meta_tags row was written.');
        $this->assertSame('auto', $meta->meta_title_source, 'general: title is not marked auto.');
        $this->assertNotSame('', (string) $meta->meta_description, 'general: the stored description is empty.');
        $this->assertSame(route('home'), $meta->canonical_url, 'general: canonical is not the home URL.');

        $this->assertEditAndAdminOverride(
            $settings,
            route('settings.edit', $settings->id),
            route('settings.update'),
            ['id' => $settings->id, 'name' => $settings->name],
            'general',
            fn () => route('home')
        );
    }

    public function test_landing_page_store_and_edit_persist_seo(): void
    {
        $template = Template::query()->get()
            ->first(fn (Template $t) => view()->exists('templates.'.$t->view_name));
        $this->assertNotNull($template, 'No landing template points at an existing view.');
        $templateId = $template->id;

        $name = $this->unique('Wiring Landing');

        $this->actingAs($this->admin())
            ->post(route('landing-pages.store'), array_merge([
                'title' => $name,
                'subtitle' => 'Landing subtitle',
                'description' => 'Landing body text for the SEO wiring test.',
                'template_id' => $templateId,
                'status' => 1,
            ], $this->seoForm()))
            ->assertRedirect();

        $landing = LandingPage::query()->where('title', $name)->firstOrFail();
        $canonical = route('landing.show', $landing->slug);

        $this->assertAutoSeo($landing, $name, $canonical, 'landing');

        $this->assertEditAndAdminOverride(
            $landing,
            route('landing-pages.edit', $landing->id),
            route('landing-pages.update', $landing->id),
            [
                'title' => $name,
                'template_id' => $templateId,
                'description' => 'Landing body text for the SEO wiring test.',
                'status' => 1,
            ],
            'landing',
            fn () => route('landing.show', $landing->refresh()->slug)
        );
    }

    public function test_frontend_receives_stored_seo(): void
    {
        $name = $this->unique('Wiring Frontend');

        $this->actingAs($this->admin())
            ->post(route('categories.store'), array_merge([
                'name' => $name,
                'status' => 1,
                'parent_id' => 0,
            ], $this->seoForm([
                'meta_title' => 'Frontend title '.$name,
                'meta_description' => 'Frontend description '.$name,
                'canonical_url' => 'https://shop.example/frontend?utm_source=fb',
            ])))
            ->assertRedirect();

        $category = Category::query()->where('name', $name)->firstOrFail();

        $page = $this->get(route('products.category', $category->slug));
        $page->assertOk();
        $page->assertSee('Frontend title '.$name, false);
        $page->assertSee('Frontend description '.$name, false);

        $html = $page->getContent();
        $this->assertSame(1, substr_count($html, 'rel="canonical"'), 'the category page does not carry exactly one canonical.');
        preg_match('/rel="canonical" href="([^"]+)"/', $html, $matches);
        $this->assertSame('https://shop.example/frontend', html_entity_decode($matches[1] ?? ''), 'the category page does not publish the stored query-free canonical.');

        // Landing and campaign share this layout; it must use the shared head.
        $landingLayout = (string) file_get_contents(base_path('resources/views/layouts/templates.blade.php'));
        $this->assertStringContainsString('frontend.layouts.partials.seo-meta', $landingLayout, 'the landing layout does not publish the shared SEO head.');
        $this->assertStringNotContainsString('<title>', $landingLayout, 'the landing layout still prints its own title.');
        $this->assertStringNotContainsString('rel="canonical"', $landingLayout, 'the landing layout still prints its own canonical.');

        // The homepage must defer to the general SEO record it now renders.
        $home = (string) file_get_contents(base_path('resources/views/frontend/home.blade.php'));
        $this->assertStringNotContainsString("@section('title'", $home, 'the home view hardcodes a title over the general SEO record.');
        $this->assertStringNotContainsString("@section('meta_description'", $home, 'the home view hardcodes a description over the general SEO record.');
    }
}
