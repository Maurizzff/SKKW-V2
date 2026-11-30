<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Landmark extends Model
{
    /**
     * Kategori fasilitas yang ditampilkan di Peta Wilayah admin (yang berkaitan dengan banjir & kriminalitas),
     * kategori => label. Ikon tiap kategori: public/images/fasilitas/{kategori}.png (favicon situs resmi instansi).
     */
    public const KATEGORI_PETA = [
        'bandara' => 'Bandara',
        'waduk' => 'Waduk',
        'sungai' => 'Sungai',
        'puskesmas' => 'Puskesmas',
        'pos_polisi' => 'Pos Polisi',
        'pos_damkar' => 'Pos Damkar',
    ];

    protected $fillable = ['name', 'category', 'region_id', 'latitude', 'longitude', 'description'];

    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
}
