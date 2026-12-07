<?php

namespace App\Models\Tryout;

use App\Models\MataPelajaran;
use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Package extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $table = 'tryout_packages';

    protected $fillable = [
        'uuid', 'tenant_id', 'category_id', 'kode_paket', 'nama_paket',
        'deskripsi', 'jenjang', 'tipe_ujian', 'tahun_paket', 'mata_pelajaran_id',
        'jumlah_mapel', 'total_soal', 'durasi_total_menit', 'passing_grade',
        'standar_nilai', 'aktif',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'total_soal' => 'integer',
        'passing_grade' => 'float',
        'standar_nilai' => 'array',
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

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class);
    }

    /** @return HasMany<Subject> */
    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class, 'package_id');
    }

    /** @return HasMany<Session> */
    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'package_id');
    }
}
