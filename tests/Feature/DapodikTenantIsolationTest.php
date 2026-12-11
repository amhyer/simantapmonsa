<?php

namespace Tests\Feature;

use App\Jobs\ImportDapodikJob;
use App\Models\Aktivitas;
use App\Models\ApiKey;
use App\Models\DapodikSyncLog;
use App\Models\Siswa;
use App\Models\User;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Modules\Tenant\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DapodikTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    private function school(string $name, string $npsn): Tenant
    {
        return Tenant::create(['uuid' => Str::uuid(), 'nama_sekolah' => $name, 'npsn' => $npsn, 'subdomain' => 'school-'.$npsn, 'aktif' => true]);
    }

    private function logFor(Tenant $tenant, string $name): DapodikSyncLog
    {
        return TenantContext::run($tenant->id, fn () => DapodikSyncLog::create([
            'tipe' => 'siswa', 'nama_sekolah' => $name, 'sekolah_npsn' => null,
        ]));
    }

    public function test_dashboard_dan_cache_hanya_menampilkan_data_sekolah_sendiri(): void
    {
        Cache::flush();
        config(['simantap.multi_tenant_enabled' => true]);
        $a = $this->school('Sekolah A', '10000001');
        $b = $this->school('Sekolah B', '10000002');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $b->id]);
        User::factory()->guru()->create(['tenant_id' => $a->id]);
        $this->logFor($a, 'Log Sekolah A');
        $this->logFor($b, 'Log Sekolah B');
        TenantContext::run($a->id, fn () => Siswa::create([
            'nis' => 'A-001', 'nama_peserta_didik' => 'Siswa A', 'kelas' => '1', 'jenis_kelamin' => 'L',
        ]));

        $this->actingAs($adminA)->get(route('admin.dashboard'))->assertOk()
            ->assertViewIs('admin.dashboard-tenant')->assertViewHas('totalUsers', 2)->assertViewHas('siswa', 1)
            ->assertSee('Sekolah A')->assertDontSee('Sekolah B');
        $this->actingAs($adminB)->get(route('admin.dashboard'))->assertOk()
            ->assertViewHas('totalUsers', 1)->assertViewHas('siswa', 0)
            ->assertSee('Sekolah B')->assertDontSee('Sekolah A');
        $this->actingAs($adminA)->get(route('admin.dashboard'))->assertOk()->assertViewHas('totalUsers', 2);
    }

    public function test_log_sekolah_lain_dan_log_lama_tidak_bisa_dibaca_atau_dihapus(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $a = $this->school('Sekolah A', '10000001');
        $b = $this->school('Sekolah B', '10000002');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        $logA = $this->logFor($a, 'Log A');
        $logB = $this->logFor($b, 'Log B');
        $legacy = DapodikSyncLog::create(['tipe' => 'siswa', 'nama_sekolah' => 'Log lama', 'sekolah_npsn' => $a->npsn]);

        $this->actingAs($adminA)->get(route('admin.dapodik.log-detail', $logA->id))->assertOk()->assertSee('Log A');
        $this->actingAs($adminA)->get(route('admin.dapodik.log-detail', $logB->id))->assertNotFound();
        $this->actingAs($adminA)->delete(route('admin.dapodik.log-destroy', $logB->id))->assertNotFound();
        $this->actingAs($adminA)->get(route('admin.dapodik.log-detail', $legacy->id))->assertNotFound();
        $this->assertDatabaseHas('dapodik_sync_logs', ['id' => $logB->id, 'tenant_id' => $b->id]);
        $this->assertSame([$logA->id], TenantContext::run($a->id, fn () => DapodikSyncLog::pluck('id')->all()));
    }

    public function test_api_key_memakai_tenant_pemilik_dan_bridge_lama_diblokir(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        // Rute admin.dapodik.push.index memakai EnsureDapodikPushEnabled (default 404).
        config(['dapodik.push_enabled' => true]);
        $a = $this->school('Sekolah A', '10000001');
        $b = $this->school('Sekolah B', '10000002');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $b->id]);
        $keyA = ApiKey::generate($adminA->id)['plaintext_key'];
        $keyB = ApiKey::generate($adminB->id)['plaintext_key'];
        $this->logFor($a, 'Log A');
        $this->logFor($b, 'Log B');

        $this->withHeader('X-API-Key', $keyA)->getJson('/api/dapodik/sync/status')
            ->assertOk()->assertJsonCount(1, 'recent_logs')->assertJsonPath('recent_logs.0.nama_sekolah', 'Log A');
        $this->withHeader('X-API-Key', $keyB)->getJson('/api/dapodik/sync/status')
            ->assertOk()->assertJsonCount(1, 'recent_logs')->assertJsonPath('recent_logs.0.nama_sekolah', 'Log B');
        // Bridge kini diizinkan per sekolah (data otomatis masuk ke tenant pemilik API Key).
        $this->withHeader('X-API-Key', $keyA)->postJson('/api/dapodik/sync/ptk', [])->assertStatus(422);
        $this->actingAs($adminA)->getJson(route('admin.dapodik.api.config'))->assertOk();
        $this->actingAs($adminA)->get(route('admin.dapodik.push.index'))->assertOk();

        // Konfigurasi Dapodik terisolasi per sekolah.
        $this->actingAs($adminA)->postJson(route('admin.dapodik.api.config.save'), [
            'npsn' => '10000001',
            'host' => '203.0.113.10',
            'port' => 5774,
            'protocol' => 'http',
        ])->assertOk();
        $this->actingAs($adminB)->getJson(route('admin.dapodik.api.config'))
            ->assertOk()
            ->assertJsonPath('config.npsn', null);
        $this->withHeaders(['X-API-Key' => $keyA, 'X-Tenant-Subdomain' => $b->subdomain])
            ->getJson('/api/dapodik/sync/status')->assertForbidden();
    }

    public function test_ui_tenant_menyembunyikan_bridge_lama_dan_menyisakan_impor_manual(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenant = $this->school('Sekolah A', '10000001');
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

        $this->actingAs($admin)->get(route('admin.dapodik.index'))
            ->assertOk()
            ->assertSee('id="tabManual"', false)
            ->assertDontSee('id="tabBridge"', false)
            ->assertDontSee('id="tabBtnBridge"', false)
            ->assertSee('Dapodik & Impor Data')
            ->assertSee('Data Guru & PTK')
            ->assertDontSee('Backup & Restore Database')
            ->assertSee('Kelola Langsung')
            ->assertSee('data Dapodik sekolah Anda tersimpan terpisah dari sekolah lain');

        $this->actingAs($admin)->get(route('admin.presensi.mesin.index'))
            ->assertOk()
            ->assertSee('Tarik langsung dari database mesin dinonaktifkan untuk sekolah bertenant.')
            ->assertSee('Import NIK')
            ->assertDontSee('action="'.route('admin.presensi.mesin.tarik').'"', false)
            ->assertDontSee('action="'.route('admin.presensi.mesin.tarik.semua').'"', false)
            ->assertDontSee('action="'.route('admin.presensi.mesin.karyawan.tarik').'"', false);
    }

    public function test_backup_per_sekolah_terisolasi_log_aktivitas_dan_api_key_sekolah_lain_dilindungi(): void
    {
        Storage::fake('local');
        config(['simantap.multi_tenant_enabled' => true]);
        $a = $this->school('Sekolah A', '10000001');
        $b = $this->school('Sekolah B', '10000002');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        $adminB = User::factory()->admin()->create(['tenant_id' => $b->id]);
        $keyA = ApiKey::generate($adminA->id, 'Kunci Sekolah A')['model'];
        $keyB = ApiKey::generate($adminB->id, 'Rahasia Sekolah B')['model'];

        $siswaA = TenantContext::run($a->id, fn () => Siswa::create([
            'nis' => 'A-001', 'nama_peserta_didik' => 'Siswa Backup A', 'kelas' => '1', 'jenis_kelamin' => 'L',
        ]));
        $siswaB = TenantContext::run($b->id, fn () => Siswa::create([
            'nis' => 'B-001', 'nama_peserta_didik' => 'Siswa Rahasia B', 'kelas' => '1', 'jenis_kelamin' => 'P',
        ]));

        // Simpan file backup palsu milik global dan Sekolah B; Admin A tidak boleh melihat atau mengunduhnya.
        Storage::disk('local')->put('backups/backup-global.json', '{"metadata":{"version":"1.0"}}');
        Storage::disk('local')->put("backups/tenant-{$b->id}/backup-milik-b.json", '{"metadata":{"version":"1.0"}}');

        $this->actingAs($adminA)->get(route('admin.backup.index'))
            ->assertOk()
            ->assertSee('Isolasi Data Sekolah Aktif')
            ->assertDontSee('backup-global.json')
            ->assertDontSee('backup-milik-b.json');

        $this->actingAs($adminA)->get(route('admin.backup.download', 'backup-global.json'))->assertNotFound();
        $this->actingAs($adminA)->get(route('admin.backup.download', 'backup-milik-b.json'))->assertNotFound();

        // Ekspor backup oleh Admin A hanya menyimpan data Sekolah A di folder backups/tenant-{A}.
        $this->actingAs($adminA)->post(route('admin.backup.export'))
            ->assertRedirect(route('admin.backup.index'));

        $filesA = Storage::disk('local')->files("backups/tenant-{$a->id}");
        // Setiap .json ditemani sidecar .json.sha256 (checksum) — hitung hanya .json.
        $jsonFilesA = array_values(array_filter($filesA, fn (string $f): bool => str_ends_with($f, '.json')));
        $this->assertCount(1, $jsonFilesA);
        $this->assertCount(1, array_filter($filesA, fn (string $f): bool => str_ends_with($f, '.json.sha256')));
        $filesA = $jsonFilesA;
        $jsonA = (string) Storage::disk('local')->get($filesA[0]);
        $this->assertStringContainsString('Siswa Backup A', $jsonA);
        $this->assertStringNotContainsString('Siswa Rahasia B', $jsonA);

        // Admin B tidak dapat melihat atau mengunduh file backup milik Sekolah A.
        $namaFileA = basename($filesA[0]);
        $this->actingAs($adminB)->get(route('admin.backup.index'))->assertOk()->assertDontSee($namaFileA);
        $this->actingAs($adminB)->get(route('admin.backup.download', $namaFileA))->assertNotFound();

        // Admin B mencoba merestore file backup milik Sekolah A -> harus ditolak dan data Sekolah A utuh.
        $tmpUpload = UploadedFile::fake()->createWithContent('backup-a.json', $jsonA);
        $this->actingAs($adminB)->post(route('admin.backup.import'), ['backup_file' => $tmpUpload])
            ->assertRedirect(route('admin.backup.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('siswa', ['id' => $siswaA->id, 'tenant_id' => $a->id, 'nama_peserta_didik' => 'Siswa Backup A']);
        $this->assertDatabaseHas('siswa', ['id' => $siswaB->id, 'tenant_id' => $b->id, 'nama_peserta_didik' => 'Siswa Rahasia B']);

        // Log Aktivitas kini terisolasi per sekolah: Admin A hanya melihat aktivitas Sekolah A.
        TenantContext::run($a->id, fn () => Aktivitas::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $adminA->id,
            'nama_guru' => 'Admin A',
            'jenis' => 'pengaturan',
            'judul' => 'Aktivitas Milik Sekolah A',
            'deskripsi' => 'Log internal A',
        ]));
        TenantContext::run($b->id, fn () => Aktivitas::create([
            'uuid' => (string) Str::uuid(),
            'guru_id' => $adminB->id,
            'nama_guru' => 'Admin B',
            'jenis' => 'pengaturan',
            'judul' => 'Aktivitas Rahasia Sekolah B',
            'deskripsi' => 'Log internal B',
        ]));
        $this->actingAs($adminA)->get(route('admin.log.index'))
            ->assertOk()
            ->assertSee('Aktivitas Milik Sekolah A')
            ->assertDontSee('Aktivitas Rahasia Sekolah B');
        $this->actingAs($adminA)->get(route('admin.api-keys.index'))->assertOk()->assertSee('Kunci Sekolah A')->assertDontSee('Rahasia Sekolah B');
        $this->actingAs($adminA)->post(route('admin.api-keys.toggle', $keyA->id))->assertRedirect();
        $this->assertDatabaseHas('api_keys', ['id' => $keyA->id, 'active' => false]);
        $this->actingAs($adminA)->post(route('admin.api-keys.toggle', $keyB->id))->assertNotFound();
        $this->actingAs($adminA)->delete(route('admin.api-keys.destroy', $keyB->id))->assertNotFound();
        $this->assertDatabaseHas('api_keys', ['id' => $keyB->id, 'active' => true]);
    }

    public function test_admin_tidak_dapat_melihat_mengubah_atau_menghapus_akun_sekolah_lain(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $a = $this->school('Sekolah A', '10000001');
        $b = $this->school('Sekolah B', '10000002');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        $userB = User::factory()->siswa()->create(['tenant_id' => $b->id, 'nama_lengkap' => 'Nama Rahasia B']);
        $siswaB = TenantContext::run($b->id, fn () => Siswa::create([
            'nis' => 'B-RAHASIA', 'nama_peserta_didik' => 'Siswa B', 'kelas' => '1', 'jenis_kelamin' => 'L',
        ]));

        $this->actingAs($adminA)->get(route('admin.users.index'))->assertOk()->assertDontSee('Nama Rahasia B');
        $this->actingAs($adminA)->get(route('admin.users.edit', $userB->id))->assertNotFound();
        $this->actingAs($adminA)->put(route('admin.users.update', $userB->id), [])->assertNotFound();
        $this->actingAs($adminA)->delete(route('admin.users.destroy', $userB->id))->assertNotFound();
        $this->actingAs($adminA)->post(route('admin.users.store'), [
            'nama_lengkap' => 'Orang Tua A', 'nama_pengguna' => 'ortu-a', 'kata_sandi' => 'password-aman',
            'peran' => 'ortu', 'terhubung_dengan' => [$siswaB->id],
        ])->assertSessionHasErrors('terhubung_dengan');
        // Proses massal kini tersedia di multi-sekolah (job terikat tenant
        // pengirim); payload kosong gagal validasi, bukan ditolak 503.
        $this->actingAs($adminA)->postJson(route('admin.users.proses-massal'), [])->assertStatus(422);
        $this->actingAs($adminA)->deleteJson(route('admin.users.destroy-all', 'siswa'))->assertStatus(503);
        $this->assertDatabaseHas('users', ['id' => $userB->id, 'nama_lengkap' => 'Nama Rahasia B', 'deleted_at' => null]);
    }

    public function test_log_tenant_yang_dihapus_tidak_muncul_sebagai_log_sekolah_tunggal(): void
    {
        config(['simantap.multi_tenant_enabled' => false]);
        $tenant = $this->school('Sekolah A', '10000001');
        $log = $this->logFor($tenant, 'Log privat');
        $tenant->delete();

        $this->assertDatabaseHas('dapodik_sync_logs', ['id' => $log->id, 'tenant_id' => null, 'tenant_owned' => true]);
        $this->assertNull(DapodikSyncLog::find($log->id));
    }

    public function test_job_lama_tanpa_konteks_sekolah_ditolak(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $job = new ImportDapodikJob(['siswa' => []]);
        $this->expectException(\RuntimeException::class);
        $job->handle();
    }

    public function test_job_memulihkan_konteks_dan_tidak_mengubah_akun_sekolah_lain(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $a = $this->school('Sekolah A', '10000001');
        $b = $this->school('Sekolah B', '10000002');
        $adminA = User::factory()->admin()->create(['tenant_id' => $a->id]);
        $other = User::factory()->siswa()->create([
            'tenant_id' => $b->id, 'nama_pengguna' => 'NIS-A-1', 'nama_lengkap' => 'Tidak Boleh Diubah',
        ]);
        $log = $this->logFor($a, 'Log A');
        $data = ['sekolah' => ['nama' => 'A'], 'siswa' => [
            ['nama' => 'Siswa Baru', 'nisn' => 'NIS-A-1', 'kelas' => '1', 'jenis_kelamin' => 'L'],
            ['nama' => 'Siswa Lain', 'nisn' => 'NIS-A-2', 'kelas' => '1', 'jenis_kelamin' => 'P'],
        ]];
        $job = new ImportDapodikJob($data, $log->id, 'semua', $adminA->id, 'Admin A', $a->id);
        $lastSql = null;
        $abortedAfter = null;
        if (\DB::connection()->getDriverName() === 'pgsql') {
            \DB::connection()->beforeExecuting(function ($sql) use (&$lastSql, &$abortedAfter) {
                if ($abortedAfter === null) {
                    try {
                        \DB::connection()->getPdo()->query('select 1');
                    } catch (\PDOException $exception) {
                        $abortedAfter = $lastSql;
                    }
                }
                $lastSql = $sql;
            });
        }
        TenantContext::set($b->id);
        $job->handle();

        // Pernyataan terakhir job dapat langsung menggagalkan transaksi tanpa
        // sempat diperiksa oleh hook beforeExecuting; periksa sekali lagi.
        if (\DB::connection()->getDriverName() === 'pgsql') {
            try {
                \DB::connection()->getPdo()->query('select 1');
            } catch (\PDOException $exception) {
                $abortedAfter ??= $lastSql;
            }
        }

        $this->assertNull($abortedAfter, 'PostgreSQL aborted after: '.$abortedAfter);
        $this->assertSame($b->id, TenantContext::id());
        $this->assertSame('Tidak Boleh Diubah', $other->fresh()->nama_lengkap);
        $this->assertDatabaseHas('siswa', ['tenant_id' => $a->id, 'nisn' => 'NIS-A-1']);
        $this->assertDatabaseHas('users', ['tenant_id' => $a->id, 'nama_pengguna' => 'NIS-A-2', 'force_password_change' => true]);
        $this->assertFalse(Hash::check('siswa123', User::where('nama_pengguna', 'NIS-A-2')->firstOrFail()->kata_sandi));
        $this->assertSame(2, TenantContext::run($a->id, fn () => DapodikSyncLog::findOrFail($log->id)->berhasil));
    }

    public function test_import_dapodik_job_menghormati_kuota_siswa_tenant(): void
    {
        config(['simantap.multi_tenant_enabled' => true]);
        $tenant = Tenant::create([
            'uuid' => Str::uuid(),
            'nama_sekolah' => 'Sekolah Kuota',
            'npsn' => '10000099',
            'subdomain' => 'school-10000099',
            'aktif' => true,
            'kuota_siswa' => 10,
        ]);
        $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
        TenantContext::run($tenant->id, function () {
            for ($i = 1; $i <= 9; $i++) {
                Siswa::create([
                    'nis' => 'Q-00'.$i,
                    'nama_peserta_didik' => 'Siswa '.$i,
                    'kelas' => '1',
                    'jenis_kelamin' => 'L',
                ]);
            }
        });
        $log = $this->logFor($tenant, 'Log Kuota');
        $data = ['sekolah' => ['nama' => 'Sekolah Kuota'], 'siswa' => [
            ['nama' => 'Siswa Kesepuluh', 'nisn' => 'Q-010', 'kelas' => '1', 'jenis_kelamin' => 'L'],
            ['nama' => 'Siswa Kesebelas', 'nisn' => 'Q-011', 'kelas' => '1', 'jenis_kelamin' => 'P'],
        ]];
        $job = new ImportDapodikJob($data, $log->id, 'semua', $admin->id, 'Admin Kuota', $tenant->id);
        $job->handle();

        $freshLog = TenantContext::run($tenant->id, fn () => DapodikSyncLog::findOrFail($log->id));
        $this->assertSame(1, $freshLog->berhasil);
        $this->assertSame(1, $freshLog->gagal);
        $this->assertDatabaseHas('siswa', ['tenant_id' => $tenant->id, 'nisn' => 'Q-010']);
        $this->assertDatabaseMissing('siswa', ['tenant_id' => $tenant->id, 'nisn' => 'Q-011']);
    }
}
