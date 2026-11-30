<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi dosen: fitur Prediksi (trend extrapolation + frequency classifier) dan Early Warning dihapus.
 * PERINGATAN: isi tabel ikut terhapus permanen. down() hanya membuat ulang struktur kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('early_warnings');
        Schema::dropIfExists('ai_predictions');
    }

    public function down(): void
    {
        Schema::create('ai_predictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('risk_score');
            $table->float('confidence');
            $table->string('trend');
            $table->string('status');
            $table->string('predicted_category')->nullable();
            $table->float('predicted_probability')->nullable();
            $table->date('prediction_window_start');
            $table->date('prediction_window_end');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('early_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->string('level');
            $table->string('category')->nullable();
            $table->unsignedTinyInteger('risk_score');
            $table->text('message');
            $table->string('status')->default('aktif');
            $table->timestamp('triggered_at');
            $table->timestamp('handled_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }
};
