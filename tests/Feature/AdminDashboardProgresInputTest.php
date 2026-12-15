<?php

namespace Tests\Feature;

use App\Models\NilaiErapot;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kartu "Progres Input Data" di Dasbor Sekolah (admin.dashboard).
 *
 * Mode multi-sekolah  → $inputProgress  (AdminTenantDashboardService)
 * Mode sekolah tunggal → $rekapGuru     (DashboardController::admin)
 * Keduanya memakai satu sumber: App\Services\Admin\InputProgressService.
 */
class AdminDashboardProgresInputTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    private function school(string $name, string $npsn): Tenant
    {
        return Tenant::create([
            'uuid' => Str::uuid(),
            'nama_sekolah' => $name,
            'npsn' => $npsn,
            'subdomain' => 'progres-'.$npsn,
            'aktif' => true,
        ]);
    }

    public function test_dasbor_multi_sekolah_menampilkan_progres_input_data_terisolasi(): void
    {
        Cache::flush();
        config(['simantap.multi_tenant_enabled' => true]);

        $a = $this->school('Sekolah Progres A', '88880001');
        $b = $this->school('Sekolah Progres B', '88880002');

        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        // Dua guru aktif di A; guru di sekolah B & guru nonaktif di A
        // TIDAK boleh ikut terhitung.
        $guruA1 = User::factory()->guru()->create(['tenant_id' => $a->id]);
        User::factory()->guru()->create(['tenant_id' => $a->id]);
        User::factory()->guru()->create(['tenant_id' => $a->id, 'aktif' => false]);
        User::factory()->guru()->create(['tenant_id' => $b->id]);

        TenantContext::run($a->id, function () use ($guruA1) {
            $siswa = Siswa::create([
                'guru_id' => $guruA1->id,
                'nis' => 'PRG-001',
                'nama_peserta_didik' => 'Siswa Progres',
                'kelas' => '1',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            NilaiErapot::create([
                'siswa_id' => $siswa->id,
                'guru_id' => $guruA1->id,
                'mata_pelajaran' => 'Matematika',
                'kelas' => '1',
                'semester' => 'Ganjil',
                'tahun_ajaran' => '2026/2027',
                'nilai_akhir' => 85,
                'predikat' => 'B',
            ]);
        });

        $this->actingAs($adminA)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('admin.dashboard-tenant')
            ->assertViewHas('inputProgress', function (array $ip): bool {
                // total HANYA guru aktif sekolah A (2), bukan termasuk
                // guru nonaktif A maupun guru sekolah B.
                if ($ip['total'] !== 2) {
                    return false;
                }

                // Urutan item: 0 siswa, 1 materi, 2 kuis, 3 nilai, 4 e-Rapor.
                $siswaItem = $ip['item'][0];
                $eraporItem = $ip['item'][4];

                // Data siswa terisi 1/2 = 50%, Isi e-Rapor 1/2 = 50%;
                // sisanya 0 → rata-rata (50+0+0+0+50)/5 = 20%.
                return $siswaItem['label'] === 'Data siswa terisi'
                    && $siswaItem['done'] === 1
                    && $eraporItem['label'] === 'Isi e-Rapor'
                    && $eraporItem['done'] === 1
                    && $ip['percent'] === 20;
            })
            ->assertSee('Progres Input Data')
            ->assertSee('Isi e-Rapor')
            ->assertSee('2 guru aktif')
            ->assertSee('Rincian per Guru');
    }

    public function test_dasbor_sekolah_tunggal_menampilkan_progres_input_data(): void
    {
        Cache::flush();
        config(['simantap.multi_tenant_enabled' => false]);

        $admin = User::factory()->admin()->create();
        $guruA = User::factory()->guru()->create();
        User::factory()->guru()->create();

        $siswa = Siswa::create([
            'guru_id' => $guruA->id,
            'nis' => 'PRG-S-001',
            'nama_peserta_didik' => 'Siswa Tunggal',
            'kelas' => '2',
            'jenis_kelamin' => 'P',
            'aktif' => true,
        ]);

        NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guruA->id,
            'mata_pelajaran' => 'Bahasa Indonesia',
            'kelas' => '2',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2026/2027',
            'nilai_akhir' => 90,
            'predikat' => 'A',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('admin.dashboard')
            ->assertViewHas('rekapGuru', function (array $r): bool {
                return $r['total'] === 2
                    && ($r['percent'] ?? null) === 20
                    && $r['item'][0]['done'] === 1
                    && $r['item'][4]['done'] === 1;
            })
            ->assertSee('Progres Input Data')
            ->assertSee('Isi e-Rapor')
            ->assertSee('Rincian per Guru');
    }
}
