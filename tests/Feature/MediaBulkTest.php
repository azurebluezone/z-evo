<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Media Library bulk delete and the Background Removal media picker.
 *
 * Rows and files carry __qa in their names and are removed in tearDown. There
 * is no SQLite metadata wall in this feature, so the test runs against the
 * project's real connection like the other admin tests.
 */
class MediaBulkTest extends TestCase
{
    private array $mediaIds = [];

    private array $paths = [];

    protected function tearDown(): void
    {
        MediaItem::whereIn('id', $this->mediaIds)->delete();

        foreach ($this->paths as $path) {
            File::delete(public_path($path));
        }

        parent::tearDown();
    }

    private function admin(): User
    {
        $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))->first()
            ?? User::query()->first();

        $this->assertNotNull($admin, 'No admin user, so this test cannot authenticate.');

        return $admin;
    }

    private function mediaItem(string $fileName, string $path): MediaItem
    {
        File::ensureDirectoryExists(public_path(dirname($path)));
        File::put(public_path($path), '__qa-bulk-fixture');

        $item = MediaItem::create([
            'path' => $path,
            'original_name' => $fileName,
            'mime' => 'image/png',
            'size' => 18,
            'width' => 20,
            'height' => 20,
            'hash' => str_repeat('b', 64),
            'watermarked' => false,
        ]);

        $this->mediaIds[] = $item->id;
        $this->paths[] = $path;

        return $item;
    }

    public function test_bulk_delete_route_is_registered(): void
    {
        $this->assertTrue(
            Route::has('admin.media.bulk-delete'),
            'The bulk delete route name must be admin.media.bulk-delete.'
        );
    }

    public function test_bulk_delete_removes_only_the_selected_rows(): void
    {
        $this->actingAs($this->admin());

        $keep = $this->mediaItem('__qa-bulk-keep.png', 'uploads/media/__qa/bulk-keep.png');
        $dropOne = $this->mediaItem('__qa-bulk-drop-1.png', 'uploads/media/__qa/bulk-drop-1.png');
        $dropTwo = $this->mediaItem('__qa-bulk-drop-2.png', 'uploads/media/__qa/bulk-drop-2.png');

        $this->post(route('admin.media.bulk-delete'), [
            'ids' => [$dropOne->id, $dropTwo->id],
        ])->assertRedirect();

        $this->assertDatabaseMissing('media_items', ['id' => $dropOne->id]);
        $this->assertDatabaseMissing('media_items', ['id' => $dropTwo->id]);
        $this->assertDatabaseHas('media_items', ['id' => $keep->id]);

        $this->assertFileDoesNotExist(public_path($dropOne->path));
        $this->assertFileDoesNotExist(public_path($dropTwo->path));
        $this->assertFileExists(public_path($keep->path));
    }

    public function test_background_removal_page_shows_the_media_picker_and_watermark(): void
    {
        $this->actingAs($this->admin());

        $response = $this->get(route('admin.background-removal.index'));

        $response->assertOk();
        $response->assertSee('data-media-library', false);
        $response->assertSee('name="watermark"', false);
        $response->assertSee('Remove background');
    }
}
