<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Indeks & kelas kerawanan banjir satu desa untuk satu hasil AHP. */
class RegionFloodScore extends Model
{
    protected $fillable = ['region_id', 'ahp_result_id', 'skor', 'kontribusi', 'indeks', 'kelas', 'faktor_dominan'];

    protected $casts = ['skor' => 'array', 'kontribusi' => 'array', 'indeks' => 'float'];

    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
    public function ahpResult(): BelongsTo { return $this->belongsTo(AhpResult::class); }
}
