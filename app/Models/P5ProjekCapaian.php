<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class P5ProjekCapaian extends Model
{
    protected $table = 'p5_projek_capaian';

    protected $fillable = ['projek_id', 'target_capaian_id'];

    public function projek()
    {
        return $this->belongsTo(P5Projek::class, 'projek_id');
    }

    public function targetCapaian()
    {
        return $this->belongsTo(P5TargetCapaian::class, 'target_capaian_id');
    }
}
