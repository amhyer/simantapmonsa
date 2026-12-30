<?php

namespace App\Models\Tka;

use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Traits\BelongsToTenantThroughParent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EarlyWarning extends Model
{
    use BelongsToTenantThroughParent;

    protected const TENANT_PARENTS = [
        'siswa_id' => 'siswa',
        'dimension_id' => 'tka_dimensions_enhanced',
        'semester_id' => 'semesters',
    ];

    protected $table = 'tka_early_warnings';

    protected $fillable = [
        'uuid', 'siswa_id', 'semester_id', 'dimension_id',
        'tingkat_peringatan', 'alasan_peringatan', 'rekomendasi_tindakan',
    ];

    protected $casts = [
        'tanggal_selesai' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (! $model->uuid) {
                $model->uuid = Str::uuid();
            }
            if (! $model->status) {
                $model->status = 'pending';
            }
        });
    }

    /**
     * Batasi peringatan dini hanya ke siswa milik sekolah (tenant) aktif.
     */
    public function scopeForSchool(Builder $query): Builder
    {
        return $query->whereHas('siswa');
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<Dimension, $this> */
    public function dimension(): BelongsTo
    {
        return $this->belongsTo(Dimension::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh');
    }
}
