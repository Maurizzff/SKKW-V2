<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menyimpan foto bukti laporan warga (array path relatif di disk 'public',
     * mis. ["laporan/abc.jpg", ...]). Upload dari aplikasi masyarakat menyusul;
     * kolom disiapkan dulu agar halaman detail laporan sudah bisa menampilkannya.
     */
    public function up(): void
    {
        Schema::table('community_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('community_reports', 'photos')) {
                $table->json('photos')->nullable()->after('body');
            }
        });
    }

    public function down(): void
    {
        Schema::table('community_reports', function (Blueprint $table) {
            $table->dropColumn('photos');
        });
    }
};
