<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->char('request_uid', 26)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->unsignedBigInteger('visitor_id')->nullable()->index();
            $table->unsignedInteger('customer_id')->nullable()->index();
            $table->char('session_id', 40)->nullable()->index();
            $table->string('feature_key', 64)->index();
            $table->string('provider', 64)->nullable();
            $table->string('model', 96)->nullable();
            $table->enum('status', ['queued', 'streaming', 'done', 'failed', 'cancelled'])->default('queued')->index();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->decimal('cost_usd', 10, 6)->default(0);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->json('consent_state')->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_requests');
    }
};
