<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SikapSiswa extends Model
{
    use BelongsToTenant;

    protected $table = 'sikap_siswa';

    protected $fillable = [
        'tenant_id', 'siswa_id', 'semester', 'tahun_ajaran',
        'spiritual_predikat', 'spiritual_deskripsi',
        'sosial_predikat', 'sosial_deskripsi', 'updated_by',
    ];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public static function predikatList(): array
    {
        return ['Sangat Baik', 'Baik', 'Cukup', 'Perlu Bimbingan'];
    }
}
