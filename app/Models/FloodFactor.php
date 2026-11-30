<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Faktor kerawanan banjir (jarak ke sungai, elevasi, lereng, tutupan lahan, …). */
class FloodFactor extends Model
{
    protected $fillable = ['kode', 'nama', 'satuan', 'kolom_mentah', 'keterangan', 'urutan', 'aktif'];

    protected $casts = ['aktif' => 'boolean', 'urutan' => 'integer'];

    public function classes(): HasMany
    {
        return $this->hasMany(FloodFactorClass::class)->orderByDesc('skor');
    }

    /** Nama kolom skor di zonal_desa.csv. */
    public function kolomSkor(): string
    {
        return 'mean_skor_'.$this->kode;
    }

    /** Faktor boleh diaktifkan hanya bila setiap desa yang sudah diimpor punya skornya. */
    public function dataLengkap(): bool
    {
        $rows = RegionFloodData::all();

        return $rows->isNotEmpty() && $rows->every(fn ($r) => is_numeric($r->skor[$this->kode] ?? null));
    }

    public function scopeUrut($q)
    {
        return $q->orderBy('urutan')->orderBy('id');
    }
}
