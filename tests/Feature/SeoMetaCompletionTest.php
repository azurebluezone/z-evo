<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MediaItem;
use App\Models\Subcategory;
use App\Models\User;
use App\Support\MetaText;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The five SEO Meta Tags complaints, each proved through the real admin
 * endpoint instead of a service call in isolation:
 *
 *   1. blank keywords are generated and stored on save
 *   2. an edit with invalid SEO values is rejected with field messages
 *   3. image title/alt/caption/description survive a save without a new file
 *   4. auto title/description use the page content, not just the shop name
 *   5. the media library search matches attachment keywords
 *
 * Rows roll back through DatabaseTransactions. The one SEO image written by
 * the third test is deleted in tearDown because the file system is not part
 * of the transaction.
 */
class SeoMetaCompletionTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> absolute paths written by this test */
    private array $writtenFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->writtenFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->writtenFiles = [];

        parent::tearDown();
    }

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
        $settings = \App\Models\GeneralSetting::query()->where('status', 1)->first()
            ?? \App\Models\GeneralSetting::query()->first();

        $this->assertNotNull($settings, 'No general settings row exists.');

        return (string) $settings->name;
    }

    private function makeCategory(string $name): Category
    {
        return Category::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'status' => 1,
            'parent_id' => 0,
            'image' => 'uploads/category/default.png',
        ]);
    }

    private function seoForm(array $overrides = []): array
    {
        return ['seo_meta' => $overrides + [
            'meta_title' => '',
            'meta_description' => '',
            'meta_keywords' => '',
            'canonical_url' => '',
        ]];
    }

    public function test_keywords_are_generated_when_blank_on_save(): void
    {
        $name = 'Keyword Category '.Str::lower(Str::random(6));

        $this->actingAs($this->admin())
            ->post(route('categories.store'), array_merge([
                'name' => $name,
                'status' => 1,
                'parent_id' => 0,
                'meta_decription' => 'Handmade leather wallet with brass fittings',
            ], $this->seoForm([
                'robots' => 'noindex,follow',
            ])))
            ->assertRedirect();

        $category = Category::query()->where('name', $name)->firstOrFail();
        $meta = $category->seoMeta;

        $this->assertNotNull($meta, 'No SEO row was written.');
        $this->assertNotSame('', (string) $meta->meta_keywords, 'Blank keywords were not generated on save.');
        $this->assertStringContainsString('leather', mb_strtolower((string) $meta->meta_keywords));
        $this->assertStringContainsString('wallet', mb_strtolower((string) $meta->meta_keywords));
        $this->assertSame('noindex,follow', $meta->robots, 'The posted robots value was not kept.');
        $this->assertSame(route('products.category', $category->slug), $meta->canonical_url, 'The canonical URL was not generated.');
    }

    public function test_seo_fields_are_validated_on_update(): void
    {
        $category = $this->makeCategory('Validated Category');
        $category->updateSeoMeta([
            'meta_title' => 'Original stored title',
            'meta_description' => 'Original stored description',
            'canonical_url' => 'https://shop.example/original',
            'robots' => 'index,follow',
        ]);

        $response = $this->actingAs($this->admin())
            ->post(route('categories.update'), array_merge([
                'id' => $category->id,
                'name' => $category->name,
                'status' => 1,
                'parent_id' => 0,
            ], ['seo_meta' => [
                'meta_title' => str_repeat('x', 1500),
                'meta_description' => str_repeat('y', 6000),
                'meta_keywords' => str_repeat('k', 300),
                'canonical_url' => 'not a url',
                'robots' => 'sideways',
            ]]));

        $response->assertRedirect();
        $response->assertSessionHasErrors([
            'seo_meta.meta_title',
            'seo_meta.meta_description',
            'seo_meta.meta_keywords',
            'seo_meta.canonical_url',
            'seo_meta.robots',
        ]);

        $meta = $category->refresh()->seoMeta;
        $this->assertSame('Original stored title', $meta->meta_title, 'An invalid edit overwrote the stored title.');
        $this->assertSame('https://shop.example/original', $meta->canonical_url, 'An invalid edit overwrote the stored canonical.');
        $this->assertSame('index,follow', $meta->robots, 'An invalid edit overwrote the stored robots value.');

        // The message must reach the field: the form posts seo_meta[...] while
        // Laravel flashes seo_meta.*, so the components normalise the key.
        $this->get(route('categories.edit', $category->id))
            ->assertOk()
            ->assertSee('must be a valid URL', false)
            ->assertSee('is-invalid', false);
    }

    public function test_image_attributes_persist_when_editing_without_new_upload(): void
    {
        $category = $this->makeCategory('Image Attributes Category');

        $base = [
            'id' => $category->id,
            'name' => $category->name,
            'status' => 1,
            'parent_id' => 0,
        ];

        // First save: a real SEO image upload with its attachment values.
        $this->actingAs($this->admin())
            ->post(route('categories.update'), array_merge($base, ['seo_meta' => [
                'meta_title' => 'Image attributes title',
                'meta_image' => UploadedFile::fake()->image('seo-cover.png', 800, 600),
                'image_title' => 'First title',
                'image_alt' => 'First alt text',
                'image_caption' => 'First caption',
                'image_description' => 'First description',
            ]]))
            ->assertRedirect();

        $meta = $category->refresh()->seoMeta;
        $this->assertNotNull($meta?->meta_image, 'The uploaded SEO image path was not stored.');

        $path = (string) $meta->meta_image;
        $absolute = public_path($path);
        $this->writtenFiles[] = $absolute;
        $this->assertFileExists($absolute);

        $item = MediaItem::query()->where('path', $path)->first();
        $this->assertNotNull($item, 'The uploaded SEO image has no media_items row.');
        $this->assertSame('First alt text', $item->alt_text);

        // Second save: no file, only the attachment values changed. This is
        // the "second time I uploaded / edited and nothing was stored" path.
        $this->actingAs($this->admin())
            ->post(route('categories.update'), array_merge($base, ['seo_meta' => [
                'meta_image' => null,
                'image_title' => 'Second title',
                'image_alt' => 'Second alt text',
                'image_caption' => 'Second caption',
                'image_description' => 'Second description',
            ]]))
            ->assertRedirect();

        $item->refresh();

        $this->assertSame('Second title', $item->title);
        $this->assertSame('Second alt text', $item->alt_text);
        $this->assertSame('Second caption', $item->caption);
        $this->assertSame('Second description', $item->description);
        $this->assertSame($path, (string) $category->refresh()->seoMeta->meta_image, 'The stored image path changed without a new upload.');
    }

    public function test_title_and_description_use_page_content_not_just_the_site_name(): void
    {
        $shopName = $this->shopName();
        $categoryName = 'Gadgets '.Str::lower(Str::random(6));

        $parent = $this->makeCategory($categoryName);

        $this->actingAs($this->admin())
            ->post(route('subcategories.store'), array_merge([
                'category_id' => $parent->id,
                'subcategoryName' => '85',
                'status' => 1,
                'meta_decription' => 'Portable battery pack with a built-in torch',
            ], $this->seoForm()))
            ->assertRedirect();

        $subcategory = Subcategory::query()->where('subcategoryName', '85')
            ->where('category_id', $parent->id)
            ->firstOrFail();

        $meta = $subcategory->seoMeta;

        $this->assertNotNull($meta, 'No SEO row was written for the subcategory.');
        $this->assertNotSame('85 - '.$shopName, (string) $meta->meta_title, 'The title is still a bare page name plus shop name.');
        $this->assertStringContainsString($categoryName, (string) $meta->meta_title, 'The title ignores the parent category.');
        $this->assertStringContainsString($shopName, (string) $meta->meta_title, 'The title ignores the shop name.');
        $this->assertLessThanOrEqual(MetaText::TITLE_LIMIT, mb_strlen((string) $meta->meta_title));
        $this->assertStringContainsString('battery', mb_strtolower((string) $meta->meta_description), 'The description ignores the page body.');
        $this->assertLessThanOrEqual(MetaText::DESCRIPTION_LIMIT, mb_strlen((string) $meta->meta_description));
    }

    public function test_media_library_search_filters_by_keyword(): void
    {
        $altKeyword = 'brasshinge'.Str::lower(Str::random(6));
        $captionKeyword = 'walnutgrain'.Str::lower(Str::random(6));

        $target = MediaItem::create([
            'path' => 'uploads/media/__qa/'.Str::lower(Str::random(8)).'.png',
            'original_name' => 'neutral-name.png',
            'title' => 'Neutral title',
            'alt_text' => 'Door with a '.$altKeyword,
            'caption' => 'Neutral caption',
            'description' => 'Neutral description',
            'mime' => 'image/png',
            'size' => 1024,
        ]);

        $other = MediaItem::create([
            'path' => 'uploads/media/__qa/'.Str::lower(Str::random(8)).'.png',
            'original_name' => 'second-image.png',
            'title' => 'Second title',
            'alt_text' => 'Plain alt text',
            'caption' => 'Surface with '.$captionKeyword,
            'description' => 'Plain description',
            'mime' => 'image/png',
            'size' => 2048,
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.media.index', ['q' => $altKeyword]))
            ->assertOk()
            ->assertSee($target->original_name, false)
            ->assertDontSee($other->original_name, false);

        $this->actingAs($this->admin())
            ->get(route('admin.media.index', ['q' => $captionKeyword]))
            ->assertOk()
            ->assertSee($other->original_name, false)
            ->assertDontSee($target->original_name, false);
    }
}
