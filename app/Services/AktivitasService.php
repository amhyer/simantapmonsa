<?php

namespace App\Services;

use App\Models\Aktivitas;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Support\Str;

class AktivitasService
{
    public static function log(
        string $jenis,
        ?string $judul = null,
        ?string $deskripsi = null,
        ?string $tabel = null,
        $recordId = null,
        $dataLama = null,
        $dataBaru = null,
    ): ?Aktivitas {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        if ($user->tenant_id === null
            && ($user->tenant_owned || config('simantap.multi_tenant_enabled', false) || Tenant::hasAnyTenant())) {
            // Jangan membuat log tanpa pemilik ketika akun belum terhubung ke sekolah.
            return null;
        }

        return TenantContext::run($user->tenant_id === null ? null : (int) $user->tenant_id, fn () => Aktivitas::create([
            // Login terjadi sebelum middleware bisa mengenali akun; sumbernya akun terautentikasi.
            'tenant_id' => $user->tenant_id,
            'uuid' => Str::uuid(),
            'guru_id' => $user->id,
            'nama_guru' => $user->nama_lengkap,
            'jenis' => $jenis,
            'judul' => $judul,
            'deskripsi' => $deskripsi,
            'tabel_terkait' => $tabel,
            'record_id' => $recordId,
            'data_lama' => $dataLama,
            'data_baru' => $dataBaru,
        ]));
    }

    public static function login(?string $detail = null): ?Aktivitas
    {
        return self::log(
            jenis: 'login',
            judul: 'Login',
            deskripsi: $detail ?? 'Berhasil login ke sistem',
            tabel: 'users',
            recordId: auth()->id(),
        );
    }

    public static function tambah(string $judul, ?string $deskripsi = null, ?string $tabel = null, $recordId = null, $dataBaru = null): ?Aktivitas
    {
        return self::log('tambah', $judul, $deskripsi, $tabel, $recordId, null, $dataBaru);
    }

    public static function ubah(string $judul, ?string $deskripsi = null, ?string $tabel = null, $recordId = null, $dataLama = null, $dataBaru = null): ?Aktivitas
    {
        return self::log('ubah', $judul, $deskripsi, $tabel, $recordId, $dataLama, $dataBaru);
    }

    public static function hapus(string $judul, ?string $deskripsi = null, ?string $tabel = null, $recordId = null, $dataLama = null): ?Aktivitas
    {
        return self::log('hapus', $judul, $deskripsi, $tabel, $recordId, $dataLama, null);
    }

    public static function lihat(string $judul, ?string $deskripsi = null, ?string $tabel = null, $recordId = null): ?Aktivitas
    {
        return self::log('lihat', $judul, $deskripsi, $tabel, $recordId);
    }

    /**
     * Catat jejak audit tindakan Super Admin secara eksplisit (lintas sekolah / otoritas pusat).
     */
    public static function auditPlatform(
        string $judul,
        ?string $deskripsi = null,
        ?int $tenantId = null,
        ?string $tabel = null,
        $recordId = null,
    ): ?Aktivitas {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return Aktivitas::withoutEvents(fn () => Aktivitas::withoutGlobalScope('schoolOwnership')->create([
            'tenant_id' => $tenantId,
            'uuid' => (string) Str::uuid(),
            'guru_id' => $user->id,
            'nama_guru' => $user->nama_lengkap ?: 'Super Admin',
            'jenis' => 'ubah',
            'judul' => $judul,
            'deskripsi' => $deskripsi,
            'tabel_terkait' => $tabel,
            'record_id' => $recordId,
        ]));
    }
}
