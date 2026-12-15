<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weather_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('district_id')->index();
            $table->timestamp('observed_at');
            $table->timestamp('forecast_for')->nullable();
            $table->float('rain_probability');
            $table->string('condition', 48);
            $table->string('source', 32);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weather_snapshots');
    }
};
