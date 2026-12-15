<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One audit row per background-removal attempt.
 *
 * The provider snapshot (name/type) survives a provider delete, and the table
 * deliberately has no key column: an API key must never reach the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('removal_attempt_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('removal_provider_id')->nullable()->constrained('removal_providers')->nullOnDelete();
            $table->string('provider_name', 80);
            $table->string('provider_type', 32)->nullable();
            $table->string('image', 120)->nullable();
            $table->string('outcome', 16);
            $table->string('reason', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->decimal('quality_percent', 5, 2)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('attempted_at');
            $table->timestamps();

            $table->index(['outcome', 'attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('removal_attempt_logs');
    }
};
