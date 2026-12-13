<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Kelulusan extends Model
{
    use BelongsToTenant;

    protected $table = 'kelulusan';

    protected $fillable = [
        'tenant_id', 'siswa_id', 'tahun_ajaran', 'lulus',
        'nomor_skl', 'tanggal_skl', 'catatan', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'lulus' => 'boolean',
            'tanggal_skl' => 'date',
        ];
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
