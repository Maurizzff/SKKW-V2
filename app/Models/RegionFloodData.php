<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hasil zonal statistics per desa dari zonal_desa.csv (rata-rata skor & nilai mentah). */
class RegionFloodData extends Model
{
    protected $table = 'region_flood_data';

    protected $fillable = ['region_id', 'skor', 'nilai_mentah', 'sumber_file', 'imported_at'];

    protected $casts = ['skor' => 'array', 'nilai_mentah' => 'array', 'imported_at' => 'datetime'];

    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
}
