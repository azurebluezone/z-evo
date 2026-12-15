<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BackgroundRemovalSetting;
use App\Models\MediaItem;
use App\Models\WatermarkSetting;
use App\Services\BackgroundRemovalService;
use App\Services\MediaStoreService;
use App\Services\WatermarkService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Toastr;

/**
 * Background removal: one upload screen and an in-place apply on an existing
 * library image.
 *
 * The upload screen is deliberately small: pick an image, see the spinner
 * while it is processed, and the last 12 cleaned results at the bottom. Every
 * upload is stored in the library, which is the only full history. The
 * quality rule, original backup and automatic fallback stay in code/config,
 * not on the page.
 */
class BackgroundRemovalController extends Controller
{
    private const PREVIEW_ROOT = 'uploads/background-removal/previews';

    public function __construct(
        private BackgroundRemovalService $remover,
        private MediaStoreService $store,
        private WatermarkService $watermark
    ) {}

    public function index(Request $request)
    {
        $settings = BackgroundRemovalSetting::current();

        // Only a small strip of recent results: the library owns the history.
        $recent = MediaItem::query()
            ->where('bg_removed', true)
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        return view('backEnd.background-removal.index', [
            'settings' => $settings,
            'gdReady' => extension_loaded('gd'),
            'recent' => $recent,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'enabled' => 'nullable|boolean',
        ]);

        $settings = BackgroundRemovalSetting::current();
        $settings->enabled = $request->boolean('enabled');
        $settings->save();

        Toastr::success('Background removal settings saved', 'Success');

        return redirect()->route('admin.removal-settings.index');
    }

    /** Upload one image, run the best route and show the pair. Nothing is stored. */
    public function test(Request $request)
    {
        $request->validate([
            'image' => 'required|file|mimes:jpeg,png,jpg,webp|max:8192',
        ]);

        $settings = BackgroundRemovalSetting::current();
        $file = $request->file('image');
        $folder = self::PREVIEW_ROOT.'/'.now()->format('Y/m');
        File::ensureDirectoryExists(public_path($folder), 0755, true);

        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'image';
        $source = $folder.'/'.$name.'-source-'.Str::lower(Str::random(8)).'.'.$file->getClientOriginalExtension();
        $target = $folder.'/'.$name.'-result-'.Str::lower(Str::random(8)).'.png';

        $file->move(public_path($folder), basename($source));

        $result = $settings->isActive()
            ? $this->remover->process(public_path($source), public_path($target), $settings)
            : null;

        $payload = [
            'ok' => $result !== null,
            'percent' => $result['percent'] ?? null,
            'route' => $result['route'] ?? null,
            'threshold' => $settings->php_threshold,
            'before_url' => asset($source),
            'after_url' => $result !== null ? asset($target) : asset($source),
            'message' => $result !== null
                ? 'Background removed by the '.$result['route'].' route.'
                : 'No route produced a clean enough result, so the authentic original is kept.',
        ];

        if ($request->expectsJson()) {
            return response()->json($payload);
        }

        return redirect()->route('admin.background-removal.index')->with('bgremove_preview', $payload);
    }

    /** Upload one image or pick a library image, remove its background and store it. */
    public function import(Request $request)
    {
        $request->validate([
            'image' => 'nullable|file|mimes:jpeg,png,jpg,webp|max:8192',
            'media_id' => 'nullable|integer|exists:media_items,id',
            'watermark' => 'nullable|boolean',
        ]);

        $settings = BackgroundRemovalSetting::current();

        if (! $settings->isActive()) {
            Toastr::warning('Background removal is switched off.', 'Service off');

            return redirect()->route('admin.background-removal.index');
        }

        if ($request->hasFile('image')) {
            $item = $this->store->store($request->file('image'), [
                'remove_bg' => true,
                'watermark' => $request->boolean('watermark'),
            ]);

            if ($item->bg_removed) {
                Toastr::success('Image stored in the library with the background removed.', 'Stored');
            } else {
                Toastr::success('Image stored in the library.', 'Stored');
            }

            return redirect()->route('admin.background-removal.index');
        }

        $media = MediaItem::query()->find((int) $request->input('media_id', 0));

        if ($media === null) {
            Toastr::warning('Pick an image from the Media Library or upload a new one.', 'No image');

            return redirect()->route('admin.background-removal.index');
        }

        if (! is_file(public_path($media->path))) {
            Toastr::warning('The selected image is missing on disk.', 'Missing file');

            return redirect()->route('admin.background-removal.index');
        }

        $result = $this->removeFromMedia($settings, $media);

        if ($result === null) {
            Toastr::warning('Every route was too weak, so the authentic original was kept.', 'Original kept');

            return redirect()->route('admin.background-removal.index');
        }

        if ($request->boolean('watermark')) {
            $this->stampWatermark($media);
        }

        Toastr::success('Background removed and stored in the library.', 'Stored');

        return redirect()->route('admin.background-removal.index');
    }

    /** Remove the background of an existing library image, in place. */
    public function apply(Request $request, MediaItem $media)
    {
        $settings = BackgroundRemovalSetting::current();

        if (! $settings->isActive()) {
            return $this->applyResponse($request, false, 'Background removal is switched off.');
        }

        if (! is_file(public_path($media->path))) {
            return $this->applyResponse($request, false, 'The stored file is missing on disk.');
        }

        $result = $this->removeFromMedia($settings, $media);

        if ($result === null) {
            return $this->applyResponse($request, false, 'Every route was too weak, so the authentic original was kept.');
        }

        return $this->applyResponse($request, true, 'Background removed and stored; original kept.');
    }

    /**
     * Run the removal chain on a stored image and replace its file.
     * Returns the route result, or null when every route was too weak.
     *
     * @return array{percent:int|float,route:string}|null
     */
    private function removeFromMedia(BackgroundRemovalSetting $settings, MediaItem $media): ?array
    {
        $sourceAbsolute = public_path($media->path);

        $folder = MediaStoreService::UPLOAD_ROOT.'/'.now()->format('Y/m');
        $targetRelative = $folder.'/'.(Str::slug(pathinfo($media->path, PATHINFO_FILENAME)) ?: 'image')
            .'-bg-'.Str::lower(Str::random(8)).'.png';
        File::ensureDirectoryExists(public_path($folder), 0755, true);

        $result = $this->remover->process($sourceAbsolute, public_path($targetRelative), $settings);

        if ($result === null) {
            // The chain ran and every route failed: keep the authentic file
            // and mark the media row failed instead of claiming success.
            $media->forceFill(['bg_route' => 'failed'])->save();

            return null;
        }

        $originalPath = $media->original_path;

        if ($settings->keep_original) {
            $backupRelative = 'uploads/originals/'.now()->format('Y/m').'/'.basename($media->path);
            File::ensureDirectoryExists(dirname(public_path($backupRelative)), 0755, true);

            if (File::copy($sourceAbsolute, public_path($backupRelative))) {
                $originalPath = $backupRelative;
            }
        }

        $info = @getimagesize(public_path($targetRelative));

        $oldPath = $media->path;

        $media->fill([
            'path' => $targetRelative,
            'mime' => 'image/png',
            'size' => @filesize(public_path($targetRelative)) ?: 0,
            'width' => $info ? (int) $info[0] : null,
            'height' => $info ? (int) $info[1] : null,
            'hash' => @hash_file('sha256', public_path($targetRelative)) ?: null,
            'original_path' => $originalPath,
            'bg_removed' => true,
            'bg_removed_percent' => $result['percent'],
            'bg_route' => $result['route'],
        ])->save();

        if ($oldPath !== $targetRelative) {
            File::delete(public_path($oldPath));
        }

        return $result;
    }

    /** Stamp the saved watermark onto a media row that was just cleaned. */
    private function stampWatermark(MediaItem $media): void
    {
        $settings = WatermarkSetting::current();

        if (! $settings->isEnabled() || ! $settings->coversExtension(pathinfo($media->path, PATHINFO_EXTENSION))) {
            return;
        }

        $backup = $this->watermark->apply(public_path($media->path), $settings);

        if ($backup === null) {
            return;
        }

        $media->forceFill([
            'watermarked' => true,
            'size' => @filesize(public_path($media->path)) ?: $media->size,
            'hash' => @hash_file('sha256', public_path($media->path)) ?: $media->hash,
            'original_path' => $media->original_path ?: ($backup !== '' ? $backup : null),
        ])->save();
    }

    private function applyResponse(Request $request, bool $ok, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => $ok, 'message' => $message], $ok ? 200 : 422);
        }

        $ok ? Toastr::success($message, 'Background removal') : Toastr::warning($message, 'Original kept');

        return redirect()->back();
    }
}
