<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\JadwalPelajaran;
use App\Models\Rombel;
use App\Models\SekolahSettings;
use App\Models\Semester;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use App\Services\Admin\AdminTenantDashboardService;
use App\Services\GoogleSheetsService;
use App\Services\Navigation\CommandPaletteService;
use App\Services\Tenant\TenantQuotaService;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class Batch1CatchClassALoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        TenantContext::clear();
        parent::tearDown();
    }

    private function buatTenant(string $npsn = '40399101'): Tenant
    {
        return Tenant::create([
            'uuid' => (string) Str::uuid(),
            'nama_sekolah' => 'UPT SPF SDN Uji Kelas A '.$npsn,
            'npsn' => $npsn,
            'subdomain' => 'sdn-kelas-a-'.$npsn,
            'paket' => 'standar',
            'aktif' => true,
            'status_pendaftaran' => 'disetujui',
            'email_verified_at' => now(),
        ]);
    }

    private function buatQueryExceptionDenganPii(): QueryException
    {
        $pdoException = new \PDOException('SQLSTATE[42P01]: Undefined table untuk Budi Rahasia NIS 99887766');
        $pdoException->errorInfo = ['42P01', 7, 'ERROR: relation does not exist'];

        return new QueryException(
            'pgsql',
            'select * from siswa where nama_peserta_didik = ? and nis = ?',
            ['Budi Rahasia', '99887766'],
            $pdoException,
        );
    }

    public function test_dashboard_ukuran_database_mencatat_log_ter_throttle_tanpa_pii_dan_kembali_null(): void
    {
        $tenant = $this->buatTenant('40399102');
        TenantContext::set($tenant->id);

        $exception = $this->buatQueryExceptionDenganPii();
        $realDb = DB::getFacadeRoot();
        Log::spy();

        try {
            DB::shouldReceive('getDriverName')->twice()->andThrow($exception);

            $controller = new class extends DashboardController
            {
                public function ujiUkuranDatabase(): ?int
                {
                    return $this->ukuranDatabase();
                }
            };

            $this->assertNull($controller->ujiUkuranDatabase());
            $this->assertNull($controller->ujiUkuranDatabase());

            Log::shouldHaveReceived('warning')
                ->once()
                ->withArgs(function (string $message, array $context) use ($tenant): bool {
                    $raw = (string) json_encode([$message, $context]);

                    return $message === 'Gagal mengukur ukuran database pada dasbor admin.'
                        && ($context['bagian'] ?? null) === 'ukuran_database'
                        && ($context['exception'] ?? null) === QueryException::class
                        && ($context['sqlstate'] ?? null) === '42P01'
                        && ($context['tenant_id'] ?? null) === $tenant->id
                        && ! str_contains($raw, 'Budi Rahasia')
                        && ! str_contains($raw, '99887766');
                });
        } finally {
            DB::swap($realDb);
        }
    }

    public function test_kehadiran_scan_google_sheets_error_tetap_sukses_dan_mencatat_log_ter_throttle_dengan_tenant(): void
    {
        config([
            'presensi.wajib_gps_scan_qr_pegawai' => false,
            'google.sheet_tabs.kehadiran' => 'Kehadiran',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-10-19 08:30:00', config('app.timezone')));

        $tenant = $this->buatTenant('40399103');
        TenantContext::set($tenant->id);

        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        $guru = User::factory()->guru()->create([
            'tenant_id' => $tenant->id,
            'nama_lengkap' => 'Guru Rahasia PII',
        ]);

        SekolahSettings::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $admin->id,
            'nama_sekolah' => $tenant->nama_sekolah,
            'npsn' => $tenant->npsn,
            'pengaturan' => [
                'google_sheet' => [
                    'terhubung' => true,
                    'spreadsheet_id' => 'spreadsheet-rahasia-xyz',
                ],
            ],
        ]);

        $semester = Semester::create([
            'tenant_id' => $tenant->id,
            'semester_id' => '20261',
            'tahun_ajaran' => '2026/2027',
            'nama_semester' => 'ganjil',
        ]);

        $rombel = Rombel::create([
            'tenant_id' => $tenant->id,
            'dapodik_id' => 'RB-KELAS-A-1',
            'semester_id' => $semester->id,
            'nama_rombel' => '6.A',
            'tingkat' => '6',
            'guru_id' => $guru->id,
        ]);

        $siswa = Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'rombel_id' => $rombel->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => '99887766',
            'nisn' => '0099887766',
            'nama_peserta_didik' => 'Budi Rahasia',
            'kelas' => '6.A',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
        ]);

        $jadwal = JadwalPelajaran::create([
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'semester_id' => $semester->id,
            'rombel_id' => $rombel->id,
            'kelas' => '6.A',
            'mata_pelajaran' => 'Matematika',
            'hari' => 'Senin',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
        ]);

        $this->actingAs($admin)->postJson(route('admin.presensi.kartu.bind', $siswa), [
            'qr_payload' => 'QR-KELAS-A-001',
        ])->assertOk();

        $this->app->bind(GoogleSheetsService::class, static function (): GoogleSheetsService {
            throw new \Error('Fatal Google SDK Budi Rahasia 99887766 spreadsheet-rahasia-xyz');
        });

        Log::spy();

        $this->actingAs($guru)->postJson(route('guru.kehadiran.scan', $jadwal), [
            'qr_payload' => 'QR-KELAS-A-001',
        ])->assertOk()->assertJsonPath('success', true);

        $this->actingAs($guru)->postJson(route('guru.kehadiran.scan', $jadwal), [
            'qr_payload' => 'QR-KELAS-A-001',
        ])->assertOk()->assertJsonPath('success', true);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($tenant): bool {
                $raw = (string) json_encode([$message, $context]);

                return $message === 'Gagal menyinkronkan scan kehadiran ke Google Sheets.'
                    && ($context['bagian'] ?? null) === 'scan_google_sheet'
                    && ($context['exception'] ?? null) === \Error::class
                    && ($context['tenant_id'] ?? null) === $tenant->id
                    && ! str_contains($raw, 'Budi Rahasia')
                    && ! str_contains($raw, '99887766')
                    && ! str_contains($raw, 'Guru Rahasia PII')
                    && ! str_contains($raw, 'spreadsheet-rahasia-xyz');
            });
    }

    public function test_admin_tenant_dashboard_loop_backup_mencatat_satu_log_ter_throttle_dengan_tenant(): void
    {
        $tenant = $this->buatTenant('40399104');
        config(['backup.disk' => 'backup_uji']);

        $backupDisk = Mockery::mock(Filesystem::class);
        $backupDisk->shouldReceive('files')
            ->once()
            ->with('backups/tenant-'.$tenant->id)
            ->andReturn([
                "backups/tenant-{$tenant->id}/b1.json",
                "backups/tenant-{$tenant->id}/b2.json",
                "backups/tenant-{$tenant->id}/b3.json",
            ]);
        $backupDisk->shouldReceive('size')
            ->times(3)
            ->andThrow(new \RuntimeException('Stat gagal untuk Budi Rahasia 99887766'));

        $localDisk = Storage::fake('local');
        $publicDisk = Storage::fake('public');

        Storage::shouldReceive('disk')
            ->with('backup_uji')
            ->andReturn($backupDisk);
        Storage::shouldReceive('disk')
            ->with('local')
            ->andReturn($localDisk);
        Storage::shouldReceive('disk')
            ->with('public')
            ->andReturn($publicDisk);

        Log::spy();

        $data = app(AdminTenantDashboardService::class)->build($tenant->id);

        $this->assertSame(3, $data['backupSummary']['count']);
        $this->assertSame(0.0, $data['backupSummary']['size_mb']);

        // Meskipun gagal pada 3 berkas di dalam foreach, throttle menahan log tetap 1 kali.
        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($tenant): bool {
                $raw = (string) json_encode([$message, $context]);

                return $message === 'Gagal membaca metadata berkas backup pada dasbor sekolah.'
                    && ($context['bagian'] ?? null) === 'backup_file_stat'
                    && ($context['exception'] ?? null) === \RuntimeException::class
                    && ($context['tenant_id'] ?? null) === $tenant->id
                    && ! str_contains($raw, 'Budi Rahasia')
                    && ! str_contains($raw, '99887766');
            });
    }

    public function test_command_palette_superadmin_tenants_gagal_tetap_aman_dan_mencatat_log_ter_throttle(): void
    {
        $this->buatTenant('40399105');
        $superAdmin = User::factory()->superAdmin()->create([
            'nama_lengkap' => 'Super Admin Rahasia PII',
        ]);

        Tenant::retrieved(static function (): void {
            throw new \RuntimeException('Kueri tenant gagal untuk Budi Rahasia 99887766');
        });

        try {
            Log::spy();
            $service = app(CommandPaletteService::class);

            $items1 = $service->itemsFor($superAdmin);
            $items2 = $service->itemsFor($superAdmin);

            $this->assertNotEmpty($items1);
            $this->assertSame(count($items1), count($items2));

            Log::shouldHaveReceived('warning')
                ->once()
                ->withArgs(function (string $message, array $context): bool {
                    $raw = (string) json_encode([$message, $context]);

                    return $message === 'Gagal memuat daftar sekolah pada Command Palette Super Admin.'
                        && ($context['bagian'] ?? null) === 'superadmin_tenants'
                        && ($context['exception'] ?? null) === \RuntimeException::class
                        && ($context['tenant_id'] ?? null) === null
                        && ! str_contains($raw, 'Budi Rahasia')
                        && ! str_contains($raw, '99887766')
                        && ! str_contains($raw, 'Super Admin Rahasia PII');
                });
        } finally {
            Tenant::flushEventListeners();
            Tenant::clearBootedModels();
        }
    }

    public function test_tenant_quota_storage_scan_direktori_dan_ukuran_berkas_mencatat_log_ter_throttle_per_bagian(): void
    {
        $tenant = $this->buatTenant('40399106');
        $guru = User::factory()->guru()->create(['tenant_id' => $tenant->id]);

        TenantContext::set($tenant->id);
        Siswa::create([
            'uuid' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'guru_id' => $guru->id,
            'nama_guru' => $guru->nama_lengkap,
            'nis' => '99887766',
            'nama_peserta_didik' => 'Budi Rahasia',
            'kelas' => '6A',
            'jenis_kelamin' => 'L',
            'foto' => 'foto-siswa/budi-rahasia-99887766.jpg',
            'aktif' => true,
        ]);
        TenantContext::clear();

        $dirException = new \RuntimeException('Gagal baca direktori tenant Budi Rahasia');
        $fileException = new \RuntimeException('Gagal ukur foto-siswa/budi-rahasia-99887766.jpg');

        $localDisk = Mockery::mock(Filesystem::class);
        $localDisk->shouldReceive('exists')
            ->with("elearning/tenant-{$tenant->id}")
            ->andReturn(true);
        $localDisk->shouldReceive('allFiles')
            ->with("elearning/tenant-{$tenant->id}")
            ->andThrow($dirException);
        $localDisk->shouldReceive('exists')
            ->with("tenants/{$tenant->id}")
            ->andReturn(true);
        $localDisk->shouldReceive('allFiles')
            ->with("tenants/{$tenant->id}")
            ->andThrow($dirException);
        $localDisk->shouldReceive('exists')
            ->with('foto-siswa/budi-rahasia-99887766.jpg')
            ->andReturn(true);
        $localDisk->shouldReceive('size')
            ->with('foto-siswa/budi-rahasia-99887766.jpg')
            ->andThrow($fileException);

        $publicDisk = Mockery::mock(Filesystem::class);
        $publicDisk->shouldReceive('exists')
            ->with("elearning/tenant-{$tenant->id}")
            ->andReturn(false);
        $publicDisk->shouldReceive('exists')
            ->with("tenants/{$tenant->id}")
            ->andReturn(false);
        $publicDisk->shouldReceive('exists')
            ->with('foto-siswa/budi-rahasia-99887766.jpg')
            ->andReturn(true);
        $publicDisk->shouldReceive('size')
            ->with('foto-siswa/budi-rahasia-99887766.jpg')
            ->andThrow($fileException);

        Storage::shouldReceive('disk')->with('local')->andReturn($localDisk);
        Storage::shouldReceive('disk')->with('public')->andReturn($publicDisk);

        Log::spy();

        $status = app(TenantQuotaService::class)->storageQuotaStatus($tenant->id, $tenant, true);

        $this->assertSame(0, $status['used_bytes']);

        Log::shouldHaveReceived('warning')->twice();

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context) use ($tenant): bool {
                $raw = (string) json_encode([$message, $context]);

                return $message === 'Gagal memindai direktori penyimpanan sekolah.'
                    && ($context['bagian'] ?? null) === 'storage_dir_scan'
                    && ($context['tenant_id'] ?? null) === $tenant->id
                    && ! str_contains($raw, 'Budi Rahasia')
                    && ! str_contains($raw, '99887766')
                    && ! str_contains($raw, 'foto-siswa');
            })
            ->once();

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context) use ($tenant): bool {
                $raw = (string) json_encode([$message, $context]);

                return $message === 'Gagal mengukur ukuran berkas penyimpanan sekolah.'
                    && ($context['bagian'] ?? null) === 'storage_file_size'
                    && ($context['tenant_id'] ?? null) === $tenant->id
                    && ! str_contains($raw, 'Budi Rahasia')
                    && ! str_contains($raw, '99887766')
                    && ! str_contains($raw, 'foto-siswa');
            })
            ->once();
    }
}
