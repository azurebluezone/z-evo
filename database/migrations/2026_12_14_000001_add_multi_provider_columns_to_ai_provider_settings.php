<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_provider_settings', 'name')) {
                $table->string('name', 64)->nullable()->after('id');
            }

            if (! Schema::hasColumn('ai_provider_settings', 'is_default')) {
                $table->boolean('is_default')->default(false)->index()->after('is_active');
            }

            if (! Schema::hasColumn('ai_provider_settings', 'models')) {
                $table->longText('models')->nullable()->after('last_test_message');
            }

            if (! Schema::hasColumn('ai_provider_settings', 'models_fetched_at')) {
                $table->timestamp('models_fetched_at')->nullable()->after('models');
            }

            if (! Schema::hasColumn('ai_provider_settings', 'supports_streaming')) {
                $table->boolean('supports_streaming')->nullable()->after('models_fetched_at');
            }

            if (! Schema::hasColumn('ai_provider_settings', 'supports_tools')) {
                $table->boolean('supports_tools')->nullable()->after('supports_streaming');
            }
        });

        // The local gateway is an ordinary OpenAI-compatible provider. Its base
        // URL includes /v1 so the same client works for every provider row.
        DB::table('ai_provider_settings')
            ->where('provider', 'custom')
            ->where(function ($query) {
                $query->where('base_url', '')
                    ->orWhereNull('base_url')
                    ->orWhere('base_url', 'http://127.0.0.1:5050');
            })
            ->update([
                'provider' => 'openai_compatible',
                'base_url' => 'http://127.0.0.1:5050/v1',
                'name' => DB::raw("COALESCE(NULLIF(name, ''), 'Our API (5050)')"),
            ]);
    }

    public function down(): void
    {
        Schema::table('ai_provider_settings', function (Blueprint $table) {
            foreach (['name', 'is_default', 'models', 'models_fetched_at', 'supports_streaming', 'supports_tools'] as $column) {
                if (Schema::hasColumn('ai_provider_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
