<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class P5Kelompok extends Model
{
    use BelongsToTenant;

    protected $table = 'p5_kelompok';

    protected $fillable = ['tenant_id', 'nama', 'tingkat', 'fase', 'koordinator_id'];

    public function koordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'koordinator_id');
    }

    public function anggota(): BelongsToMany
    {
        return $this->belongsToMany(Siswa::class, 'p5_kelompok_anggota', 'kelompok_id', 'siswa_id')
            ->withTimestamps();
    }
}
