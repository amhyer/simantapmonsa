<?php

namespace App\Models;

use App\Modules\Tenant\Traits\BelongsToTenant;
use App\Services\SemesterAktifService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $tenant_id
 * @property int|null $semester_id
 * @property string $nama_rombel
 * @property int|string|null $tingkat
 * @property int|null $guru_id
 * @property bool $kunci_input_rapor
 * @property int $siswa_count
 * @property-read User|null $guru
 */
class Rombel extends Model
{
    use BelongsToTenant;

    protected $table = 'rombel';

    protected $fillable = [
        'tenant_id', 'dapodik_id', 'semester_id', 'nama_rombel', 'tingkat', 'kurikulum', 'jenis_rombel', 'guru_id', 'kunci_input_rapor',
    ];

    protected function casts(): array
    {
        return [
            'kunci_input_rapor' => 'boolean',
        ];
    }

    public static function apakahTerkunciGlobal(): bool
    {
        $sekolah = SekolahSettings::first();
        if ($sekolah && is_array($sekolah->pengaturan) && array_key_exists('kunci_input_rapor_global', $sekolah->pengaturan)) {
            return (bool) $sekolah->pengaturan['kunci_input_rapor_global'];
        }

        $activeSemesterId = app(SemesterAktifService::class)->currentId();
        $scope = static::query();
        if ($activeSemesterId !== null) {
            $scope->where(function ($q) use ($activeSemesterId) {
                $q->where('semester_id', $activeSemesterId)->orWhereNull('semester_id');
            });
        }

        return (clone $scope)->exists() && ! (clone $scope)->where('kunci_input_rapor', false)->exists();
    }

    public static function apakahTerkunciUntukKelas(?string $kelas): bool
    {
        if (static::apakahTerkunciGlobal()) {
            return true;
        }

        if ($kelas === null || trim($kelas) === '') {
            return false;
        }

        return static::lockedClasses([$kelas])->exists();
    }

    /** @param list<string> $classes */
    public static function firstLockedClass(array $classes): ?string
    {
        if (! $classes) {
            return null;
        }

        return static::apakahTerkunciGlobal()
            ? $classes[0]
            : static::lockedClasses($classes)->value('nama_rombel');
    }

    private static function lockedClasses(array $classes): Builder
    {
        $query = static::whereIn('nama_rombel', $classes)
            ->where('kunci_input_rapor', true);

        $activeSemesterId = app(SemesterAktifService::class)->currentId();
        if ($activeSemesterId !== null) {
            $query->where(function ($q) use ($activeSemesterId) {
                $q->where('semester_id', $activeSemesterId)->orWhereNull('semester_id');
            });
        }

        return $query;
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

    /** @return HasMany<Siswa, $this> */
    public function siswa(): HasMany
    {
        return $this->hasMany(Siswa::class, 'rombel_id');
    }

    public function jadwalPelajaran()
    {
        return $this->hasMany(JadwalPelajaran::class);
    }
}
