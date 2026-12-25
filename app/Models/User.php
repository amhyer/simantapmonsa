<?php

namespace App\Models;

use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property string $nama_lengkap
 * @property string $nama_pengguna
 * @property string $peran
 * @property string|null $nip
 * @property bool|null $is_wali_kelas
 * @property string|null $qr_generation_nonce
 * @property bool $qr_revoked
 * @property int $qr_version_counter
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $authPasswordName = 'kata_sandi';

    protected $table = 'users';

    protected $fillable = [
        'uuid',
        'nama_lengkap',
        'nama_pengguna',
        'email',
        'kata_sandi',
        'peran',
        'terhubung_dengan',
        'kelas_mata_pelajaran',
        'is_wali_kelas',
        'aktif',
        'terakhir_masuk',
        'force_password_change',
        'sandi_awal_diterbitkan_at',
        'archived_at',
        'dapodik_id',
        'tenant_id',
        'nip',
        'nik',
        'foto',
        'qr_card_version',
        'qr_previous_token_hash',
        'printed_at',
        'printed_version',
    ];

    protected $hidden = [
        'kata_sandi',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
        'terhubung_dengan',
        'qr_token_hash',
        'qr_previous_token_hash',
        'qr_generation_nonce',
    ];

    protected function casts(): array
    {
        return [
            'kata_sandi' => 'hashed',
            'email_verified_at' => 'datetime',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'mfa_last_used_window' => 'integer',
            'terhubung_dengan' => 'array',
            'is_wali_kelas' => 'boolean',
            'aktif' => 'boolean',
            'terakhir_masuk' => 'datetime',
            'force_password_change' => 'boolean',
            'sandi_awal_diterbitkan_at' => 'datetime',
            'qr_card_version' => 'integer',
            'printed_version' => 'integer',
            'printed_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();
        static::saving(function ($model) {
            if ($model->tenant_id !== null) {
                $model->tenant_owned = true;
            }
        });
        static::creating(function ($model) {
            if (! $model->uuid) {
                $model->uuid = Str::uuid();
            }
            if (empty($model->tenant_id) && TenantContext::check()) {
                $model->tenant_id = TenantContext::id();
            }
            if ($model->tenant_id !== null) {
                $model->tenant_owned = true;
            }
        });
    }

    public function scopeForSchool(Builder $query): Builder
    {
        if (TenantContext::check()) {
            return $query->where('users.tenant_id', TenantContext::id());
        }
        if (config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereNull('users.tenant_id')->where('users.tenant_owned', false);
    }

    /**
     * Parameter rute yang bukan UUID valid tidak boleh sampai ke query.
     * Pada PostgreSQL kolom `uuid` menolak string seperti "1" dengan
     * SQLSTATE 22P02 dan transaksi menjadi aborted; hasilnya 500, bukan 404.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        if (($field ?? $this->getRouteKeyName()) === 'uuid' && ! Str::isUuid((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function getAuthPassword()
    {
        return $this->kata_sandi;
    }

    public function hasMfaEnabled(): bool
    {
        return $this->mfa_confirmed_at !== null && filled($this->mfa_secret);
    }

    public function isMfaAllowed(): bool
    {
        $allowed = (array) config('simantap.mfa_allowed_roles', ['super_admin', 'admin']);

        return in_array($this->peran, $allowed, true) || $this->isMfaEnforced();
    }

    public function isMfaEnforced(): bool
    {
        $enforced = (array) config('simantap.mfa_enforced_roles', ['super_admin']);

        return in_array($this->peran, $enforced, true);
    }

    public function fotoUrl(): ?string
    {
        $path = trim((string) ($this->foto ?? ''));
        if ($path === '' || empty($this->uuid)) {
            return null;
        }

        return route('media.pegawai.foto', ['user' => $this->uuid]);
    }

    /** @return HasMany<Siswa, $this> */
    public function siswa(): HasMany
    {
        return $this->hasMany(Siswa::class, 'guru_id');
    }

    public function materi()
    {
        return $this->hasMany(Materi::class, 'guru_id');
    }

    public function kuis()
    {
        return $this->hasMany(Kuis::class, 'guru_id');
    }

    public function presensiPegawai()
    {
        return $this->hasMany(PresensiPegawai::class, 'user_id');
    }

    /** @return HasOne<PengaturanGuru, $this> */
    public function pengaturanGuru(): HasOne
    {
        return $this->hasOne(PengaturanGuru::class, 'guru_id');
    }

    public function ringkasanGuru()
    {
        return $this->hasOne(RingkasanGuru::class, 'guru_id');
    }

    public function rombelDiampu()
    {
        return $this->hasMany(Rombel::class, 'guru_id');
    }

    /**
     * Tentukan apakah akun guru berstatus Wali Kelas.
     *
     * Prioritas sumber kebenaran:
     *  1. Override eksplisit kolom `users.is_wali_kelas` (true/false).
     *  2. Relasi otoritatif `rombel.guru_id` pada sekolah/tenant yang sama.
     *  3. Fallback aman untuk data siswa aktif yang belum tertaut ke `rombel_id`
     *     (konsisten dengan `IzinPresensiController::siswaWali()`).
     */
    public function isWaliKelas(): bool
    {
        if ($this->peran !== 'guru') {
            return false;
        }

        if (array_key_exists('is_wali_kelas', $this->attributes) && $this->attributes['is_wali_kelas'] !== null) {
            return (bool) $this->is_wali_kelas;
        }

        $tenantId = $this->tenant_id;

        $punyaRombel = Rombel::query()
            ->where('guru_id', $this->id)
            ->when($tenantId !== null, fn (Builder $q) => $q->where('tenant_id', $tenantId))
            ->exists();

        if ($punyaRombel) {
            return true;
        }

        return Siswa::query()
            ->where('aktif', true)
            ->whereNull('archived_at')
            ->whereNull('rombel_id')
            ->where('guru_id', $this->id)
            ->when($tenantId !== null, fn (Builder $q) => $q->where('tenant_id', $tenantId))
            ->exists();
    }
}
