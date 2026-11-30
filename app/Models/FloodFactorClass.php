<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ambang reklasifikasi skor: batas_bawah <= x < batas_atas → skor. */
class FloodFactorClass extends Model
{
    protected $fillable = ['flood_factor_id', 'batas_bawah', 'batas_atas', 'skor'];

    protected $casts = ['batas_bawah' => 'float', 'batas_atas' => 'float', 'skor' => 'integer'];

    public function factor(): BelongsTo
    {
        return $this->belongsTo(FloodFactor::class, 'flood_factor_id');
    }
}
