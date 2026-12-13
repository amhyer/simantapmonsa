<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class P5NilaiSubelemen extends Model
{
    use BelongsToTenant;

    protected $table = 'p5_nilai_subelemen';

    protected $fillable = [
        'tenant_id', 'projek_id', 'siswa_id', 'target_capaian_id',
        'predikat', 'deskripsi', 'semester', 'tahun_ajaran', 'updated_by',
    ];

    public function projek()
    {
        return $this->belongsTo(P5Projek::class, 'projek_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }

    public function targetCapaian()
    {
        return $this->belongsTo(P5TargetCapaian::class, 'target_capaian_id');
    }
}
