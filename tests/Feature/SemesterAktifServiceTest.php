<?php

namespace Tests\Feature;

use App\Models\NilaiErapot;
use App\Models\Ptk;
use App\Models\Rombel;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Cetak\RaporCetakService;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class SemesterAktifServiceTest extends TestCase
{
    use RefreshDatabase;

    private function createTenant(string $npsn, string $slug): Tenant
    {
        return Tenant::create([
            'npsn' => $npsn,
            'nama_sekolah' => 'Sekolah '.$slug,
            'slug' => $slug,
            'subdomain' => $slug,
            'aktif' => true,
            'status' => 'active',
        ]);
    }

    public function test_fallback_ke_semester_terbaru_dan_aktivasi_manual_memengaruhi_semua_pembaca(): void
    {
        $tenant = $this->createTenant('40310001', 'sdn-smt-1');

        TenantContext::run($tenant->id, function () {
            $sLama = Semester::create([
                'semester_id' => '20251',
                'tahun_ajaran' => '2025/2026',
                'nama_semester' => 'ganjil',
            ]);
            $sBaru = Semester::create([
                'semester_id' => '20252',
                'tahun_ajaran' => '2025/2026',
                'nama_semester' => 'genap',
            ]);

            $service = app(SemesterAktifService::class);
            $cetak = app(RaporCetakService::class);

            // Sebelum diaktifkan manual: fallback ke semester_id terbaru (20252)
            $this->assertSame($sBaru->id, $service->current()?->id);
            $this->assertSame('2025/2026 (genap)', semesterAktifLabel());
            $this->assertSame('Genap', $cetak->periodeDefault()['semester']);

            // Aktifkan semester lama secara manual -> label, current(), dan periodeDefault() berubah serentak
            $service->activate($sLama, SemesterAktifService::SUMBER_MANUAL);

            $this->assertSame($sLama->id, $service->current()?->id);
            $this->assertSame('2025/2026 (ganjil)', semesterAktifLabel());
            $this->assertSame('Ganjil', $cetak->periodeDefault()['semester']);
        });
    }

    public function test_isolasi_semester_aktif_antar_dua_sekolah(): void
    {
        $tenantA = $this->createTenant('40310002', 'sdn-smt-a');
        $tenantB = $this->createTenant('40310003', 'sdn-smt-b');

        $service = app(SemesterAktifService::class);

        $semA1 = TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        $semB2 = TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        // Aktifkan Ganjil di Sekolah A dan Genap di Sekolah B
        $service->activate($semA1, SemesterAktifService::SUMBER_MANUAL);
        $service->activate($semB2, SemesterAktifService::SUMBER_MANUAL);

        $this->assertSame($semA1->id, $service->current($tenantA->id)?->id);
        $this->assertSame($semB2->id, $service->current($tenantB->id)?->id);

        TenantContext::run($tenantA->id, function () {
            $this->assertSame('2025/2026 (ganjil)', semesterAktifLabel());
        });
        TenantContext::run($tenantB->id, function () {
            $this->assertSame('2025/2026 (genap)', semesterAktifLabel());
        });
    }

    public function test_kunci_rombel_hanya_berlaku_pada_semester_aktif(): void
    {
        $tenant = $this->createTenant('40310004', 'sdn-smt-lock');

        TenantContext::run($tenant->id, function () {
            $sLama = Semester::create([
                'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
            ]);
            $sAktif = Semester::create([
                'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
            ]);

            // Rombel 4A di semester lama dikunci, di semester aktif terbuka
            Rombel::create([
                'dapodik_id' => 'rombel-4a-lama',
                'semester_id' => $sLama->id,
                'nama_rombel' => '4A',
                'tingkat' => '4',
                'kunci_input_rapor' => true,
            ]);
            Rombel::create([
                'dapodik_id' => 'rombel-4a-aktif',
                'semester_id' => $sAktif->id,
                'nama_rombel' => '4A',
                'tingkat' => '4',
                'kunci_input_rapor' => false,
            ]);

            $service = app(SemesterAktifService::class);
            $service->activate($sAktif, SemesterAktifService::SUMBER_MANUAL);
            $this->assertFalse(Rombel::apakahTerkunciUntukKelas('4A'));

            // Jika semester lama diaktifkan, rombel 4A terkunci
            $service->activate($sLama, SemesterAktifService::SUMBER_MANUAL);
            $this->assertTrue(Rombel::apakahTerkunciUntukKelas('4A'));
        });
    }

    public function test_tombol_aktifkan_di_semester_controller_memperbarui_semester_aktif(): void
    {
        $tenant = $this->createTenant('40310005', 'sdn-smt-http');

        $admin = User::create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Semester',
            'nama_pengguna' => 'admin_smt_http',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        $s1 = TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        $response = $this->actingAs($admin)
            ->post(route('admin.semester.activate', $s1));

        $response->assertRedirect(route('admin.semester.index'));
        $response->assertSessionHas('success');

        $this->assertSame($s1->id, app(SemesterAktifService::class)->currentId($tenant->id));
        $this->assertDatabaseHas('aktivitas', [
            'jenis' => 'ubah',
            'judul' => 'Aktivasi Semester Aktif',
            'tabel_terkait' => 'semester',
            'record_id' => $s1->id,
        ]);
    }

    public function test_ensure_initial_semester_for_tenant_membuat_awal_dan_idempoten(): void
    {
        $tenant = $this->createTenant('40310006', 'sdn-smt-init');
        $service = app(SemesterAktifService::class);

        $first = $service->ensureInitialSemesterForTenant($tenant->id);
        $this->assertNotNull($first);
        $this->assertSame($tenant->id, (int) $first->tenant_id);

        // Panggilan kedua mengembalikan semester yang sama tanpa menduplikasi
        $second = $service->ensureInitialSemesterForTenant($tenant->id);
        $this->assertSame($first->id, $second?->id);
        $this->assertSame(1, Semester::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count());
    }

    public function test_scope_siswa_menyertakan_siswa_aktif_dan_riwayat_nilai_erapor(): void
    {
        $tenant = $this->createTenant('40310007', 'sdn-smt-siswa');

        $guru = User::create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Guru Scope',
            'nama_pengguna' => 'guru_scope_smt',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        TenantContext::run($tenant->id, function () use ($guru): void {
            $sLama = Semester::create(['semester_id' => '20241', 'tahun_ajaran' => '2024/2025', 'nama_semester' => 'ganjil']);
            $sBaru = Semester::create(['semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil']);

            $siswaLama = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'nis' => 'SS-001',
                'nama_peserta_didik' => 'Siswa Riwayat',
                'kelas' => '5A',
                'jenis_kelamin' => 'L',
                'semester_id' => $sBaru->id,
                'aktif' => true,
            ]);
            Siswa::create([
                'uuid' => (string) Str::uuid(),
                'nis' => 'SS-002',
                'nama_peserta_didik' => 'Siswa Hanya Baru',
                'kelas' => '5A',
                'jenis_kelamin' => 'P',
                'semester_id' => $sBaru->id,
                'aktif' => true,
            ]);

            NilaiErapot::create([
                'uuid' => (string) Str::uuid(),
                'guru_id' => $guru->id,
                'siswa_id' => $siswaLama->id,
                'semester_id' => $sLama->id,
                'mata_pelajaran' => 'Matematika',
                'kelas' => '4A',
                'semester' => 'Ganjil',
                'tahun_ajaran' => '2024/2025',
                'nilai_akhir' => 85,
            ]);

            $ids = app(SemesterAktifService::class)
                ->scopeSiswa(Siswa::query(), $sLama->id)
                ->pluck('id')
                ->all();

            $this->assertSame([$siswaLama->id], $ids);
        });
    }

    public function test_ptk_for_active_semester_pakai_semester_aktif_dan_fallback_unik(): void
    {
        $tenant = $this->createTenant('40310008', 'sdn-smt-ptk');

        $guru = User::create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Guru Scope',
            'nama_pengguna' => 'guru_scope_smt',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
        ]);

        TenantContext::run($tenant->id, function (): void {
            $s0 = Semester::create(['semester_id' => '20232', 'tahun_ajaran' => '2023/2024', 'nama_semester' => 'genap']);
            $s1 = Semester::create(['semester_id' => '20241', 'tahun_ajaran' => '2024/2025', 'nama_semester' => 'ganjil']);
            $s2 = Semester::create(['semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil']);

            Ptk::create(['dapodik_id' => 'PTK-A', 'semester_id' => $s0->id, 'nama' => 'Budi Santoso', 'jenis_ptk' => 'Guru']);
            Ptk::create(['dapodik_id' => 'PTK-A', 'semester_id' => $s1->id, 'nama' => 'Budi Santoso', 'jenis_ptk' => 'Guru']);

            $service = app(SemesterAktifService::class);

            // Jalur langsung (semester s1 punya 1 data PTK)
            $langsung = $service->ptkForActiveSemester($s1->id);
            $this->assertCount(1, $langsung);

            // Jalur fallback (semester s2 belum punya PTK -> dedup 2 baris s0+s1 by dapodik_id jadi 1)
            $fallback = $service->ptkForActiveSemester($s2->id);
            $this->assertCount(1, $fallback);
            $this->assertSame('Budi Santoso', $fallback->first()->nama);
        });
    }

    public function test_current_periode_activate_if_newer_clear_if_active_dan_find_for_tenant(): void
    {
        $tenantA = $this->createTenant('40310009', 'sdn-smt-a9');
        $tenantB = $this->createTenant('40310010', 'sdn-smt-b9');
        $service = app(SemesterAktifService::class);

        $this->assertNull($service->currentPeriode($tenantA->id));

        $s20241 = TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20241', 'tahun_ajaran' => '2024/2025', 'nama_semester' => 'ganjil',
        ]));
        $s20252 = TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));
        $sTenantB = TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20261', 'tahun_ajaran' => '2026/2027', 'nama_semester' => 'ganjil',
        ]));

        // activate() menolak sumber tidak valid
        $this->expectException(InvalidArgumentException::class);
        try {
            $service->activate($s20241, 'sumber-palsu');
        } catch (InvalidArgumentException $e) {
            // Verifikasi activateIfNewer: naik ke lebih baru, tidak turun ke lebih lama
            $service->activate($s20241, SemesterAktifService::SUMBER_MANUAL);
            $naik = $service->activateIfNewer($s20252);
            $this->assertTrue($naik['activated']);

            $turun = $service->activateIfNewer($s20241);
            $this->assertFalse($turun['activated']);

            $periode = $service->currentPeriode($tenantA->id);
            $this->assertSame(['tahun_ajaran' => '2025/2026', 'semester' => 'Genap'], $periode);

            // findForTenant menghormati isolasi tenant
            $this->assertNotNull($service->findForTenant($s20252->id, $tenantA->id));
            $this->assertNull($service->findForTenant($sTenantB->id, $tenantA->id));

            // clearIfActive membersihkan pointer jika semester yang dihapus sedang aktif
            $service->clearIfActive($s20252);
            $this->assertNotNull($service->current($tenantA->id));

            throw $e;
        }
    }

    public function test_close_dan_reopen_memvalidasi_alasan_dan_mengunci_baris(): void
    {
        $tenant = $this->createTenant('40310011', 'sdn-smt-lock');
        $admin = User::create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Tutup',
            'nama_pengguna' => 'admin_tutup_smt',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);
        $this->actingAs($admin);

        TenantContext::run($tenant->id, function () use ($admin): void {
            $semester = Semester::create([
                'semester_id' => '20261', 'tahun_ajaran' => '2026/2027', 'nama_semester' => 'ganjil',
            ]);
            $service = app(SemesterAktifService::class);

            $closed = $service->close($semester, $admin);
            $this->assertTrue($closed->isTerkunci());

            try {
                $service->reopen($closed, $admin, '   ');
                $this->fail('Reopen dengan alasan kosong harus melempar InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }

            $reopened = $service->reopen($closed, $admin, 'Perbaikan nilai susulan');
            $this->assertFalse($reopened->isTerkunci());
            $this->assertSame('Perbaikan nilai susulan', $reopened->alasan_buka_kunci);
        });
    }
}
