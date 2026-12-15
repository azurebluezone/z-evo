<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_similarity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('ai_requests')->cascadeOnDelete();
            $table->char('query_image_hash', 64)->index();
            $table->unsignedBigInteger('matched_product_id')->nullable()->index();
            $table->float('score');
            $table->float('threshold');
            $table->boolean('accepted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_similarity_logs');
    }
};
