<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Siswa extends Model
{
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $table = 'siswa';

    protected $hidden = ['rekaman', 'nik', 'alamat', 'qr_token_hash', 'qr_previous_token_hash', 'qr_generation_nonce'];

    protected $fillable = [
        'uuid',
        'tenant_id',
        'dapodik_id',
        'guru_id',
        'rombel_id',
        'nama_guru',
        'semester_id',
        'nis',
        'nisn',
        'nomor_ijazah',
        'nama_peserta_didik',
        'kelas',
        'jenis_kelamin',
        'nama_orang_tua',
        'aktif',
        'status_siswa',
        'rekaman',
        'nik',
        'no_kk',
        'no_akta_lahir',
        'agama',
        'tempat_lahir',
        'tanggal_lahir',
        'alamat',
        'rt',
        'rw',
        'dusun',
        'desa',
        'kecamatan',
        'kabupaten',
        'provinsi',
        'kode_pos',
        'telepon',
        'anak_ke',
        'jumlah_saudara',
        'tinggi_badan',
        'berat_badan',
        'golongan_darah',
        'foto',
        'penerima_kip',
        'no_kip',
        'qr_card_version',
        'qr_previous_token_hash',
        'printed_at',
        'printed_version',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'aktif' => 'boolean',
            'rekaman' => 'array',
            'tanggal_lahir' => 'date',
            'qr_card_version' => 'integer',
            'printed_version' => 'integer',
            'printed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function getKelasAttribute(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^kelas\s+(.+)$/i', $trimmed, $m)) {
            return trim($m[1]);
        }

        return $trimmed;
    }

    protected static function boot(): void
    {
        parent::boot();
        static::creating(function ($model) {
            if (! $model->uuid) {
                $model->uuid = Str::uuid();
            }
        });
    }

    protected static function booted(): void
    {
        // Bust cache foto layout saat foto berubah agar sidebar/topbar langsung update.
        $flush = function (Siswa $siswa) {
            $ids = User::where('nama_pengguna', $siswa->nis)->pluck('id');
            try {
                $ids = $ids->merge(DB::table('user_siswa')->where('siswa_id', $siswa->id)->pluck('user_id'));
            } catch (\Throwable) {
                // Tabel pivot belum ada saat proses deploy/rollback.
            }
            try {
                $linked = User::whereJsonContains('terhubung_dengan', $siswa->id)->pluck('id');
                $ids = $ids->merge($linked);
            } catch (\Throwable) {
                // Driver DB tanpa dukungan JSON contains (abaikan relasi ortu di sini).
            }
            foreach ($ids as $id) {
                Cache::forget('layout-foto-v2-'.$id);
                Cache::forget('layout-foto-'.$id);
            }
        };

        static::saved(function (Siswa $siswa) use ($flush) {
            if ($siswa->wasChanged('foto') || $siswa->wasRecentlyCreated) {
                $flush($siswa);
            }
        });
        static::deleted($flush);
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if (($field ?? $this->getRouteKeyName()) === 'uuid' && ! Str::isUuid((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function fotoUrl(): ?string
    {
        $path = trim((string) ($this->foto ?? ''));
        if ($path === '' || ! $this->uuid) {
            return null;
        }

        return route('media.siswa.foto', $this);
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return BelongsTo<User, $this> */
    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guru_id');
    }

    /** @return BelongsTo<Rombel, $this> */
    public function rombel(): BelongsTo
    {
        return $this->belongsTo(Rombel::class, 'rombel_id');
    }

    /**
     * Akun pengguna yang terhubung ke siswa ini.
     *
     * @return BelongsToMany<User, $this>
     */
    public function penggunaTertaut(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_siswa', 'siswa_id', 'user_id')
            ->withPivot('peran_hubungan')
            ->withTimestamps();
    }

    /** @return HasMany<Nilai, $this> */
    public function nilai(): HasMany
    {
        return $this->hasMany(Nilai::class, 'siswa_id');
    }

    /** @return HasMany<Kehadiran, $this> */
    public function kehadiran(): HasMany
    {
        return $this->hasMany(Kehadiran::class, 'siswa_id');
    }

    public function hasilKuis()
    {
        return $this->hasMany(HasilKuis::class, 'siswa_id');
    }

    /** @return HasMany<Catatan, $this> */
    public function catatan(): HasMany
    {
        return $this->hasMany(Catatan::class, 'siswa_id');
    }

    /** @return HasMany<Dimensi, $this> */
    public function dimensi(): HasMany
    {
        return $this->hasMany(Dimensi::class, 'siswa_id');
    }

    public function kebiasaan()
    {
        return $this->hasMany(Kebiasaan::class, 'siswa_id');
    }

    public function orangTua()
    {
        return $this->hasMany(OrangTuaSiswa::class, 'siswa_id');
    }

    public function nilaiErapot()
    {
        return $this->hasMany(NilaiErapot::class, 'siswa_id');
    }

    public function transkripNilai()
    {
        return $this->hasMany(TranskripNilai::class, 'siswa_id');
    }
}
