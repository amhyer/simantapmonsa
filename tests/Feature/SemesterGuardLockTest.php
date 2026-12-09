<?php

namespace Tests\Feature;

use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\SemesterAktifService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SemesterGuardLockTest extends TestCase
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

    private function createUser(int $tenantId, string $peran, string $username): User
    {
        return User::create([
            'tenant_id' => $tenantId,
            'nama_lengkap' => ucfirst($peran).' '.$username,
            'nama_pengguna' => $username,
            'kata_sandi' => Hash::make('SandiKuat#2026!'),
            'peran' => $peran,
            'aktif' => true,
            'force_password_change' => false,
            'kelas_mata_pelajaran' => $peran === 'guru' ? '4A' : null,
        ]);
    }

    public function test_tutup_dan_buka_kembali_semester_wajib_alasan_dan_tercatat_audit(): void
    {
        $tenant = $this->createTenant('40320001', 'sdn-lock-1');
        $admin = $this->createUser($tenant->id, 'admin', 'admin_lock_1');

        $semester = TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20251',
            'tahun_ajaran' => '2025/2026',
            'nama_semester' => 'ganjil',
        ]));

        // Tutup semester
        $this->actingAs($admin)
            ->post(route('admin.semester.close', $semester))
            ->assertRedirect(route('admin.semester.index'))
            ->assertSessionHas('success');

        $semester->refresh();
        $this->assertTrue($semester->isTerkunci());
        $this->assertSame($admin->id, (int) $semester->dikunci_oleh);

        // Buka kembali TANPA alasan ditolak validasi
        $this->actingAs($admin)
            ->post(route('admin.semester.reopen', $semester), ['alasan' => ''])
            ->assertSessionHasErrors('alasan');

        $semester->refresh();
        $this->assertTrue($semester->isTerkunci());

        // Buka kembali DENGAN alasan berhasil + tercatat di audit
        $this->actingAs($admin)
            ->post(route('admin.semester.reopen', $semester), [
                'alasan' => 'Revisi nilai susulan kelas 4A sesuai rapat dewan guru',
            ])
            ->assertRedirect(route('admin.semester.index'))
            ->assertSessionHas('success');

        $semester->refresh();
        $this->assertFalse($semester->isTerkunci());
        $this->assertSame('Revisi nilai susulan kelas 4A sesuai rapat dewan guru', $semester->alasan_buka_kunci);

        $this->assertDatabaseHas('aktivitas', [
            'jenis' => 'ubah',
            'judul' => 'Buka Kembali Semester',
            'tabel_terkait' => 'semester',
            'record_id' => $semester->id,
        ]);
    }

    public function test_semester_ditutup_menolak_tulis_nilai_dan_tetap_izinkan_baca(): void
    {
        $tenant = $this->createTenant('40320002', 'sdn-lock-2');
        $admin = $this->createUser($tenant->id, 'admin', 'admin_lock_2');
        $guru = $this->createUser($tenant->id, 'guru', 'guru_lock_2');

        $semester = TenantContext::run($tenant->id, fn () => Semester::create([
            'semester_id' => '20252',
            'tahun_ajaran' => '2025/2026',
            'nama_semester' => 'genap',
        ]));

        $siswa = TenantContext::run($tenant->id, fn () => Siswa::create([
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'nama_peserta_didik' => 'Siswa Terkunci',
            'nis' => '1001',
            'nisn' => '0011001101',
            'jenis_kelamin' => 'L',
            'kelas' => '4A',
            'aktif' => true,
        ]));

        $service = app(SemesterAktifService::class);
        $service->activate($semester, SemesterAktifService::SUMBER_MANUAL);
        $service->close($semester, $admin);

        // Jalur tulis AJAX (autoSave e-Rapor) ditolak HTTP 423
        $this->actingAs($guru)
            ->postJson(route('guru.nilai-erapor.auto-save'), [
                'siswa_id' => $siswa->id,
                'field' => 'formatif',
                'value' => 88,
                'kelas' => '4A',
                'mapel' => 'Matematika',
                'semester' => 'Genap',
                'tahun_ajaran' => '2025/2026',
            ])
            ->assertStatus(423)
            ->assertJson(['success' => false, 'locked' => true]);

        // Jalur tulis AJAX (InputNilai cepat) ditolak HTTP 423
        $this->actingAs($guru)
            ->postJson(route('guru.input-nilai.simpan'), [
                'jenis' => 'Tugas',
                'judul_penilaian' => 'Tugas 1',
                'nilai' => [['siswa_id' => $siswa->id, 'nilai' => 85]],
            ])
            ->assertStatus(423)
            ->assertJson(['success' => false, 'locked' => true]);

        // Jalur tulis form HTML (CatatanController) redirect dengan flash error
        $this->actingAs($guru)
            ->post(route('guru.catatan.store'), [
                'siswa_id' => $siswa->id,
                'tanggal' => '2026-05-01',
                'jenis' => 'umum',
                'catatan' => 'Catatan baru',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Jalur tulis TKA -> e-Rapor ditolak
        $this->actingAs($guru)
            ->post(route('guru.tka.integrasi-erapor.sync'), [
                'mata_pelajaran' => 'Matematika',
                'komponen_target' => 'sumatif',
                'semester' => 'Genap',
                'tahun_ajaran' => '2025/2026',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Jalur baca tetap berjalan normal (200)
        $this->actingAs($guru)
            ->get(route('guru.nilai.index'))
            ->assertOk();
    }

    public function test_kunci_semester_sekolah_a_tidak_memengaruhi_sekolah_b(): void
    {
        $tenantA = $this->createTenant('40320003', 'sdn-lock-a');
        $tenantB = $this->createTenant('40320004', 'sdn-lock-b');
        $adminA = $this->createUser($tenantA->id, 'admin', 'admin_lock_a');
        $guruB = $this->createUser($tenantB->id, 'guru', 'guru_lock_b');

        $semA = TenantContext::run($tenantA->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));
        $semB = TenantContext::run($tenantB->id, fn () => Semester::create([
            'semester_id' => '20252', 'tahun_ajaran' => '2025/2026', 'nama_semester' => 'genap',
        ]));

        $siswaB = TenantContext::run($tenantB->id, fn () => Siswa::create([
            'guru_id' => $guruB->id,
            'semester_id' => $semB->id,
            'nama_peserta_didik' => 'Siswa Sekolah B',
            'nis' => '2001',
            'nisn' => '0022002201',
            'jenis_kelamin' => 'P',
            'kelas' => '4A',
            'aktif' => true,
        ]));

        $service = app(SemesterAktifService::class);
        $service->activate($semA, SemesterAktifService::SUMBER_MANUAL);
        $service->close($semA, $adminA);
        $service->activate($semB, SemesterAktifService::SUMBER_MANUAL);

        // Sekolah B tetap dapat menulis catatan karena semester Sekolah B terbuka
        $this->actingAs($guruB)
            ->post(route('guru.catatan.store'), [
                'siswa_id' => $siswaB->id,
                'tanggal' => '2026-05-01',
                'jenis' => 'apresiasi',
                'catatan' => 'Siswa aktif berdiskusi',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');
    }
}
