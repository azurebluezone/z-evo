<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->string('approval_token_hash', 64)->nullable()->index();
            $table->timestamp('approval_expires_at')->nullable();
            $table->timestamp('approval_used_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('reject_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->dropColumn([
                'approval_token_hash',
                'approval_expires_at',
                'approval_used_at',
                'approved_at',
                'reject_reason',
            ]);
        });
    }
};
