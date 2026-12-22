<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Dimensi extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $table = 'dimensi';

    protected $fillable = [
        'tenant_id',
        'uuid',
        'guru_id',
        'siswa_id',
        'nama_guru',
        'nama_siswa',
        'no_dimensi',
        'dimensi',
        'skor',
        'predikat',
        'catatan',
        'rekaman',
    ];

    protected function casts(): array
    {
        return [
            'rekaman' => 'array',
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

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
