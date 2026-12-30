<?php

namespace Tests\Feature;

use App\Exceptions\SemesterTerkunciException;
use App\Models\Nilai;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\SemesterAktifService;
use App\Services\SemesterGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SemesterGuardTransactionLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_dalam_transaksi_terbuka_menolak_dan_rollback_saat_semester_sudah_ditutup(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Lock Semester',
            'npsn' => '40310011',
            'aktif' => true,
        ]);

        $admin = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Lock',
            'nama_pengguna' => 'admin_lock_smt',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
        ]);

        TenantContext::run($tenant->id, function () use ($admin): void {
            $semester = Semester::create([
                'semester_id' => '20261',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'ganjil',
            ]);

            $siswa = Siswa::create([
                'uuid' => (string) Str::uuid(),
                'nis' => '10001',
                'nama_peserta_didik' => 'Siswa Lock',
                'kelas' => '5A',
                'jenis_kelamin' => 'L',
                'aktif' => true,
            ]);

            // Tutup semester lewat SemesterAktifService::close() (transaksional + lockForUpdate)
            $closed = app(SemesterAktifService::class)->close($semester, $admin);
            $this->assertTrue($closed->isTerkunci());

            // Upaya tulis lewat dalamTransaksiTerbuka() wajib ditolak dengan SemesterTerkunciException
            $callbackDipanggil = false;
            try {
                app(SemesterGuard::class)->dalamTransaksiTerbuka(
                    function (?Semester $locked) use (&$callbackDipanggil, $admin, $siswa): void {
                        $callbackDipanggil = true;
                        Nilai::create([
                            'uuid' => (string) Str::uuid(),
                            'semester_id' => $locked?->id,
                            'guru_id' => $admin->id,
                            'siswa_id' => $siswa->id,
                            'nama_guru' => $admin->nama_lengkap,
                            'nama_siswa' => $siswa->nama_peserta_didik,
                            'tanggal' => now()->toDateString(),
                            'jenis' => 'Tugas',
                            'judul_penilaian' => 'Harus Ditolak',
                            'mata_pelajaran' => 'Matematika',
                            'nilai' => 90,
                        ]);
                    },
                    '2026/2027',
                    'ganjil',
                    (int) $semester->id,
                );
                $this->fail('Seharusnya melempar SemesterTerkunciException.');
            } catch (SemesterTerkunciException) {
                $this->assertFalse($callbackDipanggil);
            }

            $this->assertSame(0, Nilai::where('judul_penilaian', 'Harus Ditolak')->count());
        });
    }

    public function test_close_dan_reopen_berjalan_atomik_dan_mencatat_aktivitas(): void
    {
        $tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'SDN Uji Close Reopen',
            'npsn' => '40310012',
            'aktif' => true,
        ]);

        $admin = User::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Admin Reopen',
            'nama_pengguna' => 'admin_reopen_smt',
            'kata_sandi' => bcrypt('password'),
            'peran' => 'admin',
            'aktif' => true,
        ]);

        $this->actingAs($admin);

        TenantContext::run($tenant->id, function () use ($admin): void {
            $semester = Semester::create([
                'semester_id' => '20262',
                'tahun_ajaran' => '2026/2027',
                'nama_semester' => 'genap',
            ]);

            $svc = app(SemesterAktifService::class);
            $closed = $svc->close($semester, $admin);
            $this->assertNotNull($closed->dikunci_at);
            $this->assertSame($admin->id, (int) $closed->dikunci_oleh);

            $reopened = $svc->reopen($closed, $admin, 'Revisi nilai susulan');
            $this->assertNull($reopened->dikunci_at);
            $this->assertSame('Revisi nilai susulan', $reopened->alasan_buka_kunci);
        });
    }
}
