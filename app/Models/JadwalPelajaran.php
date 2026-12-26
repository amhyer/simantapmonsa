<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property bool $presensi_mapel_terpisah
 * @property bool $sedang_dibuka
 * @property int $jumlah_hadir_hari_ini
 * @property int $jumlah_belum_dicatat
 * @property int $_eligibleCount
 * @property Collection<int, int> $_eligibleIds
 */
class JadwalPelajaran extends Model
{
    use BelongsToTenant;

    protected $table = 'jadwal_pelajaran';

    protected $fillable = [
        'tenant_id', 'guru_id', 'dapodik_id', 'semester_id', 'rombel_id',
        'kelas', 'mata_pelajaran', 'hari', 'jam_mulai', 'jam_selesai', 'ruangan',
    ];

    /** @return BelongsTo<User, $this> */
    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<Rombel, $this> */
    public function rombel(): BelongsTo
    {
        return $this->belongsTo(Rombel::class, 'rombel_id');
    }

    /**
     * Nilai e-Rapor yang terpetakan ke pembelajaran ini.
     *
     * @return HasMany<NilaiErapot, $this>
     */
    public function nilaiErapot(): HasMany
    {
        return $this->hasMany(NilaiErapot::class);
    }

    /** @return HasMany<KehadiranMapel, $this> */
    public function kehadiranMapel(): HasMany
    {
        return $this->hasMany(KehadiranMapel::class, 'jadwal_pelajaran_id');
    }
}
