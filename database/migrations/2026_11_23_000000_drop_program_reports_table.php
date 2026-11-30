<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur Evaluasi Program (laporan PDF/Excel) dan Manajemen Data (import CSV/Excel) dihapus.
 * Tabel program_reports hanya dipakai riwayat laporan Evaluasi Program.
 * PERINGATAN: isi tabel ikut terhapus permanen. down() hanya membuat ulang struktur kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('program_reports');
    }

    public function down(): void
    {
        Schema::create('program_reports', function (Blueprint $table) {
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
    }
};
