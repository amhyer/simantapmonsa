<?php

namespace Tests\Feature;

use App\Console\Commands\PresensiMesinSyncCommand;
use App\Models\CbtQuestionBank;
use App\Models\CbtResult;
use App\Models\CbtTestSession;
use App\Modules\Tenant\Contexts\TenantContext;
use App\Services\Backup\BackupDirectory;
use App\Services\CbtExamService;
use App\Services\Exam\ExamAnswerBuffer;
use App\Services\Media\SiswaFotoStorage;
use App\Services\MesinPresensi\AttendanceDatabaseReader;
use App\Services\MesinPresensi\PresensiMesinPullService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTwoTenants;
use Tests\TestCase;

class TenantRuntimeIsolationTest extends TestCase
{
    use InteractsWithTwoTenants;
    use RefreshDatabase;

    private array $previousCbtFlag = [];

    protected function setUp(): void
    {
        $this->previousCbtFlag = [
            getenv('SIMANTAP_CBT_ENABLED'),
            $_ENV['SIMANTAP_CBT_ENABLED'] ?? null,
            $_SERVER['SIMANTAP_CBT_ENABLED'] ?? null,
        ];
        putenv('SIMANTAP_CBT_ENABLED=true');
        $_ENV['SIMANTAP_CBT_ENABLED'] = $_SERVER['SIMANTAP_CBT_ENABLED'] = 'true';
        Env::enablePutenv();

        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->setUpTwoTenants();
    }

    protected function tearDown(): void
    {
        $this->tearDownTwoTenants();
        parent::tearDown();

        [$env, $arrayEnv, $server] = $this->previousCbtFlag;
        $env === false ? putenv('SIMANTAP_CBT_ENABLED') : putenv('SIMANTAP_CBT_ENABLED='.$env);
        if ($arrayEnv === null) {
            unset($_ENV['SIMANTAP_CBT_ENABLED']);
        } else {
            $_ENV['SIMANTAP_CBT_ENABLED'] = $arrayEnv;
        }
        if ($server === null) {
            unset($_SERVER['SIMANTAP_CBT_ENABLED']);
        } else {
            $_SERVER['SIMANTAP_CBT_ENABLED'] = $server;
        }
        Env::enablePutenv();
    }

    /**
     * 2a: CbtExamService::finalizeExpired memproses 2 tenant kadaluarsa, nilai tidak tertukar, TenantContext bersih.
     */
    public function test_2a_cbt_finalize_expired_memproses_dua_tenant_tanpa_tukar_nilai_dan_bersihkan_tenant_context(): void
    {
        $service = app(CbtExamService::class);

        $createExpiredAttempt = function (array $fixture, string $label, string $studentAnswer) use ($service): CbtResult {
            TenantContext::set($fixture['tenant']->id);

            $bank = CbtQuestionBank::create([
                'tenant_id' => $fixture['tenant']->id,
                'guru_id' => $fixture['guru']->id,
                'title' => "Bank Exp {$label}",
                'subject' => 'Matematika',
            ]);
            $bank->questions()->create([
                'prompt' => "Soal {$label}",
                'options' => ['A' => 'Benar', 'B' => 'Salah', 'C' => 'X', 'D' => 'Y'],
                'correct_answer' => 'A',
            ]);

            $session = CbtTestSession::create([
                'tenant_id' => $fixture['tenant']->id,
                'guru_id' => $fixture['guru']->id,
                'bank_id' => $bank->id,
                'title' => "Ujian Exp {$label}",
                'kelas' => '6A',
                'opens_at' => now()->subHours(2),
                'closes_at' => now()->addHour(),
                'duration_minutes' => 30,
            ]);

            $service->publish($session);
            $service->open($session);

            $result = $service->begin($session->fresh(), $fixture['siswa'], $fixture['siswaAccount']->id);
            $questionId = (int) $session->fresh()->question_snapshot[0]['id'];
            $service->answer($result, $questionId, $studentAnswer);

            // Buat percobaan kadaluarsa
            CbtResult::withoutGlobalScopes()
                ->where('id', $result->id)
                ->update(['deadline_at' => now()->subMinutes(5)]);

            return $result->fresh();
        };

        $resultA = $createExpiredAttempt($this->tenantA, 'A', 'A'); // benar -> 100
        $resultB = $createExpiredAttempt($this->tenantB, 'B', 'B'); // salah -> 0
        TenantContext::clear();

        $exit = Artisan::call('cbt:finalize-expired');
        $this->assertSame(0, $exit);

        // TenantContext tidak boleh tersisa/bocor setelah command selesai
        $this->assertFalse(TenantContext::check(), 'TenantContext harus kosong setelah cbt:finalize-expired selesai.');
        $this->assertNull(TenantContext::id());

        $freshA = CbtResult::withoutGlobalScopes()->find($resultA->id);
        $freshB = CbtResult::withoutGlobalScopes()->find($resultB->id);

        $this->assertNotNull($freshA->submitted_at);
        $this->assertNotNull($freshB->submitted_at);
        $this->assertEquals(100.0, (float) $freshA->score);
        $this->assertEquals(0.0, (float) $freshB->score);
    }

    /**
     * 2b-1: ExamAnswerBuffer key harus terisolasi per tenant agar ID sama tidak bertabrakan lintas tenant.
     */
    public function test_2b_exam_answer_buffer_memisahkan_cache_key_per_tenant(): void
    {
        $buffer = app(ExamAnswerBuffer::class);
        $sameResultId = 999;

        TenantContext::set($this->tenantA['tenant']->id);
        $keyA = $buffer->key($sameResultId);
        $buffer->put($sameResultId, 1, 'A');

        TenantContext::set($this->tenantB['tenant']->id);
        $keyB = $buffer->key($sameResultId);
        $readByB = $buffer->all($sameResultId);
        TenantContext::clear();

        $this->assertNotSame($keyA, $keyB, 'ExamAnswerBuffer::key() tidak menyertakan tenant_id.');
        $this->assertSame([], $readByB, 'Tenant B bisa membaca buffer jawaban Tenant A untuk resultId yang sama.');
    }

    /**
     * 2b-2: CbtTestSessionController::apiMonitoring harus menulis cache key dengan segmen tenant.
     */
    public function test_2b_cbt_monitoring_cache_key_harus_mengandung_tenant_id(): void
    {
        TenantContext::set($this->tenantA['tenant']->id);
        $bankA = CbtQuestionBank::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'guru_id' => $this->tenantA['guru']->id,
            'title' => 'Bank Cache A',
            'subject' => 'Matematika',
        ]);
        $bankA->questions()->create([
            'prompt' => 'Soal Cache A',
            'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
            'correct_answer' => 'A',
        ]);
        $sessionA = CbtTestSession::create([
            'tenant_id' => $this->tenantA['tenant']->id,
            'guru_id' => $this->tenantA['guru']->id,
            'bank_id' => $bankA->id,
            'title' => 'Sesi Cache A',
            'kelas' => '6A',
            'opens_at' => now()->subMinute(),
            'closes_at' => now()->addHour(),
            'duration_minutes' => 30,
        ]);
        app(CbtExamService::class)->publish($sessionA);
        TenantContext::clear();

        $this->actingAs($this->tenantA['guru'])
            ->getJson(route('cbt.sessions.api.monitoring', $sessionA->id))
            ->assertOk();

        // Kunci tanpa tenant tidak boleh dipakai saat multi-tenant aktif
        $unscopedKey = "cbt:session:{$sessionA->id}:monitoring:p1";
        $this->assertFalse(
            Cache::has($unscopedKey),
            "CbtTestSessionController masih menulis cache key global tanpa tenant: {$unscopedKey}"
        );
    }

    /**
     * 2b-3: PresensiMesinSyncCommand memakai kunci cache per tenant; sinkron Tenant A tidak memajukan penanda Tenant B.
     */
    public function test_2b_presensi_mesin_sync_command_menggunakan_cache_key_sadar_tenant(): void
    {
        $source = (string) file_get_contents(app_path('Console/Commands/PresensiMesinSyncCommand.php'));
        $usesGlobalConstantDirectly = str_contains($source, 'Cache::forever(self::KUNCI_SINKRON_TERAKHIR')
            || str_contains($source, 'Cache::get(self::KUNCI_SINKRON_TERAKHIR');

        $this->assertFalse(
            $usesGlobalConstantDirectly,
            'PresensiMesinSyncCommand masih memanggil Cache::forever/get(self::KUNCI_SINKRON_TERAKHIR) secara global tanpa tenantCacheScope/kunciSinkronTerakhir($tenantId).'
        );

        // Mock reader agar mengembalikan array kosong tanpa mengakses file .mdb/TCP nyata.
        $mockReader = $this->createMock(AttendanceDatabaseReader::class);
        $mockReader->method('baca')->willReturn([]);
        $this->app->instance(AttendanceDatabaseReader::class, $mockReader);

        $keyA = PresensiMesinPullService::kunciSinkronTerakhir($this->tenantA['tenant']->id);
        $keyB = PresensiMesinPullService::kunciSinkronTerakhir($this->tenantB['tenant']->id);

        Cache::forget($keyA);
        Cache::forget($keyB);
        Cache::forever($keyB, '2026-11-01 07:00:00');

        $exit = Artisan::call('presensi:mesin-sync', [
            '--tenant' => (string) $this->tenantA['tenant']->id,
        ]);

        $this->assertSame(0, $exit);
        $this->assertNotNull(Cache::get($keyA), 'Penanda sinkron Tenant A harus terisi.');
        $this->assertSame('2026-11-01 07:00:00', Cache::get($keyB), 'Sinkron Tenant A tidak boleh memajukan penanda Tenant B.');
    }

    /**
     * 2c-1: SiswaFotoStorage harus menyimpan foto dengan segmen tenant di path.
     */
    public function test_2c_siswa_foto_storage_path_mengandung_segmen_tenant(): void
    {
        $png1x1 = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );

        TenantContext::set($this->tenantA['tenant']->id);
        $storedPath = app(SiswaFotoStorage::class)->storeRawBytes((string) $png1x1);
        TenantContext::clear();

        $this->assertNotNull($storedPath);
        $this->assertStringContainsString(
            'tenant-'.$this->tenantA['tenant']->id,
            (string) $storedPath,
            "Path SiswaFotoStorage ({$storedPath}) tidak mengandung segmen tenant."
        );
    }

    /**
     * 2c-2: Admin/Guru Tenant A tidak dapat mengambil foto siswa Tenant B lewat route media.
     */
    public function test_2c_tenant_a_tidak_bisa_mengakses_foto_siswa_tenant_b_lewat_route(): void
    {
        $png1x1 = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true
        );

        TenantContext::set($this->tenantB['tenant']->id);
        $storedPathB = app(SiswaFotoStorage::class)->storeRawBytes((string) $png1x1);
        $this->tenantB['siswa']->forceFill(['foto' => $storedPathB])->save();
        TenantContext::clear();

        $urlB = '/media/siswa/'.$this->tenantB['siswa']->uuid.'/foto';

        $adminResp = $this->actingAs($this->tenantA['admin'])->get($urlB);
        $guruResp = $this->actingAs($this->tenantA['guru'])->get($urlB);

        // (a) Status ditolak (403/404)
        $this->assertContains($adminResp->status(), [403, 404]);
        $this->assertContains($guruResp->status(), [403, 404]);

        // (b) Konten foto biner tidak terbaca
        $this->assertNotSame($png1x1, $adminResp->getContent());
        $this->assertNotSame($png1x1, $guruResp->getContent());
    }

    /**
     * 2e: Folder backups/ ada di storage/app/private (bukan public), tidak ada route publik, dan admin tenant tidak bisa akses langsung.
     */
    public function test_2e_folder_backup_di_storage_privat_dan_tidak_tersaji_langsung_ke_publik_atau_admin_tenant(): void
    {
        $diskName = BackupDirectory::diskName();
        $diskRoot = (string) config("filesystems.disks.{$diskName}.root");

        $this->assertSame('local', $diskName);
        $this->assertStringContainsString('storage', str_replace('\\', '/', $diskRoot));
        $this->assertStringNotContainsString(str_replace('\\', '/', public_path()), str_replace('\\', '/', $diskRoot));
        $this->assertStringNotContainsString(str_replace('\\', '/', storage_path('app/public')), str_replace('\\', '/', $diskRoot));
        $this->assertDirectoryDoesNotExist(public_path('backups'));

        // Pastikan tidak ada route terdaftar yang menyajikan path /backups atau /storage/backups
        $exposedBackupRoutes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($r) => ltrim($r->uri(), '/'))
            ->filter(fn (string $uri) => str_starts_with($uri, 'backups') || str_starts_with($uri, 'storage/backups'))
            ->values()
            ->all();
        $this->assertSame([], $exposedBackupRoutes);

        // Admin Tenant A tidak dapat mengakses file backup langsung lewat URL publik
        $this->actingAs($this->tenantA['admin'])->get('/backups/backup-simantap-2026-12-01.json')->assertNotFound();
        $this->actingAs($this->tenantA['admin'])->get('/storage/backups/backup-simantap-2026-12-01.json')->assertNotFound();
    }
}
