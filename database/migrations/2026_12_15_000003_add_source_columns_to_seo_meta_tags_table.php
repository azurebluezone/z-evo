<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks where each SEO value came from.
     *
     * `auto`  - generated from the page's own content at save time
     * `admin` - typed or changed by the admin
     *
     * The mark is what lets a later save keep an admin's wording instead of
     * regenerating over it, and what the edit form shows as a small hint.
     */
    public function up(): void
    {
        Schema::table('seo_meta_tags', function (Blueprint $table) {
            $table->string('meta_title_source', 10)->nullable()->after('meta_title');
            $table->string('meta_description_source', 10)->nullable()->after('meta_description');
            $table->string('canonical_url_source', 10)->nullable()->after('canonical_url');
        });
    }

    public function down(): void
    {
        Schema::table('seo_meta_tags', function (Blueprint $table) {
            $table->dropColumn([
                'meta_title_source',
                'meta_description_source',
                'canonical_url_source',
            ]);
        });
    }
};
