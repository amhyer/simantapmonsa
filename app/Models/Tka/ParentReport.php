<?php

namespace App\Models\Tka;

use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Traits\BelongsToTenantThroughParent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ParentReport extends Model
{
    use BelongsToTenantThroughParent;

    protected const TENANT_PARENTS = [
        'assessment_id' => 'tka_student_assessments',
        'siswa_id' => 'siswa',
    ];

    protected $table = 'tka_parent_reports';

    protected $fillable = [
        'uuid', 'assessment_id', 'siswa_id', 'ortu_user_id',
        'dibaca_oleh_ortu', 'tanggal_dibaca', 'rekomendasi_rumah',
        'aktivitas_suggested',
    ];

    protected $casts = [
        'dibaca_oleh_ortu' => 'boolean',
        'tanggal_dibaca' => 'datetime',
        'aktivitas_suggested' => 'array',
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
     * Batasi laporan orang tua hanya ke siswa milik sekolah (tenant) aktif.
     */
    public function scopeForSchool(Builder $query): Builder
    {
        return $query->whereHas('siswa');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(StudentAssessment::class);
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function ortuUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ortu_user_id');
    }
}
