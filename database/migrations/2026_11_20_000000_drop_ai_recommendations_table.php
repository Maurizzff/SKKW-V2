<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur Smart Recommendation dihapus (halaman, menu, kartu Dashboard, bagian PDF Evaluasi Program).
 * PERINGATAN: isi tabel ikut terhapus permanen. down() hanya membuat ulang struktur kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('ai_recommendations');
    }

    public function down(): void
    {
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
    }
};
