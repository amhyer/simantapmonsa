<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CatatanWali extends Model
{
    use BelongsToTenant;

    protected $table = 'catatan_wali';

    protected $fillable = [
        'tenant_id', 'siswa_id', 'semester', 'tahun_ajaran', 'catatan', 'updated_by',
    ];

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
