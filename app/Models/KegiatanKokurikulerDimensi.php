<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KegiatanKokurikulerDimensi extends Model
{
    protected $table = 'kegiatan_kokurikuler_dimensi';

    protected $fillable = ['kegiatan_id', 'dimensi', 'elemen', 'sub_elemen'];

    public function kegiatan()
    {
        return $this->belongsTo(KegiatanKokurikuler::class, 'kegiatan_id');
    }
}
