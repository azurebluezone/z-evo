<?php

namespace App\Services;

use App\Support\MetaText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Intervention\Image\Facades\Image;

/**
 * One writer for every admin SEO form.
 *
 * Forms post seo_meta[...] plus an optional meta_image file. This service
 * stores the image, keeps the media library row (title/alt/caption/description)
 * in step with the uploaded file name, and passes only real seo_meta_tags
 * columns to HasSeoMeta::updateSeoMeta().
 *
 * Before this existed, Category/Subcategory/Childcategory handed the raw
 * request array to updateSeoMeta(), so the uploaded file was cast to its
 * /tmp/phpXXXX temp path and stored as meta_image - a 404 on every page.
 */
class SeoMetaService
{
    public function __construct(private readonly SeoAutoGenerator $generator) {}

    /**
     * Image attribute inputs owned by this service, never by seo_meta_tags.
     *
     * @var array<string, string>
     */
    public const IMAGE_META_KEYS = [
        'image_title' => 'title',
        'image_alt' => 'alt_text',
        'image_caption' => 'caption',
        'image_description' => 'description',
    ];

    /**
     * Server-side rules for every admin SEO form. The edit screens used to
     * accept any value (a 300-character title, "not a url", a made-up robots
     * directive) because no controller validated these nested fields.
     *
     * @return array<string, string>
     */
    public static function rules(): array
    {
        return [
            'seo_meta' => 'nullable|array',
            // Storage-level guard. The form and the generator cut a long value
            // to the 60/160 SEO limit, so 520 characters of admin text is
            // still accepted and shortened; only a payload too large to be a
            // meta value at all is rejected here.
            'seo_meta.meta_title' => 'nullable|string|max:1000',
            'seo_meta.meta_description' => 'nullable|string|max:5000',
            'seo_meta.meta_keywords' => 'nullable|string|max:255',
            // Rule::in keeps the comma inside each directive; the string form
            // `in:index,follow,...` splits on every comma and rejects them all.
            'seo_meta.robots' => ['nullable', 'string', Rule::in([
                'index,follow',
                'noindex,follow',
                'index,nofollow',
                'noindex,nofollow',
            ])],
            'seo_meta.canonical_url' => 'nullable|url|max:2048',
            'seo_meta.meta_image' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,svg|max:8192',
            'seo_meta.image_title' => 'nullable|string|max:255',
            'seo_meta.image_alt' => 'nullable|string|max:255',
            'seo_meta.image_caption' => 'nullable|string|max:255',
            'seo_meta.image_description' => 'nullable|string|max:2000',
            'seo_meta.og_title' => 'nullable|string|max:255',
            'seo_meta.og_image' => 'nullable|string|max:2048',
            'seo_meta.og_description' => 'nullable|string|max:2000',
            'seo_meta.twitter_title' => 'nullable|string|max:255',
            'seo_meta.twitter_image' => 'nullable|string|max:2048',
            'seo_meta.twitter_description' => 'nullable|string|max:2000',
        ];
    }

    public function validate(Request $request): void
    {
        // Real HTTP requests arrive through ConvertEmptyStringsToNull, but a
        // Request built in a unit test (or posted by a custom client) keeps
        // ''. Normalise here so "leave it blank" is always allowed by the
        // nullable rules instead of failing the url/max checks.
        $seo = (array) $request->input('seo_meta', []);

        if ($seo !== []) {
            $request->merge([
                'seo_meta' => array_map(
                    static fn ($value) => $value === '' ? null : $value,
                    $seo
                ),
            ]);
        }

        $request->validate(self::rules());
    }

    public function persist(Model $model, Request $request): void
    {
        $this->validate($request);

        $payload = (array) $request->input('seo_meta', []);
        $file = $request->file('seo_meta.meta_image');

        if ($file instanceof UploadedFile && $file->isValid()) {
            $payload['meta_image'] = $this->storeImage($file);
        }

        $imageMeta = [];
        $imageMetaPosted = [];

        foreach (self::IMAGE_META_KEYS as $key => $column) {
            // null means "the form did not post this field"; an empty string
            // means the admin cleared it and the stored value should follow.
            $posted = $request->has('seo_meta.'.$key);
            $imageMeta[$column] = $posted
                ? trim((string) $request->input('seo_meta.'.$key, ''))
                : null;
            $imageMetaPosted[$column] = $posted;
            unset($payload[$key]);
        }

        // A file object must never reach an Eloquent update: PHP casts it to
        // the uploaded file's temp path, which is deleted after the request.
        $payload = array_filter(
            $payload,
            static fn ($value) => ! $value instanceof UploadedFile && $value !== null && $value !== ''
        );

        // Empty SEO fields are generated from this page's own content here,
        // at save time, so the value is stored instead of invented per render.
        $payload = $this->generator->apply($model, $payload);

        $model->updateSeoMeta($payload);
        $model->unsetRelation('seoMeta');

        $path = $model->seoMeta?->meta_image;

        if (! $path) {
            return;
        }

        $originalName = $file instanceof UploadedFile ? $file->getClientOriginalName() : null;

        $this->syncLibraryItem((string) $path, $imageMeta, $imageMetaPosted, $originalName);
    }

    /**
     * The media library row that owns this path carries all four attachment
     * values. A posted value wins (including an intentional clear); an
     * untouched field keeps what the row already had, and a freshly uploaded
     * image keeps the metadata derived from the file itself.
     *
     * @param  array<string, string|null>  $imageMeta  posted values, null = not posted
     * @param  array<string, bool>  $posted  which keys the request carried
     */
    private function syncLibraryItem(string $path, array $imageMeta, array $posted, ?string $originalName): void
    {
        $item = MediaStoreService::import($path, 'seo_meta');

        if (! $item) {
            return;
        }

        $fallback = MediaStoreService::titleFromFileName($originalName ?: basename($path));
        $fresh = $originalName !== null;

        $next = [];

        foreach (self::IMAGE_META_KEYS as $column) {
            $wasPosted = $posted[$column] ?? false;
            $value = $imageMeta[$column] ?? null;

            if (! $wasPosted) {
                continue;
            }

            if ($value !== null && $value !== '') {
                $next[$column] = $value;

                continue;
            }

            // A blank field on a fresh upload is not an instruction to erase
            // the metadata derived from the file; on an existing row it is.
            if ($fresh) {
                $next[$column] = $item->{$column} ?: ($column === 'title' ? $fallback : '');
            } else {
                $next[$column] = '';
            }
        }

        if ($next === []) {
            return;
        }

        $item->fill($next)->save();
    }

    /**
     * Store the social image as webp under uploads/seo and return its relative
     * path. SVG and any file GD cannot decode is kept in its original format
     * instead of failing the whole form.
     */
    private function storeImage(UploadedFile $file): string
    {
        $directory = public_path('uploads/seo');
        File::ensureDirectoryExists($directory, 0755, true);

        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $base = $base !== '' ? Str::limit($base, 60, '') : 'seo-image';
        $name = now()->timestamp.'-'.$base.'-'.Str::lower(Str::random(6));

        try {
            $image = Image::make($file->getRealPath());
            $image->encode('webp', 90);
            $image->save($directory.'/'.$name.'.webp');

            return 'uploads/seo/'.$name.'.webp';
        } catch (\Throwable $e) {
            $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
            $file->move($directory, $name.'.'.$extension);

            return 'uploads/seo/'.$name.'.'.$extension;
        }
    }
}
