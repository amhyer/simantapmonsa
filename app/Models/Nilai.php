<?php

namespace App\Models;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Traits\BelongsToTenant;
use App\Services\SemesterGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int|null $tenant_id
 * @property int|null $semester_id
 * @property int|null $kuis_id
 */
class Nilai extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $table = 'nilai';

    protected $fillable = [
        'tenant_id',
        'uuid',
        'guru_id',
        'siswa_id',
        'nama_guru',
        'nama_siswa',
        'tanggal',
        'jenis',
        'judul_penilaian',
        'mata_pelajaran',
        'nilai',
        'kuis_id',
        'semester_id',
        'rekaman',
    ];

    protected function casts(): array
    {
        return [
            'rekaman' => 'array',
            'tanggal' => 'date',
            'nilai' => 'decimal:2',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();
        static::creating(function ($model) {
            if (! $model->uuid) {
                $model->uuid = Str::uuid();
            }
        });
        // Pisahkan data per semester: bila pemanggil tidak menyebut semester_id,
        // turunkan dari tanggal nilai (fallback semester aktif tenant).
        static::creating(function (self $model): void {
            if ($model->semester_id !== null) {
                return;
            }

            $tenantId = $model->tenant_id !== null ? (int) $model->tenant_id : TenantContext::id();
            $semester = app(SemesterGuard::class)->resolveByTanggal($model->tanggal, $tenantId);
            if ($semester !== null) {
                $model->semester_id = (int) $semester->id;
            }
        });
    }

    public function semester()
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
