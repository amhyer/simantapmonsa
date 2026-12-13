<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class P5KelompokAnggota extends Model
{
    protected $table = 'p5_kelompok_anggota';

    protected $fillable = ['kelompok_id', 'siswa_id'];

    public function kelompok()
    {
        return $this->belongsTo(P5Kelompok::class, 'kelompok_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
