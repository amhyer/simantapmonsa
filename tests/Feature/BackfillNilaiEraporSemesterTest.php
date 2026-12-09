<?php

namespace Tests\Feature;

use App\Models\NilaiErapot;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Scopes\TenantScope;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BackfillNilaiEraporSemesterTest extends TestCase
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

    private function createGuru(int $tenantId, string $username): User
    {
        return User::create([
            'tenant_id' => $tenantId,
            'nama_lengkap' => 'Guru '.$username,
            'nama_pengguna' => $username,
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'guru',
            'aktif' => true,
            'force_password_change' => false,
            'kelas_mata_pelajaran' => '4A',
        ]);
    }

    public function test_backfill_mode_laporan_dan_terapkan_menghormati_isolasi_tenant(): void
    {
        $tenantA = $this->createTenant('40330001', 'sdn-bf-a');
        $tenantB = $this->createTenant('40330002', 'sdn-bf-b');
        $guruA = $this->createGuru($tenantA->id, 'guru_bf_a');
        $guruB = $this->createGuru($tenantB->id, 'guru_bf_b');

        $semA = TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));
        $semB = TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20251', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'ganjil',
        ]));

        $siswaA = TenantContext::run($tenantA->id, fn () => Siswa::create([
            'guru_id' => $guruA->id, 'semester_id' => $semA->id,
            'nama_peserta_didik' => 'Siswa A', 'nis' => '3001', 'nisn' => '0033003301',
            'jenis_kelamin' => 'L', 'kelas' => '4A', 'aktif' => true,
        ]));
        $siswaB = TenantContext::run($tenantB->id, fn () => Siswa::create([
            'guru_id' => $guruB->id, 'semester_id' => $semB->id,
            'nama_peserta_didik' => 'Siswa B', 'nis' => '3002', 'nisn' => '0033003302',
            'jenis_kelamin' => 'P', 'kelas' => '4A', 'aktif' => true,
        ]));

        // Simulasikan baris lama tanpa semester_id (lewat DB::table agar tidak kena hook saving)
        $idA = DB::table('nilai_erapor')->insertGetId([
            'uuid' => '11111111-1111-4111-8111-111111111111',
            'tenant_id' => $tenantA->id,
            'siswa_id' => $siswaA->id,
            'guru_id' => $guruA->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '4A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2025/2026',
            'semester_id' => null,
            'nilai_akhir' => 85,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $idB = DB::table('nilai_erapor')->insertGetId([
            'uuid' => '22222222-2222-4222-8222-222222222222',
            'tenant_id' => $tenantB->id,
            'siswa_id' => $siswaB->id,
            'guru_id' => $guruB->id,
            'mata_pelajaran' => 'Matematika',
            'kelas' => '4A',
            'semester' => 'Ganjil',
            'tahun_ajaran' => '2025/2026',
            'semester_id' => null,
            'nilai_akhir' => 90,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // Baris yatim (tahun ajaran belum ada di semesters)
        $idOrphan = DB::table('nilai_erapor')->insertGetId([
            'uuid' => '33333333-3333-4333-8333-333333333333',
            'tenant_id' => $tenantA->id,
            'siswa_id' => $siswaA->id,
            'guru_id' => $guruA->id,
            'mata_pelajaran' => 'IPAS',
            'kelas' => '4A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2021/2022',
            'semester_id' => null,
            'nilai_akhir' => 80,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Mode laporan (dry-run): tidak mengubah database
        $this->artisan('simantap:backfill-nilai-erapor-semester')
            ->expectsOutputToContain('Mode: LAPORAN (dry-run)')
            ->expectsOutputToContain('Cocok dengan tabel semesters               : 2')
            ->expectsOutputToContain('Tidak cocok (yatim / format tidak sesuai)  : 1')
            ->assertExitCode(0);

        $this->assertNull(DB::table('nilai_erapor')->where('id', $idA)->value('semester_id'));
        $this->assertNull(DB::table('nilai_erapor')->where('id', $idB)->value('semester_id'));

        // 2. Mode terapkan (--apply): mengisi semester_id sesuai tenant masing-masing
        $this->artisan('simantap:backfill-nilai-erapor-semester --apply')
            ->expectsOutputToContain('Mode: TERAPKAN (--apply)')
            ->expectsOutputToContain('Berhasil diperbarui                        : 2')
            ->assertExitCode(0);

        $this->assertSame($semA->id, (int) DB::table('nilai_erapor')->where('id', $idA)->value('semester_id'));
        $this->assertSame($semB->id, (int) DB::table('nilai_erapor')->where('id', $idB)->value('semester_id'));
        $this->assertNull(DB::table('nilai_erapor')->where('id', $idOrphan)->value('semester_id'));
    }

    public function test_simpan_nilai_erapor_baru_otomatis_mengisi_semester_id(): void
    {
        $tenant = $this->createTenant('40330003', 'sdn-bf-auto');
        $guru = $this->createGuru($tenant->id, 'guru_bf_auto');

        $sem = TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));
        $siswa = TenantContext::run($tenant->id, fn () => Siswa::create([
            'guru_id' => $guru->id, 'semester_id' => $sem->id,
            'nama_peserta_didik' => 'Siswa Auto', 'nis' => '3003', 'nisn' => '0033003303',
            'jenis_kelamin' => 'L', 'kelas' => '4A', 'aktif' => true,
        ]));

        $nilai = TenantContext::run($tenant->id, fn () => NilaiErapot::create([
            'siswa_id' => $siswa->id,
            'guru_id' => $guru->id,
            'mata_pelajaran' => 'Bahasa Indonesia',
            'kelas' => '4A',
            'semester' => 'Genap',
            'tahun_ajaran' => '2025/2026',
            'nilai_akhir' => 88,
        ]));

        $this->assertSame($sem->id, $nilai->semester_id);
        $this->assertSame($sem->id, NilaiErapot::withoutGlobalScope(TenantScope::class)->whereKey($nilai->id)->value('semester_id'));
    }

    public function test_halaman_nilai_erapor_menampilkan_banner_baca_saja_saat_semester_ditutup(): void
    {
        $tenant = $this->createTenant('40330004', 'sdn-bf-ui');
        $admin = User::create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin UI',
            'nama_pengguna' => 'admin_bf_ui',
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => 'admin',
            'aktif' => true,
            'force_password_change' => false,
        ]);
        $guru = $this->createGuru($tenant->id, 'guru_bf_ui');

        $sem = TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        $service = app(SemesterAktifService::class);
        $service->activate($sem, SemesterAktifService::SUMBER_MANUAL);
        $service->close($sem, $admin);

        $this->actingAs($guru)
            ->get(route('guru.nilai-erapor.index'))
            ->assertOk()
            ->assertSee('Mode Baca-Saja:');
    }
}
