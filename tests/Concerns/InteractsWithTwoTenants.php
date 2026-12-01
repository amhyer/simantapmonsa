<?php

namespace Tests\Concerns;

use App\Models\JadwalPelajaran;
use App\Models\MataPelajaran;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Support\Str;

trait InteractsWithTwoTenants
{
    /** @var array<string, mixed> */
    protected array $tenantA = [];

    /** @var array<string, mixed> */
    protected array $tenantB = [];

    protected function setUpTwoTenants(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);

        $this->tenantA = $this->createTenantFixture('A', 'sdn-isolasi-a', '40310001');
        $this->tenantB = $this->createTenantFixture('B', 'sdn-isolasi-b', '40310002');

        TenantContext::clear();
    }

    protected function tearDownTwoTenants(): void
    {
        TenantContext::clear();
    }

    /**
     * @return array{
     *     tenant: Tenant,
     *     admin: User,
     *     guru: User,
     *     siswa: Siswa,
     *     siswaAccount: User,
     *     semester: Semester,
     *     mapel: MataPelajaran,
     *     rombel: Rombel,
     *     jadwal: JadwalPelajaran
     * }
     */
    protected function createTenantFixture(string $suffix, string $subdomain, string $npsn): array
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => "SDN Isolasi {$suffix}",
            'subdomain' => $subdomain,
            'paket' => 'standar',
            'aktif' => true,
            'tgl_kedaluwarsa' => now()->addYear()->toDateString(),
            'meta' => ['jenjang' => 'SD'],
        ]);

        TenantContext::set($tenant->id);

        $admin = User::factory()->admin()->create([
            'tenant_id' => $tenant->id,
            'nama_pengguna' => strtolower("admin_iso_{$suffix}"),
            'email' => strtolower("admin.iso.{$suffix}@example.test"),
            'nama_lengkap' => "Admin Sekolah {$suffix}",
        ]);

        $guru = User::factory()->guru()->create([
            'tenant_id' => $tenant->id,
            'nama_pengguna' => strtolower("guru_iso_{$suffix}"),
            'email' => strtolower("guru.iso.{$suffix}@example.test"),
            'nama_lengkap' => "Guru Sekolah {$suffix}",
        ]);

        $semester = Semester::create([
            'tenant_id' => $tenant->id,
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $mapel = MataPelajaran::create([
            'tenant_id' => $tenant->id,
            'nama' => "Matematika {$suffix}",
            'kode' => "MTK{$suffix}",
            'aktif' => true,
        ]);

        $rombel = Rombel::create([
            'tenant_id' => $tenant->id,
            'dapodik_id' => "RB-{$suffix}-6A",
            'semester_id' => $semester->id,
            'nama_rombel' => '6A',
            'tingkat' => '6',
            'guru_id' => $guru->id,
            'wali_kelas_id' => $guru->id,
        ]);

        $nis = "NIS{$suffix}001";
        $siswa = Siswa::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'rombel_id' => $rombel->id,
            'semester_id' => $semester->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => $nis,
            'nama_peserta_didik' => "Siswa Isolasi {$suffix}",
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'aktif' => true,
        ]);

        $siswaAccount = User::factory()->siswa()->create([
            'tenant_id' => $tenant->id,
            'nama_pengguna' => $nis,
            'email' => strtolower("siswa.iso.{$suffix}@example.test"),
            'nama_lengkap' => $siswa->nama_peserta_didik,
        ]);

        $jadwal = JadwalPelajaran::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'rombel_id' => $rombel->id,
            'kelas' => '6A',
            'mata_pelajaran' => $mapel->nama,
            'hari' => 'Senin',
            'jam_mulai' => '07:00',
            'jam_selesai' => '09:00',
            'ruangan' => "Ruang {$suffix}",
        ]);

        return compact('tenant', 'admin', 'guru', 'siswa', 'siswaAccount', 'semester', 'mapel', 'rombel', 'jadwal');
    }
}
