<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nilai perbandingan berpasangan: faktor A dibanding faktor B (skala Saaty). Hanya sel atas yang disimpan. */
class AhpComparison extends Model
{
    protected $fillable = ['faktor_a_id', 'faktor_b_id', 'nilai'];

    protected $casts = ['nilai' => 'float'];

    public function faktorA(): BelongsTo { return $this->belongsTo(FloodFactor::class, 'faktor_a_id'); }
    public function faktorB(): BelongsTo { return $this->belongsTo(FloodFactor::class, 'faktor_b_id'); }
}
