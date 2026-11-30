<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menyiapkan tabel untuk akun masyarakat (aplikasi mobile):
 *  - users.phone            : login bisa pakai nomor HP atau email
 *  - community_reports.user_id : agar warga bisa melihat "Laporan Saya"
 *  - sos_reports.user_id       : agar SOS terhubung ke akun pengirim
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 20)->nullable()->unique()->after('email');
            }
        });

        foreach (['community_reports', 'sos_reports'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'user_id')) {
                    $table->foreignId('user_id')->nullable()->after('id')
                        ->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['community_reports', 'sos_reports'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('user_id');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn('phone');
        });
    }
};
