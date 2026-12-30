<?php

namespace App\Models\Tka;

use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property ?Carbon $tanggal_penilaian
 */
class StudentAssessment extends Model
{
    use BelongsToTenant;

    protected $table = 'tka_student_assessments';

    protected $fillable = [
        'uuid', 'tenant_id', 'siswa_id', 'semester_id', 'guru_id',
        'tanggal_penilaian', 'total_score', 'max_score',
        'persentase', 'status_kesiapan', 'skor_per_dimensi',
    ];

    protected $casts = [
        'total_score' => 'float',
        'max_score' => 'float',
        'persentase' => 'float',
        'skor_per_dimensi' => 'array',
        'tanggal_penilaian' => 'date',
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

    /** @return BelongsTo<Siswa, StudentAssessment> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    public function responses(): HasMany
    {
        return $this->hasMany(AssessmentResponse::class, 'assessment_id');
    }

    public function parentReport(): HasMany
    {
        return $this->hasMany(ParentReport::class, 'assessment_id');
    }
}
