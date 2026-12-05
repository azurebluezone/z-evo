<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the on/off switch for the storefront consent UI.
 *
 * The warning copy lives in the admin Blade, not here: this column only stores
 * whether cookie consent is active. When it is false the public cookie page
 * hides the consent controls and the retention statement, because analytics
 * and marketing storage do not run at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cookie_pages', function (Blueprint $table) {
            $table->boolean('consent_enabled')->default(true)->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('cookie_pages', function (Blueprint $table) {
            $table->dropColumn('consent_enabled');
        });
    }
};
