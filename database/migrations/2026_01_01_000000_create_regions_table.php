<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->text('address')->nullable();
            $table->json('boundary')->nullable(); // titik-titik [lat,lng] poligon batas desa (approx)
            $table->decimal('area_km2', 6, 2)->nullable();

            // Data kependudukan resmi BPS/Disdukcapil
            $table->unsignedInteger('population_male')->nullable();
            $table->unsignedInteger('population_female')->nullable();
            $table->unsignedInteger('population_total')->nullable();
            $table->unsignedSmallInteger('population_year')->nullable();
            $table->string('population_source')->nullable();

            $table->unsignedTinyInteger('risk_score')->default(0);
            $table->string('risk_status')->default('aman');
            $table->string('dominant_issue')->nullable();

            $table->timestamp('weather_updated_at')->nullable();
            $table->float('weather_temp_c')->nullable();
            $table->string('weather_condition')->nullable();
            $table->float('weather_rain_mm')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regions');
    }
};
