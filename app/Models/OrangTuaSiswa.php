<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenantThroughParent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OrangTuaSiswa extends Model
{
    use BelongsToTenantThroughParent;

    protected const TENANT_PARENTS = [
        'siswa_id' => 'siswa',
    ];

    protected $table = 'orang_tua_siswa';

    protected $fillable = [
        'siswa_id', 'tipe', 'nama', 'nik', 'tahun_lahir',
        'pendidikan', 'pekerjaan', 'penghasilan', 'no_telepon',
        'email', 'alamat', 'status_hidup',
    ];

    protected $casts = [
        'tahun_lahir' => 'integer',
        'status_hidup' => 'boolean',
    ];

    /**
     * Batasi data orang tua hanya ke siswa milik sekolah (tenant) aktif.
     */
    public function scopeForSchool(Builder $query): Builder
    {
        return $query->whereHas('siswa');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class);
    }
}
