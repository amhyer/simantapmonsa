<?php

namespace App\Models;

use App\Modules\Tenant\Traits\HasSchoolOwnership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanIzinPresensi extends Model
{
    use HasSchoolOwnership;

    protected $table = 'pengajuan_izin_presensi';

    protected $fillable = ['siswa_id', 'orang_tua_id', 'tanggal', 'jenis', 'alasan'];

    protected function casts(): array
    {
        return ['tanggal' => 'date', 'diperiksa_at' => 'datetime'];
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    /** @return BelongsTo<User, $this> */
    public function orangTua(): BelongsTo
    {
        return $this->belongsTo(User::class, 'orang_tua_id')->forSchool();
    }
}
