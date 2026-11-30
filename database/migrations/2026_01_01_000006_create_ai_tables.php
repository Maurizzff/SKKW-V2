<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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

        Schema::create('ai_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description');
            $table->text('reasoning')->nullable();
            $table->string('type')->default('patroli');
            $table->string('priority')->default('sedang');
            $table->float('confidence')->nullable();
            $table->boolean('is_actioned')->default(false);
            $table->timestamps();
        });

        Schema::create('ai_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('format')->default('pdf');
            $table->string('status')->default('berhasil');
            $table->string('file_path')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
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

    public function down(): void
    {
        Schema::dropIfExists('ai_predictions');
        Schema::dropIfExists('ai_recommendations');
        Schema::dropIfExists('ai_reports');
        Schema::dropIfExists('early_warnings');
    }
};
