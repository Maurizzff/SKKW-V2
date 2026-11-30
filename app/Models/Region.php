<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Region extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'latitude', 'longitude', 'address', 'boundary', 'area_km2',
        'population_male', 'population_female', 'population_total', 'population_year', 'population_source',
        'risk_score', 'risk_status', 'dominant_issue',
        'weather_updated_at', 'weather_temp_c', 'weather_condition', 'weather_rain_mm',
    ];

    protected $casts = [
        'boundary' => 'array',
    ];

    public function incidents(): HasMany { return $this->hasMany(Incident::class); }
    public function communityReports(): HasMany { return $this->hasMany(CommunityReport::class); }
    public function surveyResponses(): HasMany { return $this->hasMany(SurveyResponse::class); }
    public function landmarks(): HasMany { return $this->hasMany(Landmark::class); }
    public function floodData(): HasOne { return $this->hasOne(RegionFloodData::class); }
    public function floodScores(): HasMany { return $this->hasMany(RegionFloodScore::class); }

    public function getPopulationDensityAttribute(): ?float
    {
        if (! $this->population_total || ! $this->area_km2) return null;
        return round($this->population_total / $this->area_km2, 1);
    }
}
