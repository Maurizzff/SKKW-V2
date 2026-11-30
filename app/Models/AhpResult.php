<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu kali perhitungan AHP beserta seluruh langkah antaranya. */
class AhpResult extends Model
{
    protected $fillable = ['faktor', 'matriks', 'matriks_normal', 'bobot', 'lambda_max', 'ci', 'cr', 'created_by'];

    protected $casts = [
        'faktor' => 'array', 'matriks' => 'array', 'matriks_normal' => 'array', 'bobot' => 'array',
        'lambda_max' => 'float', 'ci' => 'float', 'cr' => 'float',
    ];

    public function scores(): HasMany { return $this->hasMany(RegionFloodScore::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
}
