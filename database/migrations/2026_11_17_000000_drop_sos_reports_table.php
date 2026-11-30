<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur SOS Darurat dihapus (panel admin, peta, dan endpoint POST /api/public/sos).
 * PERINGATAN: isi tabel ikut terhapus permanen. down() hanya membuat ulang struktur kosong.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('sos_reports');
    }

    public function down(): void
    {
        Schema::create('sos_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code')->unique();
            $table->foreignId('region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category');
            $table->string('primary_role');
            $table->string('reporter_name')->nullable();
            $table->string('reporter_phone')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->text('address')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('masuk');
            $table->string('source')->default('community_app');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }
};
