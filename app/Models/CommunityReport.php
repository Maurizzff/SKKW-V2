<?php

namespace App\Models;

use App\Services\AnalitikService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class CommunityReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'region_id', 'title', 'body', 'reporter_name', 'category',
        'sentiment', 'priority', 'status', 'assigned_to',
        'latitude', 'longitude', 'address', 'alamat_manual', 'source', 'tracking_code', 'photos',
    ];

    protected $casts = [
        'photos' => 'array',
        'alamat_manual' => 'boolean',
    ];

    public function region(): BelongsTo { return $this->belongsTo(Region::class); }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function incident(): HasOne { return $this->hasOne(Incident::class); }

    /** Label prioritas berbahasa Indonesia untuk tampilan (nilai di database tetap high/medium/low). */
    public function getPriorityLabelAttribute(): string
    {
        return ['high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah'][$this->priority] ?? ucfirst((string) $this->priority);
    }

    /** URL publik foto bukti; path disimpan relatif terhadap disk 'public' (butuh `php artisan storage:link`). */
    public function getPhotoUrlsAttribute(): array
    {
        return collect($this->photos ?? [])
            // asset() mengikuti host & port yang sedang diakses (mis. localhost:8000), bukan APP_URL
            ->map(fn ($path) => Str::startsWith($path, ['http://', 'https://']) ? $path : asset('storage/'.ltrim($path, '/')))
            ->all();
    }

    protected static function booted(): void
    {
        static::creating(function (CommunityReport $report) {
            if (empty($report->tracking_code)) {
                // dipakai warga untuk melacak status laporannya tanpa perlu login
                $report->tracking_code = 'LP-'.now()->format('ymd').'-'.strtoupper(Str::random(4));
            }
        });

        // setiap laporan warga yang masuk langsung tercatat di Data Kejadian,
        // lalu Risk Index desanya dihitung ulang agar peta langsung mengikuti
        static::created(function (CommunityReport $report) {
            Incident::createFromCommunityReport($report);

            try {
                $analitik = app(AnalitikService::class);
                if ($report->region) $analitik->refreshRiskIndex($report->region);
            } catch (\Throwable $e) {
                report($e); // kegagalan hitung analitik tidak boleh menggagalkan laporan warga
            }
        });

        // samakan status kejadian bila laporan ditandai selesai
        static::updated(function (CommunityReport $report) {
            if ($report->wasChanged('status') && $report->status === 'resolved') {
                $report->incident?->update(['status' => 'selesai', 'resolved_at' => now()]);
            }
        });
    }
}
