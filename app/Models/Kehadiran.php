<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int|null $tenant_id
 * @property int $total
 */
class Kehadiran extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $table = 'kehadiran';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'guru_id',
        'siswa_id',
        'tanggal',
        'status',
        'waktu_masuk',
        'jadwal_pelajaran_id',
        'dicatat_oleh',
        'metode',
        'keterangan',
        'rekaman',
    ];

    protected function casts(): array
    {
        return [
            'rekaman' => 'array',
            'tanggal' => 'date',
            'waktu_masuk' => 'datetime',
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
    }

    /** @return BelongsTo<User, $this> */
    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
