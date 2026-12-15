<?php

namespace Tests\Feature;

use App\Models\Aktivitas;
use App\Models\Catatan;
use App\Models\CatatanWali;
use App\Models\DapodikConfig;
use App\Models\DapodikImportLog;
use App\Models\HasilKuis;
use App\Models\Kebiasaan;
use App\Models\KehadiranMapel;
use App\Models\Kelulusan;
use App\Models\MenuUsageDaily;
use App\Models\NilaiKokurikuler;
use App\Models\P5Kelompok;
use App\Models\P5NilaiSubelemen;
use App\Models\P5Penilaian;
use App\Models\P5Projek;
use App\Models\P5TargetCapaian;
use App\Models\SikapSiswa;
use App\Models\Siswa;
use App\Models\SiswaBelajar;
use App\Models\StatusNilai;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantMassAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function buatTenant(string $npsn, string $subdomain): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$npsn,
            'subdomain' => $subdomain,
            'aktif' => true,
        ]);
    }

    private function dataCatatan(Tenant $tenant): array
    {
        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);
        $siswa = Siswa::factory()->forGuru($guru)->create(['tenant_id' => $tenant->id]);

        return [
            'guru' => $guru,
            'siswa' => $siswa,
        ];
    }

    public function test_tenant_id_tidak_bisa_dipindahkan_lewat_create_atau_update(): void
    {
        $sekolahA = $this->buatTenant('50100001', 'sekolah-a');
        $sekolahB = $this->buatTenant('50100002', 'sekolah-b');
        $data = $this->dataCatatan($sekolahA);

        TenantContext::run($sekolahA->id, function () use ($sekolahA, $sekolahB, $data): void {
            $catatan = Catatan::create([
                'tenant_id' => $sekolahB->id,
                'guru_id' => $data['guru']->id,
                'siswa_id' => $data['siswa']->id,
                'nama_guru' => $data['guru']->nama_lengkap,
                'nama_siswa' => $data['siswa']->nama_peserta_didik,
                'tanggal' => now()->toDateString(),
                'jenis' => 'umum',
                'catatan' => 'Catatan aman',
            ]);

            $this->assertSame($sekolahA->id, (int) $catatan->tenant_id);

            $catatan->update(['tenant_id' => $sekolahB->id]);

            $this->assertSame($sekolahA->id, (int) $catatan->fresh()->tenant_id);
        });
    }

    public function test_aktivitas_tidak_bisa_dipindahkan_lewat_create_atau_update(): void
    {
        $sekolahA = $this->buatTenant('50100003', 'sekolah-c');
        $sekolahB = $this->buatTenant('50100004', 'sekolah-d');
        $guru = User::factory()->guru()->create(['tenant_id' => $sekolahA->id]);

        TenantContext::run($sekolahA->id, function () use ($sekolahA, $sekolahB, $guru): void {
            $aktivitas = Aktivitas::create([
                'tenant_id' => $sekolahB->id,
                'guru_id' => $guru->id,
                'nama_guru' => $guru->nama_lengkap,
                'jenis' => 'ubah',
                'judul' => 'Uji isolasi',
            ]);

            $this->assertSame($sekolahA->id, (int) $aktivitas->tenant_id);

            $aktivitas->update(['tenant_id' => $sekolahB->id]);

            $this->assertSame($sekolahA->id, (int) $aktivitas->fresh()->tenant_id);
        });
    }

    public function test_tenant_id_eksplisit_tetap_bisa_diisi_di_luar_konteks(): void
    {
        $sekolah = $this->buatTenant('50100005', 'sekolah-e');
        $data = $this->dataCatatan($sekolah);

        // Job/command/seed boleh menentukan sekolah secara eksplisit saat tidak
        // ada TenantContext aktif.
        $catatan = Catatan::create([
            'tenant_id' => $sekolah->id,
            'guru_id' => $data['guru']->id,
            'siswa_id' => $data['siswa']->id,
            'nama_guru' => $data['guru']->nama_lengkap,
            'nama_siswa' => $data['siswa']->nama_peserta_didik,
            'tanggal' => now()->toDateString(),
            'jenis' => 'umum',
            'catatan' => 'Dibuat di luar konteks',
        ]);

        $this->assertSame($sekolah->id, (int) $catatan->tenant_id);
    }

    public function test_model_tanpa_kebutuhan_mass_assignment_tidak_lagi_memuat_tenant_id(): void
    {
        $models = [
            CatatanWali::class,
            DapodikConfig::class,
            DapodikImportLog::class,
            HasilKuis::class,
            Kebiasaan::class,
            KehadiranMapel::class,
            Kelulusan::class,
            MenuUsageDaily::class,
            NilaiKokurikuler::class,
            P5Kelompok::class,
            P5NilaiSubelemen::class,
            P5Penilaian::class,
            P5Projek::class,
            P5TargetCapaian::class,
            SikapSiswa::class,
            SiswaBelajar::class,
            StatusNilai::class,
        ];

        foreach ($models as $model) {
            $this->assertNotContains(
                'tenant_id',
                (new $model)->getFillable(),
                $model.' seharusnya tidak lagi mengizinkan mass assignment tenant_id.',
            );
        }
    }
}
