<?php

namespace App\Models;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Modules\Tenant\Traits\BelongsToTenant;
use App\Services\NilaiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * @property int|null $tenant_id
 * @property int|null $semester_id
 */
class NilaiErapot extends Model
{
    use BelongsToTenant;

    protected $table = 'nilai_erapor';

    protected $fillable = [
        'uuid', 'tenant_id', 'siswa_id', 'guru_id', 'jadwal_pelajaran_id', 'semester_id',
        'mata_pelajaran', 'kelas',
        'semester', 'tahun_ajaran', 'fase',
        'nilai_formatif', 'nilai_sumatif', 'nilai_sumatif_akhir',
        'nilai_akhir', 'predikat', 'deskripsi_capaian',
        'capaian_tertinggi', 'capaian_terendah',
        'terkirim_erapor', 'erapor_synced_at',
    ];

    protected $casts = [
        'terkirim_erapor' => 'boolean',
        'erapor_synced_at' => 'datetime',
        'nilai_formatif' => 'decimal:2',
        'nilai_sumatif' => 'decimal:2',
        'nilai_sumatif_akhir' => 'decimal:2',
        'nilai_akhir' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (! $model->uuid) {
                $model->uuid = Str::uuid();
            }
        });
        static::saving(function (self $model): void {
            if (! empty($model->semester)) {
                $smtTrim = mb_strtolower(trim((string) $model->semester));
                if ($smtTrim === 'ganjil') {
                    $model->semester = 'Ganjil';
                } elseif ($smtTrim === 'genap') {
                    $model->semester = 'Genap';
                }
            }

            if ($model->semester_id !== null || empty($model->tahun_ajaran) || empty($model->semester)) {
                return;
            }
            if (! Schema::hasTable('semesters')) {
                return;
            }

            $smtRaw = mb_strtolower(trim((string) $model->semester));
            $smtNorm = str_contains($smtRaw, 'genap') ? 'genap' : (str_contains($smtRaw, 'ganjil') ? 'ganjil' : $smtRaw);

            $query = Semester::withoutGlobalScope(TenantScope::class)
                ->where('tahun_ajaran', trim((string) $model->tahun_ajaran))
                ->whereRaw('LOWER(nama_semester) = ?', [$smtNorm]);

            $tenantId = $model->tenant_id ?? TenantContext::id();
            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            } else {
                $query->whereNull('tenant_id');
            }

            $matchedId = $query->value('id');
            if ($matchedId !== null) {
                $model->semester_id = (int) $matchedId;
            }
        });
    }

    /**
     * Filter semester tanpa membedakan huruf besar/kecil (didukung indeks fungsional PostgreSQL).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSemesterCaseInsensitive(Builder $query, string $semester): Builder
    {
        return $query->whereRaw('LOWER(semester) = ?', [mb_strtolower(trim($semester))]);
    }

    /** @return BelongsTo<Siswa, $this> */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class);
    }

    public function guru()
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    public function auditLogs()
    {
        return $this->hasMany(NilaiErapotAudit::class, 'nilai_erapor_id')->orderBy('id');
    }

    /**
     * Pembelajaran resmi (Dapodik) yang menjadi sumber nilai ini.
     * Nullable: nilai lama/belum terpetakan mengembalikan null (bukan error).
     *
     * @return BelongsTo<JadwalPelajaran, $this>
     */
    public function jadwalPelajaran(): BelongsTo
    {
        return $this->belongsTo(JadwalPelajaran::class);
    }

    public function semesterRef()
    {
        return $this->belongsTo(Semester::class, 'semester_id');
    }

    public function hitungNilaiAkhir(float $bobotFormatif = 0.30, float $bobotSumatif = 0.40, float $bobotSumatifAkhir = 0.30): float
    {
        $nilai = ($this->nilai_formatif * $bobotFormatif)
               + ($this->nilai_sumatif * $bobotSumatif)
               + ($this->nilai_sumatif_akhir * $bobotSumatifAkhir);

        return round($nilai, 2);
    }

    /**
     * Predikat e-Rapor — DIDELEGASIKAN ke App\Services\NilaiService agar
     * ambangnya sama dengan dashboard/laporan/input nilai (satu sumber
     * kebenaran). Sebelumnya di sini dipakai ambang mati 90/80/KKM sehingga
     * nilai yang sama bisa berpredikat berbeda antar halaman.
     */
    public function generatePredikat(?int $kkm = null): string
    {
        return app(NilaiService::class)
            ->getPredikat((float) $this->nilai_akhir, $kkm ?? getKKM())['huruf'];
    }

    public function generateDeskripsi(): string
    {
        // PERBAIKAN: bila `predikat` belum terisi (mis. baris baru atau import
        // yang menghitung deskripsi sebelum predikat tersimpan), hitung dari
        // nilai_akhir alih-alih jatuh ke cabang default.
        $predikat = $this->predikat ?: $this->generatePredikat();
        $deskripsi = match ($predikat) {
            'A' => 'Menunjukkan penguasaan yang sangat baik dalam',
            'B' => 'Menunjukkan penguasaan yang baik dalam',
            'C' => 'Menunjukkan penguasaan yang cukup dalam',
            'D' => 'Perlu bimbingan dalam',
            default => 'Menunjukkan penguasaan dalam',
        };
        $capaian = $this->capaian_tertinggi ?? 'seluruh materi';
        $text = "{$deskripsi} {$capaian}.";
        if ($this->capaian_terendah && $predikat !== 'A') {
            $text .= " Perlu peningkatan dalam {$this->capaian_terendah}.";
        }

        return $text;
    }
}
