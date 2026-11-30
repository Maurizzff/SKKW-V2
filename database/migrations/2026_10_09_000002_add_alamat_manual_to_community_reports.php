<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pelapor yang sedang berada di luar Kecamatan Ngemplak boleh melapor dengan mengisi alamat
     * lokasi kejadian secara manual (tanpa verifikasi GPS). Kolom ini menandai laporan tersebut.
     */
    public function up(): void
    {
        Schema::table('community_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('community_reports', 'alamat_manual')) {
                $table->boolean('alamat_manual')->default(false)->after('address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('community_reports', function (Blueprint $table) {
            $table->dropColumn('alamat_manual');
        });
    }
};
