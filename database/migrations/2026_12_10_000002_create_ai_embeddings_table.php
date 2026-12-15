<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_embeddings', function (Blueprint $table) {
            $table->id();
            $table->enum('owner_type', ['product_image', 'product_text', 'category']);
            $table->unsignedBigInteger('owner_id')->index();
            $table->string('model', 96);
            $table->unsignedSmallInteger('dim');
            $table->binary('vector_blob');
            $table->char('checksum', 64)->unique();
            $table->timestamp('indexed_at')->nullable();
            $table->timestamps();
            $table->index(['owner_type', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_embeddings');
    }
};
