<?php

namespace App\Models\Tka;

use App\Models\Semester;
use App\Models\Siswa;
use App\Modules\Tenant\Traits\BelongsToTenantThroughParent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class HistoricalTracking extends Model
{
    use BelongsToTenantThroughParent;

    protected const TENANT_PARENTS = [
        'siswa_id' => 'siswa',
        'dimension_id' => 'tka_dimensions_enhanced',
        'semester_id' => 'semesters',
    ];

    protected $table = 'tka_historical_tracking';

    protected $fillable = [
        'uuid', 'siswa_id', 'dimension_id', 'semester_id',
        'skor', 'perubahan_skor', 'trend',
    ];

    protected $casts = [
        'skor' => 'float',
        'perubahan_skor' => 'float',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (! $model->uuid) {
                $model->uuid = Str::uuid();
            }
        });
    }

    /**
     * Batasi riwayat TKA hanya ke siswa milik sekolah (tenant) aktif.
     */
    public function scopeForSchool(Builder $query): Builder
    {
        return $query->whereHas('siswa');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(Dimension::class);
    }

    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }
}
