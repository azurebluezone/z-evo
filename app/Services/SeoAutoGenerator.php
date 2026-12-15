<?php

namespace App\Services;

use App\Models\GeneralSetting;
use App\Support\MetaText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Builds the SEO values a page would get when the admin leaves a field blank.
 *
 * The result is written to seo_meta_tags at save time (see SeoMetaService),
 * not re-invented on every render. The shop name always comes from
 * general_settings; nothing here hardcodes a store name.
 */
class SeoAutoGenerator
{
    /** Text columns that can name a page, in the order the shop fills them. */
    private const NAME_COLUMNS = ['name', 'title', 'subcategoryName', 'childcategoryName'];

    /** Text columns that can describe a page, in the order the shop fills them. */
    private const BODY_COLUMNS = [
        'description',
        'short_description',
        'subtitle',
        'content',
        'meta_description',
        'meta_decription',
    ];

    /**
     * @return array{meta_title: string, meta_description: string, meta_keywords: string, canonical_url: string}
     */
    public function forModel(Model $model): array
    {
        $shopName = $this->shopName();
        $name = $this->firstText($model, self::NAME_COLUMNS);
        $body = $this->firstText($model, self::BODY_COLUMNS);
        $context = $this->contextFor($model);

        $title = $this->titleFor($name, $context, $shopName);
        $description = $this->descriptionFor($name, $body, $context, $shopName, $title);

        return [
            'meta_title' => $title,
            'meta_description' => $description,
            'meta_keywords' => $this->keywordsFor($model, $name, $body, $context),
            'canonical_url' => $this->canonicalFor($model),
        ];
    }

    /**
     * The page's parent context (category, subcategory, childcategory, brand).
     *
     * A product named "85" has a useless title on its own. The category and
     * brand give the title and description something a shopper can recognise,
     * without repeating a context that is already in the name.
     */
    private function contextFor(Model $model): string
    {
        $names = [];

        foreach (['category', 'subcategory', 'childcategory', 'brand'] as $relation) {
            if (! method_exists($model, $relation)) {
                continue;
            }

            $related = $model->getRelationValue($relation);

            if ($related === null) {
                continue;
            }

            foreach (['name', 'subcategoryName', 'childcategoryName'] as $column) {
                $value = MetaText::plain($related->getAttribute($column) ?? '');

                if ($value !== '') {
                    $names[] = $value;
                    break;
                }
            }
        }

        $tags = $model->getAttribute('tags');

        if (is_array($tags)) {
            foreach ($tags as $tag) {
                $tag = MetaText::plain($tag);

                if ($tag !== '') {
                    $names[] = $tag;
                }
            }
        } elseif (is_string($tags)) {
            $tags = MetaText::plain($tags);

            if ($tags !== '') {
                $names[] = $tags;
            }
        }

        return implode(' ', array_values(array_unique($names)));
    }

    private function titleFor(string $name, string $context, string $shopName): string
    {
        $title = $name;

        // "85 - Shop" is technically the page name plus the shop, but it tells
        // a searcher nothing. Add the category/brand when the name is too thin
        // to stand on its own (a number, an abbreviation, a very short label).
        $thin = $name !== '' && (
            mb_strlen($name) <= 3
            || ctype_digit($name)
            || mb_strlen($name) < 20
        );

        if ($thin && $context !== ''
            && ! str_contains(mb_strtolower($name), mb_strtolower($context))) {
            $title = $name.' - '.$context;
        }

        if ($title !== '' && $shopName !== ''
            && ! str_contains(mb_strtolower($title), mb_strtolower($shopName))) {
            $title .= ' - '.$shopName;
        }

        return MetaText::limited($title, MetaText::TITLE_LIMIT);
    }

    private function descriptionFor(string $name, string $body, string $context, string $shopName, string $title): string
    {
        if ($body !== '') {
            return MetaText::limited($body, MetaText::DESCRIPTION_LIMIT);
        }

        $description = $name;

        if ($context !== ''
            && ! str_contains(mb_strtolower($description), mb_strtolower($context))) {
            $description .= ' - '.$context;
        }

        if ($shopName !== ''
            && ! str_contains(mb_strtolower($description), mb_strtolower($shopName))) {
            $description .= ' at '.$shopName;
        }

        $description = trim($description, " \t\n\r\0\x0B-");

        if ($description === '') {
            $description = $title;
        }

        return MetaText::limited($description, MetaText::DESCRIPTION_LIMIT);
    }

    /**
     * Comma-separated search terms a shopper would type, taken from the page
     * name, its parent context and body. No shop name, no stop words.
     */
    private function keywordsFor(Model $model, string $name, string $body, string $context): string
    {
        $texts = [$name, $context, $body];
        $tags = $model->getAttribute('tags');

        if (is_array($tags)) {
            $tags = implode(' ', array_filter($tags, 'is_string'));
        }

        if (is_string($tags) && trim($tags) !== '') {
            $texts[] = $tags;
        }

        $stopWords = [
            'a', 'an', 'and', 'are', 'as', 'at', 'be', 'best', 'but', 'buy', 'by',
            'can', 'for', 'from', 'has', 'have', 'he', 'her', 'his', 'how', 'in',
            'into', 'is', 'it', 'its', 'just', 'more', 'new', 'not', 'of', 'on',
            'only', 'or', 'other', 'our', 'over', 'page', 'per', 'product',
            'products', 'she', 'shop', 'some', 'such', 'than', 'that', 'the',
            'their', 'then', 'there', 'these', 'they', 'this', 'those', 'to',
            'use', 'using', 'very', 'via', 'was', 'we', 'were', 'what', 'when',
            'where', 'which', 'who', 'why', 'will', 'with', 'you', 'your',
            'একটি', 'একটা', 'এবং', 'এর', 'এই', 'করে', 'করা', 'কিন্তু', 'জন্য',
            'তার', 'তারা', 'থেকে', 'দিয়ে', 'নতুন', 'নেই', 'পণ্য', 'পেজ', 'বলেন',
            'ভালো', 'মধ্যে', 'সাথে', 'সেরা', 'হয়', 'হবে', 'আছে', 'ছিল', 'আমরা',
            'আপনি', 'আপনার', 'কিনুন', 'অর্ডার', 'হিসাবে',
        ];

        $keywords = [];

        foreach ($texts as $text) {
            $text = MetaText::plain($text);

            foreach (preg_split('/[^\p{L}\p{N}]+/u', $text) ?: [] as $word) {
                $word = trim($word);

                if ($word === '' || mb_strlen($word) < 2) {
                    continue;
                }

                if (ctype_digit($word) && mb_strlen($word) < 3) {
                    continue;
                }

                $lower = mb_strtolower($word);

                if (in_array($lower, $stopWords, true) || isset($keywords[$lower])) {
                    continue;
                }

                $keywords[$lower] = $word;

                if (count($keywords) >= 12) {
                    break 2;
                }
            }
        }

        if ($keywords === []) {
            return MetaText::limited(MetaText::plain($name), 255);
        }

        return MetaText::limited(implode(', ', array_values($keywords)), 255);
    }

    /**
     * Admin-entered keywords keep their wording but lose duplicate entries
     * and accidental line breaks.
     */
    private function normaliseKeywords(string $value): string
    {
        $keywords = [];

        foreach (preg_split('/[,\n]+/', $value) ?: [] as $keyword) {
            $keyword = trim(preg_replace('/\s+/u', ' ', $keyword) ?? $keyword);

            if ($keyword === '') {
                continue;
            }

            $lower = mb_strtolower($keyword);

            if (! isset($keywords[$lower])) {
                $keywords[$lower] = $keyword;
            }
        }

        return MetaText::limited(implode(', ', array_values($keywords)), 255);
    }

    /**
     * Fill in the SEO fields the admin left blank and mark each one's
     * origin. An untouched `auto` value is refreshed from the page's current
     * content; anything the admin wrote is kept as-is and marked `admin`.
     *
     * @param  array<string, mixed>  $payload  the posted seo_meta fields
     * @return array<string, mixed>
     */
    public function apply(Model $model, array $payload): array
    {
        $generated = $this->forModel($model);
        $existing = $model->seoMeta;

        $fields = [
            'meta_title' => ['meta_title_source', MetaText::TITLE_LIMIT],
            'meta_description' => ['meta_description_source', MetaText::DESCRIPTION_LIMIT],
            'canonical_url' => ['canonical_url_source', 0],
        ];

        foreach ($fields as $key => [$sourceKey, $limit]) {
            $posted = trim((string) ($payload[$key] ?? ''));
            $current = $existing ? trim((string) ($existing->{$key} ?? '')) : '';
            $currentSource = $existing?->{$sourceKey};
            $auto = (string) ($generated[$key] ?? '');

            if ($posted === '') {
                if ($auto !== '') {
                    $payload[$key] = $auto;
                    $payload[$sourceKey] = 'auto';
                } else {
                    unset($payload[$key], $payload[$sourceKey]);
                }

                continue;
            }

            // The form shows the stored auto text; seeing it posted back
            // unchanged means the admin did not touch it, so it refreshes.
            if ($currentSource === 'auto' && $current !== '' && $posted === $current && $auto !== '') {
                $payload[$key] = $auto;
                $payload[$sourceKey] = 'auto';

                continue;
            }

            $payload[$key] = $key === 'canonical_url'
                ? MetaText::canonical($posted)
                : MetaText::limited($posted, $limit);
            $payload[$sourceKey] = 'admin';
        }

        $postedKeywords = trim((string) ($payload['meta_keywords'] ?? ''));
        $autoKeywords = (string) ($generated['meta_keywords'] ?? '');

        if ($postedKeywords === '') {
            if ($autoKeywords !== '') {
                $payload['meta_keywords'] = $autoKeywords;
            }
        } else {
            $payload['meta_keywords'] = $this->normaliseKeywords($postedKeywords);
        }

        return $payload;
    }

    /**
     * The store name as the admin typed it in settings. Falls back to the
     * application name only when no settings row exists at all.
     */
    public function shopName(): string
    {
        $settings = GeneralSetting::query()->where('status', 1)->first()
            ?? GeneralSetting::query()->first();

        $name = MetaText::plain($settings?->name ?? '');

        return $name !== '' ? $name : MetaText::plain(config('app.name'));
    }

    /**
     * Public URL of the record, query-free. Records without a public route of
     * their own (a homepage collection renders inside the home page) resolve
     * to the page they are published on.
     */
    private function canonicalFor(Model $model): string
    {
        $slug = MetaText::plain($model->getAttribute('slug') ?? '');
        $class = class_basename($model);

        $route = match ($class) {
            'Product' => $slug !== '' ? ['products.show', $slug] : null,
            'Category' => $slug !== '' ? ['products.category', $slug] : null,
            'Subcategory' => $slug !== '' ? ['subcategory', $slug] : null,
            'Childcategory' => $slug !== '' ? ['products.category', $slug] : null,
            'Brand' => $slug !== '' ? ['products.brand', $slug] : null,
            'Campaign' => $slug !== '' ? ['campaign', $slug] : null,
            'LandingPage' => $slug !== '' ? ['landing.show', $slug] : null,
            'GeneralSetting' => ['home', null],
            'HomepageCollection' => ['home', null],
            default => null,
        };

        if ($route === null || ! Route::has($route[0])) {
            return '';
        }

        $url = $route[1] === null ? route($route[0]) : route($route[0], $route[1]);

        return MetaText::canonical($url);
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function firstText(Model $model, array $columns): string
    {
        foreach ($columns as $column) {
            $value = MetaText::plain($model->getAttribute($column));

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }
}
