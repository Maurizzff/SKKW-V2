<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->string('respondent_name');
            $table->string('channel')->default('mobile');
            $table->unsignedTinyInteger('score_keamanan');
            $table->unsignedTinyInteger('score_respon');
            $table->unsignedTinyInteger('score_petugas');
            $table->unsignedTinyInteger('score_transparansi');
            $table->text('comment')->nullable();
            $table->string('sentiment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_responses');
    }
};
