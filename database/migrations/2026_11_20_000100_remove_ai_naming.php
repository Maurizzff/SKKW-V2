<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus sisa penamaan "AI" di database:
 *  - tabel ai_reports (riwayat laporan Evaluasi Program) diganti nama menjadi program_reports (data tetap ada);
 *  - kolom community_reports.ai_confidence dihapus (hanya berisi angka acak, tidak pernah ditampilkan).
 * PERINGATAN: isi kolom ai_confidence terhapus permanen; down() hanya membuat ulang kolom kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_reports') && ! Schema::hasTable('program_reports')) {
            Schema::rename('ai_reports', 'program_reports');
        }

        if (Schema::hasColumn('community_reports', 'ai_confidence')) {
            Schema::table('community_reports', function (Blueprint $table) {
                $table->dropColumn('ai_confidence');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('community_reports', 'ai_confidence')) {
            Schema::table('community_reports', function (Blueprint $table) {
                $table->float('ai_confidence')->nullable();
            });
        }

        if (Schema::hasTable('program_reports') && ! Schema::hasTable('ai_reports')) {
            Schema::rename('program_reports', 'ai_reports');
        }
    }
};
