<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresensiPegawai extends Model
{
    use BelongsToTenant;

    protected $table = 'presensi_pegawai';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'tanggal',
        'status',
        'waktu_masuk',
        'masuk_latitude',
        'masuk_longitude',
        'masuk_akurasi_meter',
        'masuk_lokasi_id',
        'waktu_pulang',
        'pulang_latitude',
        'pulang_longitude',
        'pulang_akurasi_meter',
        'pulang_lokasi_id',
        'metode',
        'metode_masuk',
        'metode_pulang',
        'diperbarui_oleh',
        'alasan_koreksi',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'waktu_masuk' => 'datetime',
            'waktu_pulang' => 'datetime',
            'masuk_latitude' => 'float',
            'masuk_longitude' => 'float',
            'masuk_akurasi_meter' => 'float',
            'pulang_latitude' => 'float',
            'pulang_longitude' => 'float',
            'pulang_akurasi_meter' => 'float',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diperbarui_oleh');
    }

    /** @return BelongsTo<PresensiLokasi, $this> */
    public function lokasiMasuk(): BelongsTo
    {
        return $this->belongsTo(PresensiLokasi::class, 'masuk_lokasi_id');
    }

    /** @return BelongsTo<PresensiLokasi, $this> */
    public function lokasiPulang(): BelongsTo
    {
        return $this->belongsTo(PresensiLokasi::class, 'pulang_lokasi_id');
    }
}
