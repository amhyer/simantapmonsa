<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class P5Projek extends Model
{
    use BelongsToTenant;

    protected $table = 'p5_projek';

    protected $fillable = [
        'tenant_id', 'nomor', 'nama', 'tema', 'deskripsi', 'fase',
        'tanggal_mulai', 'tanggal_selesai', 'kelas', 'koordinator_id',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'nomor' => 'integer',
        ];
    }

    public function koordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'koordinator_id');
    }

    public function targetCapaian(): BelongsToMany
    {
        return $this->belongsToMany(
            P5TargetCapaian::class,
            'p5_projek_capaian',
            'projek_id',
            'target_capaian_id'
        )->withTimestamps();
    }

    public function nilaiSubelemen(): HasMany
    {
        return $this->hasMany(P5NilaiSubelemen::class, 'projek_id');
    }
}
