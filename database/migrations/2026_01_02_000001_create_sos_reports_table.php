<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan SOS Darurat — alur kerja terpisah dari community_reports biasa
     * karena butuh status penanganan real-time & routing ke instansi yang tepat
     * (Polsek untuk kriminal, Damkar untuk kebakaran/bencana), dengan visibilitas
     * silang untuk mutual aid (semua role bisa melihat semua SOS aktif).
     */
    public function up(): void
    {
        Schema::create('sos_reports', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique(); // #SOS-YYYY-NNN
            $table->foreignId('region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category'); // kriminal, kebakaran, bencana, medis, lainnya
            $table->string('primary_role'); // admin_polsek, admin_damkar, admin_kecamatan -> penentu notifikasi utama
            $table->string('reporter_name')->nullable();
            $table->string('reporter_phone')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->text('address')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('masuk'); // masuk, diterima, menuju_lokasi, selesai, palsu
            $table->string('source')->default('community_app'); // saat ini disimulasikan via API publik/dummy
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sos_reports');
    }
};
