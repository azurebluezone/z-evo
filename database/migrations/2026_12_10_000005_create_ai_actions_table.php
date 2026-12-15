<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_actions', function (Blueprint $table) {
            $table->id();
            $table->string('action_type', 48);
            $table->json('payload_json');
            $table->foreignId('request_id')->nullable()->constrained('ai_requests')->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected', 'executed', 'failed'])->default('pending')->index();
            $table->unsignedInteger('approved_by')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->json('result_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_actions');
    }
};
