<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_personas', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->index();
            $table->string('name', 96);
            $table->string('tone', 64)->default('helpful');
            $table->string('locale', 12)->default('en');
            $table->text('brand_rules')->nullable();
            $table->text('banned_claims')->nullable();
            $table->text('system_prompt')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['key', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_personas');
    }
};
