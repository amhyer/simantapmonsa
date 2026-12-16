<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class KelompokKokurikuler extends Model
{
    use BelongsToTenant;

    protected $table = 'kelompok_kokurikuler';

    protected $fillable = ['tenant_id', 'kegiatan_id', 'nama', 'keterangan'];

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(KegiatanKokurikuler::class, 'kegiatan_id');
    }

    public function anggota(): BelongsToMany
    {
        return $this->belongsToMany(Siswa::class, 'anggota_kelompok', 'kelompok_kokurikuler_id', 'siswa_id');
    }
}
