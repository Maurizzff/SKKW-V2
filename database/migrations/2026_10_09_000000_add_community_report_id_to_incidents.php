<?php

use App\Models\CommunityReport;
use App\Models\Incident;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Laporan masyarakat kini otomatis tercatat sebagai Data Kejadian (lihat CommunityReport::booted()).
     * Kolom ini menautkan kejadian ke laporan asalnya; laporan yang sudah ada dimasukkan sekali di sini.
     */
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            if (! Schema::hasColumn('incidents', 'community_report_id')) {
                $table->foreignId('community_report_id')->nullable()->unique()->after('region_id')
                    ->constrained('community_reports')->nullOnDelete();
            }
        });

        CommunityReport::with('region')->whereDoesntHave('incident')->orderBy('created_at')
            ->each(fn (CommunityReport $report) => Incident::createFromCommunityReport($report));
    }

    public function down(): void
    {
        Incident::whereNotNull('community_report_id')->delete();

        Schema::table('incidents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('community_report_id');
        });
    }
};
