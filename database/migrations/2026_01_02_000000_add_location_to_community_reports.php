<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Migration TAMBAHAN (bukan mengubah file lama) — aman dijalankan
     * setelah migration awal tanpa risiko bentrok "table already exists".
     *
     * Menambahkan koordinat ke community_reports supaya titik di peta GIS
     * merepresentasikan LOKASI ASLI pelapor (bukan cuma data kejadian
     * yang diinput manual admin), sesuai kebutuhan: "titik kejadian di
     * peta sesuai lokasi masyarakat yang melaporkan".
     */
    public function up(): void
    {
        Schema::table('community_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('community_reports', 'latitude')) {
                $table->decimal('latitude', 10, 7)->nullable()->after('region_id');
            }
            if (! Schema::hasColumn('community_reports', 'longitude')) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            }
            if (! Schema::hasColumn('community_reports', 'address')) {
                $table->text('address')->nullable()->after('longitude');
            }
            if (! Schema::hasColumn('community_reports', 'source')) {
                // 'web_admin' (diinput admin) atau 'community_app' (dari aplikasi warga, saat ini disimulasikan via API publik dengan data dummy)
                $table->string('source')->default('web_admin')->after('address');
            }
            if (! Schema::hasColumn('community_reports', 'tracking_code')) {
                $table->string('tracking_code')->nullable()->unique()->after('id'); // agar warga bisa lacak status tanpa login
            }
        });
    }

    public function down(): void
    {
        Schema::table('community_reports', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'address', 'source', 'tracking_code']);
        });
    }
};
