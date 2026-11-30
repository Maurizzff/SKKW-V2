<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incident extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'region_id', 'community_report_id', 'category', 'location_text', 'address', 'source', 'latitude', 'longitude',
        'description', 'status', 'severity', 'occurred_at', 'handled_by', 'resolved_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
    public function handler(): BelongsTo { return $this->belongsTo(User::class, 'handled_by'); }
    public function communityReport(): BelongsTo { return $this->belongsTo(CommunityReport::class); }

    /** Catat laporan masyarakat (aplikasi mobile / input admin) sebagai Data Kejadian. */
    public static function createFromCommunityReport(CommunityReport $report): self
    {
        $resolved = $report->status === 'resolved';

        return static::create([
            'region_id' => $report->region_id,
            'community_report_id' => $report->id,
            'category' => $report->category ?: 'Laporan Masyarakat',
            'location_text' => $report->address ?: 'Desa '.($report->region->name ?? '-'),
            'address' => $report->address,
            'source' => 'laporan_masyarakat',
            'latitude' => $report->latitude,
            'longitude' => $report->longitude,
            'description' => $report->title."\n\n".$report->body,
            'status' => $resolved ? 'selesai' : 'proses',
            'severity' => ['high' => 'tinggi', 'medium' => 'sedang'][$report->priority] ?? 'rendah',
            'occurred_at' => $report->created_at ?? now(),
            'resolved_at' => $resolved ? ($report->updated_at ?? now()) : null,
        ]);
    }

    protected static function booted(): void
    {
        static::creating(function (Incident $incident) {
            if (empty($incident->code)) {
                $year = now()->year;
                $count = static::whereYear('created_at', $year)->count() + 1;
                // lewati nomor yang sudah terpakai agar kode tetap unik
                while (static::where('code', $code = sprintf('#INC-%d-%03d', $year, $count))->exists()) $count++;
                $incident->code = $code;
            }
        });
    }
}
