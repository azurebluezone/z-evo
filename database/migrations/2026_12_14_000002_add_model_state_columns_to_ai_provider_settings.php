<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table) {
            // Per-model enable state for the models page. An empty/null list
            // means "every fetched model is enabled", so existing rows keep
            // working without a backfill.
            if (! Schema::hasColumn('ai_provider_settings', 'disabled_models')) {
                $table->longText('disabled_models')->nullable()->after('models');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table) {
            if (Schema::hasColumn('ai_provider_settings', 'disabled_models')) {
                $table->dropColumn('disabled_models');
            }
        });
    }
};
