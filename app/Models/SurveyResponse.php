<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurveyResponse extends Model
{
    use HasFactory;

    protected $fillable = [
        'region_id', 'respondent_name', 'channel',
        'score_keamanan', 'score_respon', 'score_petugas', 'score_transparansi',
        'comment', 'sentiment',
    ];

    public function region(): BelongsTo { return $this->belongsTo(Region::class); }

    public function getOverallScoreAttribute(): float
    {
        return round((($this->score_keamanan + $this->score_respon + $this->score_petugas + $this->score_transparansi) / 4), 1);
    }
}
