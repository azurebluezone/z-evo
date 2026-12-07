<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Product create must offer the shared media library for every variant row.
 *
 * The row itself is built by JavaScript, so the page ships a <template> that
 * the row script clones. Without it the only way to set a variant image was a
 * file upload, and the library the rest of the admin already uses was
 * invisible on this screen.
 */
class VariantMediaPickerTest extends TestCase
{
    public function test_product_create_page_offers_variant_media_library(): void
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first()
            ?? User::query()->first();

        $this->assertNotNull($admin, 'No admin user to authenticate as.');

        $response = $this->actingAs($admin)->get(route('products.create'));

        $response->assertOk();
        $response->assertSee('id="variantMediaPickerTemplate"', false);
        $response->assertSee('name="variant_media_ids[]"', false);
        $response->assertSee('data-media-picker', false);
        $response->assertSee('admin-media-picker.js', false);
        $response->assertSee('admin-page-product-create.js', false);

        fwrite(STDOUT, PHP_EOL.'VARIANT_MEDIA_LIBRARY_OK'.PHP_EOL);
    }
}
