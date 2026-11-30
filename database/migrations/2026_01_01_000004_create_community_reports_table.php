<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('community_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('region_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('reporter_name')->nullable();
            $table->string('category')->nullable();
            $table->string('sentiment')->nullable();
            $table->string('priority')->default('low');
            $table->string('status')->default('pending');
            $table->string('assigned_to')->nullable();
            $table->float('ai_confidence')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_reports');
    }
};
