<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Row-based background-removal providers.
 *
 * Each row is one external provider. The chain tries enabled rows in
 * sort_order after the local PHP route fails or removes less than the quality
 * rule. The API key is stored with the model's encrypted cast; the column here
 * is plain text because the encrypted payload is base64, not a short token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('removal_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('base_url', 255);
            $table->string('provider_type', 32)->default('generic');
            $table->text('api_key')->nullable();
            $table->string('header_name', 48)->default('x-api-key');
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedTinyInteger('timeout_seconds')->default(45);
            $table->timestamps();

            $table->index(['enabled', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('removal_providers');
    }
};
