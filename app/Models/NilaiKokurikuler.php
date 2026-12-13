<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class NilaiKokurikuler extends Model
{
    use BelongsToTenant;

    protected $table = 'nilai_kokurikuler';

    protected $fillable = [
        'tenant_id', 'kegiatan_id', 'siswa_id', 'predikat',
        'deskripsi', 'semester', 'tahun_ajaran', 'updated_by',
    ];

    public function kegiatan()
    {
        return $this->belongsTo(KegiatanKokurikuler::class, 'kegiatan_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
