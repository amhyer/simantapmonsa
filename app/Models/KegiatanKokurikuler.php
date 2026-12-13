<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class KegiatanKokurikuler extends Model
{
    use BelongsToTenant;

    protected $table = 'kegiatan_kokurikuler';

    protected $fillable = [
        'tenant_id', 'tema_id', 'nama', 'kelas', 'koordinator', 'koordinator_id',
        'tanggal_mulai', 'tanggal_selesai', 'deskripsi', 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
        ];
    }

    public function tema()
    {
        return $this->belongsTo(TemaKokurikuler::class, 'tema_id');
    }

    public function kelompok()
    {
        return $this->hasMany(KelompokKokurikuler::class, 'kegiatan_id');
    }

    public function koordinatorUser()
    {
        return $this->belongsTo(User::class, 'koordinator_id');
    }

    public function dimensi()
    {
        return $this->hasMany(KegiatanKokurikulerDimensi::class, 'kegiatan_id');
    }

    public function nilai()
    {
        return $this->hasMany(NilaiKokurikuler::class, 'kegiatan_id');
    }
}
